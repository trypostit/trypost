<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Enums\Notification\Type;
use App\Enums\Post\Status as PostStatus;
use App\Exceptions\Social\ErrorCategory;
use App\Jobs\PostHog\TrackPostFailed;
use App\Jobs\PostHog\TrackPostPublished;
use App\Jobs\SendNotification;
use App\Jobs\Wallet\SendXPostBlockedDigest;
use App\Mail\PostPublished;
use App\Mail\PostPublishFailed;
use App\Models\Post;
use App\Models\User;
use App\Services\PostHogService;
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
        if (! $successful && data_get($post->error_context, 'category') === ErrorCategory::InsufficientBalance->value) {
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

    private function queueBlockedDigest(Post $post): void
    {
        $hour = now()->startOfHour();

        SendXPostBlockedDigest::dispatch($post->workspace->account, $hour->toIso8601String())->delay($hour->addHour());
    }
}
