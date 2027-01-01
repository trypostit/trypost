<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Post\FinalizePostPublication;
use App\Enums\GoogleBusiness\LocalPostState;
use App\Enums\Media\Type as MediaType;
use App\Enums\Post\DailyLimit;
use App\Enums\Post\PublishStatus;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform as SocialPlatform;
use App\Enums\SocialAccount\Status;
use App\Events\PostStatusUpdated;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\SocialPublishException;
use App\Exceptions\TokenExpiredException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\Post;
use App\Rules\ContentTypeCompatibleWithMedia;
use App\Services\Social\BlueskyPublisher;
use App\Services\Social\ConnectionVerifier;
use App\Services\Social\Discord\DiscordPublisher;
use App\Services\Social\FacebookPublisher;
use App\Services\Social\GoogleBusinessPublisher;
use App\Services\Social\InstagramPublisher;
use App\Services\Social\LinkedInPagePublisher;
use App\Services\Social\LinkedInPublisher;
use App\Services\Social\MastodonPublisher;
use App\Services\Social\PinterestPublisher;
use App\Services\Social\Telegram\TelegramPublisher;
use App\Services\Social\ThreadsPublisher;
use App\Services\Social\TikTokPublisher;
use App\Services\Social\XPublisher;
use App\Services\Social\YouTubePublisher;
use App\Support\ChannelPermissions;
use App\Support\Social\DailyPostingLimit;
use App\Support\Social\FacebookAiLabel;
use App\Support\Social\FacebookCover;
use App\Support\Social\GoogleBusinessDerivativeCleaner;
use App\Support\Social\LimitRetryPolicy;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use App\Support\Social\TikTokPhotoDerivativeCleaner;
use App\Support\Social\YouTubeCover;
use App\Support\Social\YouTubeSubtitles;
use App\Support\ThreadReplies;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\CountCrashesAsExceptions;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

