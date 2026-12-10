<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Actions\Wallet\ChargeWallet;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\RetryOutcome;
use App\Enums\Post\Status as PostStatus;
use App\Enums\SocialAccount\Platform as SocialPlatform;
use App\Exceptions\Social\ErrorCategory;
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

    /** Something sent may be live on the network without TryPost knowing: someone must check it is missing first. */
    public function needsNetworkConfirmation(Post $post): bool
    {
        if (PublishCheckpoint::instagramCommentIsUnconfirmed($post->error_context)) {
            return true;
        }

        return PublishCheckpoint::xCreateIsUnconfirmed($post->error_context);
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

        return $this->commentBlocker($post);
    }

    /** `blocker()` for a list that eager-loads `user` and `workspace.account.owner`. */
    public function loadedBlocker(Post $post): ?RetryOutcome
    {
        if (! $this->isRetryable($post)) {
            return RetryOutcome::NotRetryable;
        }

        if ($post->isHeldByLoadedBlock()) {
            return RetryOutcome::HeldByBlock;
        }

        return $this->commentBlocker($post);
    }

    private function commentBlocker(Post $post): ?RetryOutcome
    {
        if (PublishCheckpoint::instagramCommentIsUnconfirmed($post->error_context) && ! ThreadProgress::hasPublishedRoot($post->error_context)) {
            return RetryOutcome::CommentPendingWithoutPost;
        }

        return null;
    }

    public function resumesRemotePublish(Post $post): bool
    {
        return filled(Arr::except($this->contextForRetry($post->error_context) ?? [], PublishCheckpoint::X_CREATE_PENDING));
    }

    public function execute(Post $post, bool $confirmedMissingOnNetwork = false): RetryOutcome
    {
        $blocker = $this->blocker($post);

        if (filled($blocker)) {
            return $blocker;
        }

        if ($this->needsNetworkConfirmation($post) && ! $confirmedMissingOnNetwork) {
            return RetryOutcome::AwaitsNetworkCheck;
        }

        $previousContext = $post->error_context;

        if (! $this->prepareRetry($post, $this->contextForRetry($previousContext))) {
            return RetryOutcome::ChangedMeanwhile;
        }

        $post->refresh();

        $this->stampConfirmedMissingCharge($post);

        if ($post->platform === SocialPlatform::TikTok && blank(PublishCheckpoint::tiktokPublishId($post->error_context))) {
            $this->tiktokPhotoDerivativeCleaner->cleanup($previousContext, $post->id);
        }

        PublishToSocialPlatform::dispatch($post);

        return RetryOutcome::Queued;
    }

    private function stampConfirmedMissingCharge(Post $post): void
    {
        $confirmedKey = PublishCheckpoint::xConfirmedMissingCreateKey($post->error_context);

        if (filled($confirmedKey)) {
            $this->chargeWallet->markConfirmedMissing($post->workspace->account, $confirmedKey);
        }
    }

    /**
     * @param  array<string, mixed>|null  $retryContext
     */
    private function prepareRetry(Post $post, ?array $retryContext): bool
    {
        return DB::transaction(function () use ($post, $retryContext): bool {
            $locked = Post::query()->lockForUpdate()->find($post->id);

            if (blank($locked) || ! $this->isRetryable($locked)) {
                return false;
            }

            if ($locked->error_context !== $post->error_context) {
                return false;
            }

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

    /**
     * Keep in-flight checkpoints only. Confirmed remote failures must start over,
     * except the live segments of a thread, which are never posted twice.
     *
     * @param  array<string, mixed>|null  $context
     * @return array<string, mixed>|null
     */
    private function contextForRetry(?array $context): ?array
    {
        $thread = data_get($context, ThreadProgress::KEY);
        $threadProgress = is_array($thread) ? $thread : [];
        $canResumeRemote = ErrorCategory::tryFromContext($context)?->isResumable() === true;
        $tiktokPublishId = $canResumeRemote ? PublishCheckpoint::tiktokPublishId($context) : null;
        $instagramWorkflow = $canResumeRemote ? PublishCheckpoint::instagramWorkflow($context) : null;
        $tiktokPaths = transform($tiktokPublishId, fn (): array => PublishCheckpoint::tiktokDerivativePaths($context), []);

        $checkpoints = Arr::whereNotNull([
            ThreadProgress::KEY => filled($threadProgress) ? $threadProgress : null,
            PublishCheckpoint::TIKTOK_PUBLISH_ID => $tiktokPublishId,
            PublishCheckpoint::INSTAGRAM_WORKFLOW => $instagramWorkflow,
            PublishCheckpoint::TIKTOK_DERIVATIVE_PATHS => filled($tiktokPaths) ? $tiktokPaths : null,
            PublishCheckpoint::X_CREATE_PENDING => PublishCheckpoint::xCreateConfirmedMissing($context),
        ]);

        return filled($checkpoints) ? $checkpoints : null;
    }
}
