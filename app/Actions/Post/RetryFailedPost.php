<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Actions\Wallet\ChargeWallet;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\RetryCheck;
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
    private const array KEEPS_X_MEDIA = [ErrorCategory::InsufficientBalance, ErrorCategory::DailyLimit];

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

        if (PublishCheckpoint::linkedInPostIsUnconfirmed($post->error_context)) {
            return RetryCheck::LinkedInPost;
        }

        if (PublishCheckpoint::linkedInCommentIsUnconfirmed($post->error_context)) {
            return RetryCheck::LinkedInComment;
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
        return filled(Arr::except(Arr::wrap($this->contextForRetry($post->error_context)), PublishCheckpoint::X_CREATE_PENDING));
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
        $retryContext = $this->contextForRetry($previousContext);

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

    /**
     * Keep in-flight checkpoints only. Confirmed remote failures must start over,
     * except the live segments of a thread, which are never posted twice.
     *
     * @param  array<string, mixed>|null  $context
     * @return array<string, mixed>|null
     */
    private function contextForRetry(?array $context): ?array
    {
        $checkpoints = Arr::whereNotNull([
            ThreadProgress::KEY => $this->threadProgress($context),
            ...$this->networkCheckpoints($context),
            ...$this->xMediaCheckpoints($context),
            PublishCheckpoint::X_CREATE_PENDING => PublishCheckpoint::xPostConfirmedMissingMarker($context),
        ]);

        return filled($checkpoints) ? $checkpoints : null;
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array<array-key, mixed>|null
     */
    private function threadProgress(?array $context): ?array
    {
        $thread = data_get($context, ThreadProgress::KEY);

        if (! is_array($thread) || blank($thread)) {
            return null;
        }

        return $thread;
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array<string, mixed>
     */
    private function networkCheckpoints(?array $context): array
    {
        if (! $this->canResume($context)) {
            return [];
        }

        return [
            PublishCheckpoint::TIKTOK_PUBLISH_ID => PublishCheckpoint::tiktokPublishId($context),
            PublishCheckpoint::TIKTOK_DERIVATIVE_PATHS => $this->tiktokDerivativePaths($context),
            PublishCheckpoint::INSTAGRAM_WORKFLOW => PublishCheckpoint::instagramWorkflow($context),
            PublishCheckpoint::THREADS_WORKFLOW => PublishCheckpoint::threadsWorkflow($context),
            PublishCheckpoint::PINTEREST_WORKFLOW => PublishCheckpoint::pinterestWorkflow($context),
            PublishCheckpoint::LINKEDIN_MEDIA => PublishCheckpoint::linkedInMedia($context),
        ];
    }

    /**
     * A post refused for balance or for the daily limit keeps the media X already
     * holds, with its alt text, so publishing it again neither uploads nor pays for
     * them twice: the limit stops a post before any X request of that attempt.
     *
     * @param  array<string, mixed>|null  $context
     * @return array<string, mixed>
     */
    private function xMediaCheckpoints(?array $context): array
    {
        if (! collect(self::KEEPS_X_MEDIA)->containsStrict(ErrorCategory::tryFromContext($context))) {
            return [];
        }

        return PublishCheckpoint::xMediaHeld($context);
    }

    /**
     * A Pin checked missing on Pinterest reuses the video Pinterest already
     * processed, whatever lost its answer. A container whose publish may have
     * gone out is resumed whatever the failure, so a retry never posts it twice.
     *
     * @param  array<string, mixed>|null  $context
     */
    private function canResume(?array $context): bool
    {
        if (PublishCheckpoint::pinterestPinIsUnconfirmed($context)) {
            return true;
        }

        if (PublishCheckpoint::containerMayBeLive(PublishCheckpoint::instagramWorkflow($context))) {
            return true;
        }

        if (PublishCheckpoint::containerMayBeLive(PublishCheckpoint::threadsWorkflow($context))) {
            return true;
        }

        return ErrorCategory::tryFromContext($context)?->isResumable() === true;
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array<array-key, mixed>|null
     */
    private function tiktokDerivativePaths(?array $context): ?array
    {
        if (blank(PublishCheckpoint::tiktokPublishId($context))) {
            return null;
        }

        $paths = PublishCheckpoint::tiktokDerivativePaths($context);

        return filled($paths) ? $paths : null;
    }
}