#[CountCrashesAsExceptions]
class PublishToSocialPlatform implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * Each retry is a release() counted per cause in the post's error_context,
     * which is what stops it, so the queue's own count stays unlimited.
     */
    public int $tries = 0;

    public int $maxExceptions = 1;

    /** Download/upload + Pinterest poll headroom; keep Horizon/Redis timeouts above this. */
    public int $timeout = 900;

    public int $uniqueFor = 960;

    /** Default platform-unavailable retry budget (~1 hour at 10 minutes each). */
    public const MAX_PLATFORM_UNAVAILABLE_RETRIES = 6;

    private const int DEFAULT_RETRY_DELAY_SECONDS = 600;

    private const string RETRY_COUNT_KEY = 'retry_count';

    private const string PROCESSING_RETRY_COUNT_KEY = 'processing_retry_count';

    private const string LADDER_RETRY_COUNT_KEY = 'ladder_retry_count';

    private const int DAILY_LIMIT_LOCK_SECONDS = 30;

    private const int DAILY_LIMIT_LOCK_WAIT_SECONDS = 5;

    private const int DAILY_LIMIT_LOCK_RETRY_DELAY_SECONDS = 10;

    public function __construct(
        public Post $post,
    ) {
        $this->onQueue($post->platform->queue());
    }

    public function uniqueId(): string
    {
        return (string) $this->post->id;
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("social-publish:{$this->post->id}"))
                ->releaseAfter(60)
                ->expireAfter($this->timeout + 60),
        ];
    }

    public function handle(): void
    {
        $this->post->refresh();

        if ($this->post->publish_status->isClosed() || $this->post->isPublicationWaitingForLimitRetry()) {
            return;
        }

        if ($this->post->isHeldByBlock()) {
            $this->post->waitForUnblock();
            $this->broadcastStatus();

            return;
        }

        if ($this->post->socialAccount->status === Status::Disconnected) {
            $this->failAndFinalize(__('posts.errors.account_disconnected'));

            return;
        }

        if ($this->post->socialAccount->status === Status::TokenExpired) {
            $this->failAndFinalize(__('posts.errors.account_token_expired'), [
                'category' => ErrorCategory::TokenExpired->value,
                'failed_at' => now()->toIso8601String(),
            ]);

            return;
        }

        if ($this->failForMissingScopes()) {
            return;
        }

        if ($this->failForChannelOverPlan()) {
            return;
        }

        if ($this->failForInvalidMedia()) {
            return;
        }

        if (! $this->startPublishingWithinDailyLimit()) {
            return;
        }

        $this->broadcastStatus();

        $maxAttempts = 2; // Original attempt + 1 retry after token refresh

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $publisher = $this->getPublisher();
                $result = $publisher->publish($this->post);

                $this->recordPublishResult($result);
                break;
            } catch (PlatformUnavailableException $e) {
                $this->rescheduleForRetry($e);
                break;
            } catch (TokenExpiredException $e) {
                if ($attempt < $maxAttempts) {
                    try {
                        $this->refreshAccountToken();

                        continue;
                    } catch (PlatformUnavailableException $refreshError) {
                        $this->rescheduleForRetry($refreshError);
                        break;
                    } catch (Throwable $refreshError) {
                        $this->reportCaughtPublishFailure($refreshError, [
                            'phase' => 'token_refresh',
                        ]);
                        $this->failWithExpiredToken($e);
                        break;
                    }
                }

                $this->reportCaughtPublishFailure($e);
                $this->failWithExpiredToken($e);
                break;
            } catch (SocialPublishException $e) {
                if ($e->isDailyLimit()) {
                    $this->markFailedForDailyLimit(DailyLimit::NetworkQuota, forgetting: PublishCheckpoint::TIKTOK_PUBLISH_KEYS);
                    break;
                }

                if ($e->isLimit() && $this->waitForLimitRetry($e)) {
                    break;
                }

                $this->failWithPublishException($e);
                break;
            } catch (InsufficientBalanceException) {
                $this->markPlatformAsFailed(__('posts.errors.x.insufficient_balance'), $this->failureContext([
                    'category' => ErrorCategory::InsufficientBalance->value,
                ]));
                break;
            } catch (Throwable $e) {
                $this->reportCaughtPublishFailure($e);
                // A write that threw leaves its unsaved values on the model (a published
                // result without its checkpoints): fail over what is stored instead.
                $this->post->refresh();
                $this->markPlatformAsFailed($this->safeFailureMessage($e), $this->failureContext([
                    'category' => ErrorCategory::Unknown->value,
                ]));
                break;
            }
        }

        $this->updatePostStatus();
        $this->broadcastStatus();
    }

    /**
     * A publisher may answer with a provider-side state instead of a finished
     * post. Anything it does not report is a plain success, which is every
     * platform but Google Business.
     *
     * @param  array<string, mixed>  $result
     */
    private function recordPublishResult(array $result): void
    {
        $platformPostId = (string) data_get($result, 'id');
        $platformUrl = data_get($result, 'url');

        // tryFrom, not fromApi: every other publisher omits `state`. fromApi(null)
        // is Processing, which would hold LinkedIn/X/… in pending review forever.
        $state = LocalPostState::tryFrom((string) data_get($result, 'state'));
        $threadReplyIds = data_get($result, 'thread_reply_ids');

        if (is_array($threadReplyIds) && $threadReplyIds !== []) {
            $this->post->thread_reply_ids = array_values($threadReplyIds);
        }

        match ($state) {
            LocalPostState::Rejected => $this->post->markPublicationRejected(
                $platformPostId,
                $platformUrl,
                __('posts.errors.rejected_in_review'),
                ['provider_state' => $state->value],
            ),
            LocalPostState::Processing,
            LocalPostState::Scheduled,
            LocalPostState::Unspecified => $this->post->markPublicationPendingReview($platformPostId, $platformUrl),
            LocalPostState::Live,
            LocalPostState::Recurring,
            null => $this->post->markPublicationPublished($platformPostId, $platformUrl),
        };

        if (data_get($result, InstagramPublisher::COMMENT_SKIPPED) === true) {
            $this->post->writePublication(['error_context' => [...($this->post->error_context ?? []), InstagramPublisher::COMMENT_SKIPPED => true]]);
        }

        if (FacebookCover::hasWarning($result)) {
            FacebookCover::recordWarning($this->post, data_get($result, FacebookCover::FAILURE, []));
        }

        if ($this->post->awaitsTikTokVideoId()) {
            ResolveTikTokVideoId::dispatch($this->post)
                ->delay(now()->addSeconds(ResolveTikTokVideoId::FIRST_CHECK_AFTER_SECONDS))
                ->afterCommit();
        }

        if (YouTubeCover::isAwaitedBy($this->post)) {
            SetYouTubeCover::dispatch($this->post)
                ->delay(now()->addSeconds(SetYouTubeCover::CHECK_EVERY_SECONDS))
                ->afterCommit();
        }

        if (YouTubeSubtitles::isAwaitedBy($this->post)) {
            SetYouTubeSubtitles::dispatch($this->post)
                ->delay(now()->addSeconds(SetYouTubeSubtitles::FIRST_TRY_AFTER_SECONDS))
                ->afterCommit();
        }

        if (FacebookCover::isAwaitedBy($this->post)) {
            SetFacebookReelCover::dispatch($this->post)
                ->delay(now()->addSeconds(SetFacebookReelCover::CHECK_EVERY_SECONDS))
                ->afterCommit();
        }

        if (FacebookAiLabel::isAwaitedBy($this->post)) {
            LabelFacebookPost::dispatch($this->post)
                ->delay(now()->addSeconds(FacebookAiLabel::isVideo($this->post) ? LabelFacebookPost::CHECK_EVERY_SECONDS : 0))
                ->afterCommit();
        }
    }

    private function refreshAccountToken(): void
    {
        app(ConnectionVerifier::class)->verify($this->post->socialAccount);
    }

    /**
     * A legacy account above its cap publishes only on the channels its plan
     * covers. A post that may already be on the network resumes, so nothing
     * live is stranded.
     */
    private function failForChannelOverPlan(): bool
    {
        $account = $this->post->socialAccount->workspace->account;

        if (! $account->mustReviewChannels()) {
            return false;
        }

        if (PublishCheckpoint::mayHaveReachedNetwork($this->post->error_context)) {
            return false;
        }

        if ($account->channelsWithinPlan()->contains($this->post->social_account_id)) {
            return false;
        }

        $this->failAndFinalize(
            __('posts.errors.channel_over_plan', ['limit' => $account->includedChannels()]),
            [
                'category' => ErrorCategory::ChannelOverPlan->value,
                'failed_at' => now()->toIso8601String(),
            ],
        );

        return true;
    }

    private function failForMissingScopes(): bool
    {
        $missingScopes = ChannelPermissions::missingFrom(
            $this->post->socialAccount->scopes ?? [],
            $this->post->platform,
            GatedFeature::Publish,
        );

        if (blank($missingScopes)) {
            return false;
        }

        $this->failAndFinalize(
            ChannelPermissions::reconnectMessage($this->post->platform, GatedFeature::Publish),
            [
                'category' => ErrorCategory::Permission->value,
                'missing_scopes' => $missingScopes,
                'failed_at' => now()->toIso8601String(),
            ],
        );

        return true;
    }

    /**
     * Media can become invalid after scheduling (bounds changed in a release,
     * an edit through another path): recheck it against the same rule every
     * save runs, and fail without calling the network. A resume of a publish
     * already accepted by the provider (Instagram or Threads container, TikTok
     * publish id, Pinterest or LinkedIn upload) is not rechecked: its media is
     * already on the network. Neither is a target scheduled before TryPost 2.0
     * (`scheduled_before_media_checks`), which publishes its media as the
     * pre-2.0 publishers did.
     */
    private function failForInvalidMedia(): bool
    {
        $context = $this->post->error_context;

        if ($this->post->scheduled_before_media_checks) {
            return false;
        }

        if (PublishCheckpoint::instagramWorkflow($context) !== null || PublishCheckpoint::tiktokPublishId($context) !== null) {
            return false;
        }

        if (filled(PublishCheckpoint::threadsWorkflow($context))) {
            return false;
        }

        if (filled(PublishCheckpoint::pinterestWorkflow($context))) {
            return false;
        }

        if (filled(PublishCheckpoint::linkedInMedia($context))) {
            return false;
        }

        $errors = ContentTypeCompatibleWithMedia::errorsFor(
            [[
                'key' => 'media',
                'content_type' => $this->post->content_type?->value,
            ]],
            (array) ($this->post->media ?? []),
            $this->post->workspace,
        ) ?: ThreadReplies::mediaErrors($this->post->platform, $this->post->meta, $this->post->workspace);

        if ($errors === []) {
            return false;
        }

        $this->failAndFinalize((string) array_first($errors), $this->failureContext([
            'reason' => 'media_invalid',
            'category' => ErrorCategory::MediaFormat->value,
        ]));

        return true;
    }

    /**
     * Counting the channel's posts and moving this one to publishing happen
     * under one lock, so a job of the same channel running at the same time
     * counts this post as in flight. Returns false when the job must stop: the
     * post failed, or the lock was busy and the job was released to try again.
     */
    private function startPublishingWithinDailyLimit(): bool
    {
        if ($this->skipsDailyLimit()) {
            $this->post->markPublicationPublishing();

            return true;
        }

        try {
            return Cache::lock("daily-limit:{$this->post->social_account_id}", self::DAILY_LIMIT_LOCK_SECONDS)
                ->block(self::DAILY_LIMIT_LOCK_WAIT_SECONDS, fn (): bool => $this->startPublishingUnlessLimitReached());
        } catch (LockTimeoutException) {
            $this->release(self::DAILY_LIMIT_LOCK_RETRY_DELAY_SECONDS);

            return false;
        }
    }

    private function startPublishingUnlessLimitReached(): bool
    {
        $limit = DailyPostingLimit::reachedBy($this->post);

        if (blank($limit)) {
            $this->post->writeErrorContext([PublishCheckpoint::DAILY_LIMIT_CHECKED_AT => now()->toIso8601String()]);
            $this->post->markPublicationPublishing();

            return true;
        }

        $this->failForDailyLimit($limit);

        return false;
    }

    /**
     * A post already checked against the limit, or that already reached the
     * network, resumes: failing it now would strand what is live behind a
     * limit it was sent under.
     */
    private function skipsDailyLimit(): bool
    {
        if (PublishCheckpoint::checkedDailyLimit($this->post->error_context)) {
            return true;
        }

        return PublishCheckpoint::mayHaveReachedNetwork($this->post->error_context);
    }

    private function failForDailyLimit(DailyLimit $limit): void
    {
        $this->markFailedForDailyLimit($limit);
        $this->updatePostStatus();
        $this->broadcastStatus();
    }

    /**
     * @param  list<string>  $forgetting
     */
    private function markFailedForDailyLimit(DailyLimit $limit, array $forgetting = []): void
    {
        $cap = DailyPostingLimit::limitFor($this->post, $limit);

        $this->markPlatformAsFailed(
            __("posts.errors.daily_limit.{$limit->value}", [
                'limit' => $cap,
                'network' => $this->post->platform->label(),
            ]),
            [
                'category' => ErrorCategory::DailyLimit->value,
                DailyPostingLimit::FAILURE_LIMIT_KEY => $limit->value,
                DailyPostingLimit::FAILURE_CAP_KEY => $cap,
                'failed_at' => now()->toIso8601String(),
            ],
            $forgetting,
        );
    }

    private function failWithPublishException(SocialPublishException $e): void
    {
        $this->reportCaughtPublishFailure($e);
        $this->markPlatformAsFailed($e->userMessage, $this->failureContext([
            'category' => $e->category->value,
            'platform_error_code' => $e->platformErrorCode,
            'raw_response' => $e->context()['raw_response'],
        ]));
    }

    private function rescheduleForRetry(PlatformUnavailableException $e): void
    {
        $previousContext = self::withSeparateRetryCounters($this->post->error_context ?? []);
        $counterKey = $this->retryCounterKey($e);
        $hasOwnPolicy = $counterKey === self::PROCESSING_RETRY_COUNT_KEY;
        $retryCount = (int) data_get($previousContext, $counterKey, 0) + 1;
        $retryLadder = $this->retryLadder($e);
        $maxRetries = count($retryLadder);
        $retryDelaySeconds = (int) Arr::get($retryLadder, $retryCount - 1, Arr::last($retryLadder));
        $context = [
            ...Arr::except($previousContext, ['max_retries', 'retry_delay_seconds']),
            ...$e->context,
            'category' => ErrorCategory::PlatformUnavailable->value,
            'http_status' => $e->httpStatus,
            $counterKey => $retryCount,
            ...($hasOwnPolicy ? ['max_retries' => $maxRetries, 'retry_delay_seconds' => $retryDelaySeconds] : []),
            'detail' => $e->getMessage(),
        ];

        if ($retryCount > $maxRetries && filled($e->failure)) {
            $this->failWithPublishException($e->failure);

            return;
        }

        if ($retryCount > $maxRetries) {
            $this->reportCaughtPublishFailure($e, [
                'retry_count' => $retryCount,
                'max_retries' => $maxRetries,
            ]);

            $this->markPlatformAsFailed(
                __('posts.errors.platform_unavailable_exhausted'),
                [...$context, 'failed_at' => now()->toIso8601String()],
            );

            return;
        }

        $nextAttemptAt = now()->addSeconds($retryDelaySeconds);

        Log::warning('Publish rescheduled: platform unavailable', [
            'post_id' => $this->post->id,
            'platform' => $this->post->platform->value,
            'next_attempt_at' => $nextAttemptAt->toIso8601String(),
            ...$context,
        ]);

        $this->post->writePublication([
            'publish_status' => PublishStatus::Retrying,
            'error_message' => __('posts.errors.platform_unavailable'),
            'error_context' => [
                ...$context,
                'last_attempt_at' => now()->toIso8601String(),
                'next_attempt_at' => $nextAttemptAt->toIso8601String(),
            ],
        ]);

        $this->release($retryDelaySeconds);
    }

    private function retryCounterKey(PlatformUnavailableException $e): string
    {
        if (filled($e->retryLadderSeconds)) {
            return self::LADDER_RETRY_COUNT_KEY;
        }

        if (filled($e->maxRetries) || filled($e->retryDelaySeconds)) {
            return self::PROCESSING_RETRY_COUNT_KEY;
        }

        return self::RETRY_COUNT_KEY;
    }

    /**
     * The delay before each retry of this cause; its length is the limit.
     *
     * @return list<int>
     */
    private function retryLadder(PlatformUnavailableException $e): array
    {
        if (filled($e->retryLadderSeconds)) {
            return $e->retryLadderSeconds;
        }

        $delaySeconds = $e->retryDelaySeconds ?? self::DEFAULT_RETRY_DELAY_SECONDS;

        return Collection::times($e->maxRetries ?? self::MAX_PLATFORM_UNAVAILABLE_RETRIES, fn (): int => $delaySeconds)->all();
    }

    /**
     * Before TryPost 2.0 a status poll counted on `retry_count` and stored
     * `max_retries`, with no `processing_retry_count`. That count belongs to
     * the poll budget, so the outage count of such a row starts over.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private static function withSeparateRetryCounters(array $context): array
    {
        if (! Arr::has($context, 'max_retries')) {
            return $context;
        }

        if (Arr::has($context, self::PROCESSING_RETRY_COUNT_KEY)) {
            return $context;
        }

        return [
            ...$context,
            self::PROCESSING_RETRY_COUNT_KEY => (int) data_get($context, self::RETRY_COUNT_KEY, 0),
            self::RETRY_COUNT_KEY => 0,
        ];
    }

    /**
     * A limit refusal (rate limit, posting quota, daily cap) is not a failure
     * yet: the target waits in Retrying until `retry_at`, when
     * ProcessScheduledPosts dispatches it again. A refused TikTok publish_id
     * is dead and X media ids expire before a long wait ends, so both are
     * dropped; thread checkpoints stay so the retry resumes.
     * Returns false once the retries are spent.
     */
    private function waitForLimitRetry(SocialPublishException $e): bool
    {
        $previousContext = $this->post->error_context ?? [];
        $retries = LimitRetryPolicy::retriesSoFar($previousContext);
        $retryAt = LimitRetryPolicy::nextAttemptAt($retries, $e->retryAt);

        if ($retryAt === null) {
            return false;
        }

        match ($this->post->platform) {
            SocialPlatform::TikTok => app(TikTokPhotoDerivativeCleaner::class)->cleanup($previousContext, $this->post->id),
            SocialPlatform::GoogleBusiness => app(GoogleBusinessDerivativeCleaner::class)->cleanup($this->post),
            default => null,
        };

        $context = [
            ...Arr::except($previousContext, [
                ...PublishCheckpoint::TIKTOK_PUBLISH_KEYS,
                PublishCheckpoint::X_MEDIA,
                PublishCheckpoint::X_ALT_TEXT,
            ]),
            'category' => ErrorCategory::RateLimit->value,
            'platform_error_code' => $e->platformErrorCode,
            'raw_response' => data_get($e->context(), 'raw_response'),
            LimitRetryPolicy::ATTEMPTS_KEY => $retries + 1,
            'last_attempt_at' => now()->toIso8601String(),
        ];

        Log::warning('Publish waiting for a network limit', [
            'post_id' => $this->post->id,
            'platform' => $this->post->platform->value,
            'platform_error_code' => $e->platformErrorCode,
            'limit_retries' => $retries + 1,
            'retry_at' => $retryAt->toIso8601String(),
        ]);

        $this->post->markPublicationWaitingForLimitRetry($retryAt, $e->userMessage, $context);

        return true;
    }

    /**
     * Every caught publish failure is logged with the post/platform ids that
     * Nightwatch's exception record lacks. Only an expired token and a
     * documented network rejection the user must act on are not reported;
     * everything else can be ours, so it reaches Nightwatch.
     *
     * @param  array<string, mixed>  $context
     */
    private function reportCaughtPublishFailure(Throwable $e, array $context = []): void
    {
        Log::error('Social publish failed', [
            ...(method_exists($e, 'context') ? $e->context() : []),
            'post_id' => $this->post->id,
            'platform' => $this->post->platform->value,
            'content_type' => $this->post->content_type?->value,
            'exception' => $e::class,
            'message' => $e->getMessage(),
            ...$context,
            'media' => $this->mediaSnapshot(),
        ]);

        if ($e instanceof TokenExpiredException || ($e instanceof SocialPublishException && $e->isNetworkRejection())) {
            return;
        }

        report($e);
    }

    /**
     * Nightwatch's exception record is class/message/stack only. The
     * structured log needs the media the platform tried to pull so a
     * CDN miss can be told from an API rejection.
     *
     * @return list<array{url: ?string, mime_type: ?string, size: ?int, type: ?string}>
     */
    private function mediaSnapshot(): array
    {
        $media = $this->post->media;

        if (! is_array($media)) {
            return [];
        }

        return array_values(array_map(function (mixed $item): array {
            $item = is_array($item) ? $item : [];
            $url = data_get($item, 'url');
            $mimeType = data_get($item, 'mime_type');
            $path = data_get($item, 'original_filename') ?? data_get($item, 'path');
            $type = MediaType::classify(
                is_string($mimeType) ? $mimeType : null,
                is_string($path) ? $path : null,
            );

            return [
                'url' => is_string($url) ? $url : null,
                'mime_type' => is_string($mimeType) ? $mimeType : null,
                'size' => is_numeric(data_get($item, 'size')) ? (int) data_get($item, 'size') : null,
                'type' => $type?->value,
            ];
        }, $media));
    }

    private function failWithExpiredToken(TokenExpiredException $e): void
    {
        $this->markPlatformAsFailed($e->getMessage(), [
            'category' => ErrorCategory::TokenExpired->value,
            'platform_error_code' => $e->platformErrorCode,
            'failed_at' => now()->toIso8601String(),
        ]);
        $this->post->socialAccount->markAsTokenExpired($e->getMessage());
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @param  list<string>  $forgetting
     */
    private function markPlatformAsFailed(string $message, ?array $context = null, array $forgetting = []): void
    {
        $previousContext = Arr::except($this->post->error_context ?? [], $forgetting);

        match ($this->post->platform) {
            SocialPlatform::TikTok => app(TikTokPhotoDerivativeCleaner::class)->cleanupUnlessPublishInFlight(
                $previousContext,
                $this->post->id,
            ),
            SocialPlatform::GoogleBusiness => app(GoogleBusinessDerivativeCleaner::class)->cleanup($this->post),
            default => null,
        };

        $failureContext = Arr::except([...$previousContext, ...($context ?? [])], PublishCheckpoint::DAILY_LIMIT_CHECKED_AT);

        if (PublishCheckpoint::instagramCommentIsUnconfirmed($failureContext)) {
            $message = __('posts.errors.instagram.comment_unconfirmed');
        }

        if (PublishCheckpoint::xPostIsUnconfirmed($failureContext)) {
            $message = __('posts.errors.x.post_unconfirmed');
        }

        if (PublishCheckpoint::pinterestPinIsUnconfirmed($failureContext)) {
            $message = __('posts.errors.pinterest.pin_unconfirmed');
        }

        if (PublishCheckpoint::linkedInPostIsUnconfirmed($failureContext) && ! $this->networkRefusedContent($failureContext)) {
            $message = __('posts.errors.linkedin.post_unconfirmed');
        }

        $this->post->markPublicationFailed(
            ThreadProgress::failureMessage($this->post, $message, $failureContext),
            $failureContext === [] ? null : $failureContext,
        );
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function networkRefusedContent(array $context): bool
    {
        return ErrorCategory::tryFromContext($context) === ErrorCategory::ContentPolicy;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function failureContext(array $extra = []): array
    {
        return [
            ...$extra,
            'failed_at' => now()->toIso8601String(),
            'content_length' => mb_strlen($this->post->content ?? ''),
            'media_count' => count($this->post->media ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $context
     */
    private function failAndFinalize(string $message, ?array $context = null): void
    {
        $this->markPlatformAsFailed($message, $context);
        $this->updatePostStatus();
        $this->broadcastStatus();
    }

    private function broadcastStatus(): void
    {
        PostStatusUpdated::dispatch($this->post->fresh());
    }

    /**
     * A user-safe failure message: only our own publish exceptions are shown
     * verbatim; anything else is genericized so internals never reach the email.
     */
    private function safeFailureMessage(Throwable $e): string
    {
        return $e instanceof SocialPublishException
            ? $e->userMessage
            : 'An unexpected error occurred while publishing. Please try again.';
    }

    private function getPublisher(): LinkedInPublisher|LinkedInPagePublisher|XPublisher|TikTokPublisher|YouTubePublisher|FacebookPublisher|InstagramPublisher|ThreadsPublisher|PinterestPublisher|BlueskyPublisher|MastodonPublisher|TelegramPublisher|DiscordPublisher|GoogleBusinessPublisher
    {
        return match ($this->post->platform) {
            SocialPlatform::LinkedIn => app(LinkedInPublisher::class),
            SocialPlatform::LinkedInPage => app(LinkedInPagePublisher::class),
            SocialPlatform::X => app(XPublisher::class),
            SocialPlatform::TikTok => app(TikTokPublisher::class),
            SocialPlatform::YouTube => app(YouTubePublisher::class),
            SocialPlatform::Facebook => app(FacebookPublisher::class),
            SocialPlatform::Instagram, SocialPlatform::InstagramFacebook => app(InstagramPublisher::class),
            SocialPlatform::Threads => app(ThreadsPublisher::class),
            SocialPlatform::Pinterest => app(PinterestPublisher::class),
            SocialPlatform::Bluesky => app(BlueskyPublisher::class),
            SocialPlatform::Mastodon => app(MastodonPublisher::class),
            SocialPlatform::Telegram => app(TelegramPublisher::class),
            SocialPlatform::Discord => app(DiscordPublisher::class),
            SocialPlatform::GoogleBusiness => app(GoogleBusinessPublisher::class),
        };
    }

    private function updatePostStatus(): void
    {
        app(FinalizePostPublication::class)->handle($this->post);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('PublishToSocialPlatform job failed permanently', [
            'post_id' => $this->post->id,
            'platform' => $this->post->platform->value,
            'error' => $exception?->getMessage(),
        ]);

        $this->post->refresh();

        if ($this->post->publish_status->isClosed() || $this->post->isPublicationWaitingForLimitRetry()) {
            return;
        }

        $this->failAndFinalize(
            $exception ? $this->safeFailureMessage($exception) : 'Unknown error',
            [
                'category' => ErrorCategory::JobFailed->value,
                'failed_at' => now()->toIso8601String(),
            ],
        );
    }
}
