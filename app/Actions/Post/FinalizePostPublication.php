<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Enums\Notification\Type;
use App\Enums\Post\Status as PostStatus;
use App\Jobs\PostHog\TrackPostFailed;
use App\Jobs\PostHog\TrackPostPublished;
use App\Jobs\SendNotification;
use App\Jobs\Wallet\SendWalletPostsBlockedDigest;
use App\Mail\PostPublished;
use App\Mail\PostPublishFailed;
use App\Models\Post;
use App\Models\User;
use App\Services\PostHogService;
use App\Support\Wallet\BalanceBlock;
use Illuminate\Support\Facades\DB;

/**
 * Settles a post once its publication has reached a terminal state, and
 * notifies the workspace once. Shared by PublishToSocialPlatform, PublishPost::failed,
 * RecoverStuckPosts, and ReconcileGoogleBusinessPost.
 */
class FinalizePostPublication
{
    public function handle(Post $post): void
    {
        /** @var array{post: Post, successful: bool}|null $outcome */
        $outcome = DB::transaction(function () use ($post): ?array {
            $post = Post::query()
                ->with(['workspace', 'socialAccount'])
                ->whereKey($post->id)
                ->lockForUpdate()
                ->first();

            if (! $post instanceof Post || $post->status->isSettled()) {
                return null;
            }

            if (! $post->hasChannel() && $post->publish_status->isInFlight()) {
                if ($post->status !== PostStatus::Publishing) {
                    return null;
                }

                $post->markPublicationFailed(__('posts.errors.choose_channel'));
                $post->markAsFailed();

                return ['post' => $post, 'successful' => false];
            }

            if (! $post->publish_status->isFinished()) {
                return null;
            }

            $successful = $post->publish_status->wentOut();

            if ($successful) {
                $post->markAsPublished();
            } else {
                $post->markAsFailed();
            }

            ScheduleNextOccurrence::execute($post);

            return ['post' => $post, 'successful' => $successful];
        });

        if ($outcome === null) {
            return;
        }

        $settled = data_get($outcome, 'post');
        $successful = data_get($outcome, 'successful');

        $this->notify($settled, $successful);

        rescue(function () use ($settled, $successful): void {
            ($successful ? TrackPostPublished::class : TrackPostFailed::class)::dispatchIf(
                PostHogService::isEnabled(),
                (string) $settled->id,
            );
        });
    }

    /**
     * Emails every member of the workspace (the owner is always one); each
     * one's notification preferences decide whether it is sent.
     */
    private function notify(Post $post, bool $successful): void
    {
        if ($this->goesToBlockedDigest($post, $successful)) {
            $this->queueBlockedDigest($post);

            return;
        }

        $post->workspace->members()->get()
            ->each(fn (User $member) => SendNotification::dispatch(
                user: $member,
                type: $successful ? Type::PostPublished : Type::PostFailed,
                mailable: $successful ? new PostPublished($post) : new PostPublishFailed($post),
            ));
    }

    /** The digest asks the owner to add funds, which needs a subscription; without one the members get the usual failure email. */
    private function goesToBlockedDigest(Post $post, bool $successful): bool
    {
        if ($successful) {
            return false;
        }

        if (! BalanceBlock::stoppedBeforeSending($post)) {
            return false;
        }

        return $post->workspace->account->hasActiveSubscription();
    }

    private function queueBlockedDigest(Post $post): void
    {
        $hour = ($post->publication_updated_at ?? now())->startOfHour();

        SendWalletPostsBlockedDigest::dispatch($post->workspace->account, $hour)->delay($hour->addHour());
    }
}
