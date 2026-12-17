<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Actions\Wallet\ChargeWallet;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\RetryCheck;
use App\Enums\Post\RetryOutcome;
use App\Enums\Post\Status as PostStatus;
use App\Enums\SocialAccount\Platform as SocialPlatform;
use App\Jobs\PublishToSocialPlatform;
use App\Models\Post;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use App\Support\Social\TikTokPhotoDerivativeCleaner;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class RetryFailedPost
{
    public function __construct(
        private readonly TikTokPhotoDerivativeCleaner $tiktokPhotoDerivativeCleaner,
        private readonly ChargeWallet $chargeWallet,
    ) {}

    public function isRetryable(Post $post): bool
    {
        return $post->status === PostStatus::Failed
            && $post->publish_status === PublishStatus::Failed
            && $post->hasChannel();
    }

    public function check(Post $post): ?RetryCheck
    {
        if (PublishCheckpoint::instagramCommentIsUnconfirmed($post->error_context)) {
            return RetryCheck::InstagramComment;
        }

        if (PublishCheckpoint::pinterestPinIsUnconfirmed($post->error_context)) {
            return RetryCheck::PinterestPin;
        }

        if (PublishCheckpoint::xPostIsUnconfirmed($post->error_context)) {
            return RetryCheck::XPost;
        }

        return null;
    }

    /** What refuses the retry before anyone is asked anything; null when it may run. */
    public function blocker(Post $post): ?RetryOutcome
    {
        if (! $this->isRetryable($post)) {
            return RetryOutcome::NotRetryable;
        }

        if ($post->isHeldByBlock()) {
            return RetryOutcome::HeldByBlock;
        }

        if ($this->check($post) === RetryCheck::InstagramComment && ! ThreadProgress::hasPublishedRoot($post->error_context)) {
            return RetryOutcome::CommentPendingWithoutPost;
        }

        return null;
    }

    public function resumesRemotePublish(Post $post): bool
    {
        return filled(Arr::except(Arr::wrap(PublishCheckpoint::keptForRetry($post->error_context)), PublishCheckpoint::X_CREATE_PENDING));
    }

    public function execute(Post $post, bool $networkChecked = false): RetryOutcome
    {
        $blocker = $this->blocker($post);

        if (filled($blocker)) {
            return $blocker;
        }

        return $this->executeUnblocked($post, $networkChecked);
    }

    /** For a caller that already asked what `blocker()` asks, so the block is read once. */
    public function executeUnblocked(Post $post, bool $networkChecked = false): RetryOutcome
    {
        if (filled($this->check($post)) && ! $networkChecked) {
            return RetryOutcome::AwaitsNetworkCheck;
        }

        $previousContext = $post->error_context;
        $retryContext = PublishCheckpoint::keptForRetry($previousContext);

        if (! $this->prepareRetry($post, $retryContext)) {
            return RetryOutcome::ChangedMeanwhile;
        }

        $post->refresh();

        if ($post->platform === SocialPlatform::TikTok && blank(PublishCheckpoint::tiktokPublishId($post->error_context))) {
            $this->tiktokPhotoDerivativeCleaner->cleanup($previousContext, $post->id);
        }

        PublishToSocialPlatform::dispatch($post);

        return RetryOutcome::Queued;
    }

    /**
     * @param  array<string, mixed>|null  $retryContext
     */
    private function markChargeConfirmedMissing(Post $post, ?array $retryContext): void
    {
        $confirmedKey = PublishCheckpoint::xConfirmedMissingCreateKey($retryContext);

        if (filled($confirmedKey)) {
            $this->chargeWallet->markChargesConfirmedMissing($post->workspace->account, $confirmedKey);
        }
    }

    /**
     * The charge is stamped confirmed missing under the post's lock, once the
     * post is known unchanged: a retry that lost the race would move the stamp
     * past the winner's resend and let reconcile refund a create X may bill.
     * A failed stamp rolls the retry back, so the post stays failed.
     *
     * @param  array<string, mixed>|null  $retryContext
     */
    private function prepareRetry(Post $post, ?array $retryContext): bool
    {
        return DB::transaction(function () use ($post, $retryContext): bool {
            $locked = Post::query()->lockForUpdate()->find($post->id);

            if (blank($locked) || ! $this->isRetryable($locked)) {
                return false;
            }

            if (Arr::sortRecursive($locked->error_context ?? []) !== Arr::sortRecursive($post->error_context ?? [])) {
                return false;
            }

            $this->markChargeConfirmedMissing($locked, $retryContext);

            $locked->writePublication([
                'publish_status' => PublishStatus::Pending,
                'platform_post_id' => null,
                'platform_url' => null,
                'error_message' => null,
                'error_context' => $retryContext,
                'published_at' => null,
            ]);
            $locked->update(['status' => PostStatus::Publishing]);

            return true;
        });
    }
}
