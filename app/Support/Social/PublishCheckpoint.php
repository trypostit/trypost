<?php

declare(strict_types=1);

namespace App\Support\Social;

use App\Exceptions\Social\ErrorCategory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;

/**
 * Shared keys and readers for in-flight publish checkpoints on
 * posts.error_context. Used by the publishers, the TikTok
 * derivative cleaner, and RetryFailedPost.
 */
final class PublishCheckpoint
{
    public const string TIKTOK_PUBLISH_ID = 'tiktok_publish_id';

    public const string TIKTOK_STATUS = 'tiktok_status';

    public const string TIKTOK_INIT_AT = 'tiktok_init_at';

    public const string TIKTOK_DERIVATIVE_PATHS = 'tiktok_derivative_paths';

    /**
     * Everything one TikTok publish leaves in the context, dropped together
     * once TikTok refused it.
     *
     * @var list<string>
     */
    public const array TIKTOK_PUBLISH = [self::TIKTOK_PUBLISH_ID, self::TIKTOK_STATUS, self::TIKTOK_INIT_AT, self::TIKTOK_DERIVATIVE_PATHS];

    public const string INSTAGRAM_WORKFLOW = 'instagram_workflow';

    public const string FINAL_CONTAINER = 'final_container';

    public const string PUBLISH_SENT = 'publish_sent';

    public const string INSTAGRAM_STATUS = 'instagram_status';

    public const string INSTAGRAM_COMMENT_PENDING = 'instagram_comment_pending';

    public const string X_MEDIA = 'x_media';

    public const string X_ALT_TEXT = 'x_alt_text';

    public const string X_CREATE_PENDING = 'x_create_pending';

    public const string THREADS_WORKFLOW = 'threads_workflow';

    public const string PINTEREST_WORKFLOW = 'pinterest_workflow';

    public const string PINTEREST_PIN_PENDING = 'pinterest_pin_pending';

    public const string DAILY_LIMIT_PASSED = 'daily_limit_passed_at';

    public const string DAILY_LIMIT = 'daily_limit';

    public const string DAILY_LIMIT_CAP = 'limit';

    private const array KEEPS_X_MEDIA = [ErrorCategory::InsufficientBalance, ErrorCategory::DailyLimit];

    /**
     * @param  array<string, mixed>|null  $context
     */
    public static function passedDailyLimit(?array $context): bool
    {
        return filled(data_get($context, self::DAILY_LIMIT_PASSED));
    }

    /**
     * @param  array<string, mixed>|null  $context
     */
    public static function tiktokPublishId(?array $context): ?string
    {
        return self::string($context, self::TIKTOK_PUBLISH_ID);
    }

    /**
     * When TikTok accepted the publish, which the status checks are timed from.
     *
     * @param  array<string, mixed>|null  $context
     */
    public static function tiktokInitAt(?array $context): ?CarbonImmutable
    {
        return transform(
            self::string($context, self::TIKTOK_INIT_AT),
            fn (string $value): ?CarbonImmutable => rescue(fn (): CarbonImmutable => CarbonImmutable::parse($value), null, report: false),
        );
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array<array-key, mixed>
     */
    public static function tiktokDerivativePaths(?array $context): array
    {
        $paths = data_get($context, self::TIKTOK_DERIVATIVE_PATHS, []);

        return is_array($paths) ? $paths : [];
    }

    /**
     * @param  array<string, mixed>|null  $context
     */
    public static function tiktokStatus(?array $context): ?string
    {
        return self::string($context, self::TIKTOK_STATUS);
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array<string, mixed>|null
     */
    public static function instagramWorkflow(?array $context): ?array
    {
        return self::workflow($context, self::INSTAGRAM_WORKFLOW);
    }

    /**
     * A first comment was sent and Instagram never confirmed it: it is still
     * pending and no comment id was checkpointed after the post.
     *
     * @param  array<string, mixed>|null  $context
     */
    public static function instagramCommentIsUnconfirmed(?array $context): bool
    {
        if (data_get($context, self::INSTAGRAM_COMMENT_PENDING) !== true) {
            return false;
        }

        return blank(data_get($context, [ThreadProgress::KEY, 1, 'id']));
    }

    /**
     * A segment's create was sent and X never answered: it may be live, so
     * nothing may send it again until an operator confirms it is missing.
     *
     * @param  array<string, mixed>|null  $context
     */
    public static function xPostIsUnconfirmed(?array $context): bool
    {
        $segment = data_get($context, [self::X_CREATE_PENDING, 'segment']);

        if (! is_int($segment) || self::xPostIsConfirmedMissing($context)) {
            return false;
        }

        return blank(self::xCheckpointedId($context, $segment));
    }

    /**
     * The X id checkpointed for a segment. A segment whose text changed is
     * created again while its old entry stays checkpointed until the new one
     * goes live, so that entry never answers a create sent with another hash.
     *
     * @param  array<string, mixed>|null  $context
     */
    public static function xCheckpointedId(?array $context, int $segment): ?string
    {
        $checkpointed = data_get($context, [ThreadProgress::KEY, $segment]);

        if (blank(data_get($checkpointed, 'id'))) {
            return null;
        }

        if (self::xCreatePendingOtherThan($context, $segment, (string) data_get($checkpointed, 'hash'))) {
            return null;
        }

        return (string) data_get($checkpointed, 'id');
    }

    /**
     * The charge key of an X create someone confirmed is missing on X: the
     * only charge the next attempt may reuse, since X never got its request.
     *
     * @param  array<string, mixed>|null  $context
     */
    public static function xConfirmedMissingCreateKey(?array $context): ?string
    {
        $key = data_get($context, [self::X_CREATE_PENDING, 'key']);

        if (! self::xPostIsConfirmedMissing($context) || blank($key)) {
            return null;
        }

        return $key;
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array<string, mixed>|null
     */
    public static function xPostConfirmedMissingMarker(?array $context): ?array
    {
        $pending = data_get($context, self::X_CREATE_PENDING);

        if (! is_array($pending)) {
            return null;
        }

        if (self::xPostIsConfirmedMissing($context) || self::xPostIsUnconfirmed($context)) {
            return [...$pending, 'confirmed_missing' => true];
        }

        return null;
    }

    /**
     * Something of the post is live on the network, or a request was sent that
     * the network may have acted on: publishing it again resumes, never starts over.
     *
     * @param  array<string, mixed>|null  $context
     */
    public static function reachedNetwork(?array $context): bool
    {
        if (ThreadProgress::hasPublishedRoot($context)) {
            return true;
        }

        if (filled(self::tiktokPublishId($context))) {
            return true;
        }

        if (self::containerMayBeLive(self::instagramWorkflow($context))) {
            return true;
        }

        if (self::containerMayBeLive(self::threadsWorkflow($context))) {
            return true;
        }

        if (is_array(data_get($context, self::X_CREATE_PENDING))) {
            return true;
        }

        if (data_get($context, self::INSTAGRAM_COMMENT_PENDING) === true) {
            return true;
        }

        return self::pinterestPinIsUnconfirmed($context);
    }

    /**
     * A container whose publish request was sent and never answered may already
     * be live, so only a resume of that container, which reads its status first,
     * may send it. Only a container marked not sent (still processing) is known
     * not to be live: one checkpointed before the mark existed may have been sent.
     *
     * @param  array<string, mixed>|null  $workflow
     */
    private static function containerMayBeLive(?array $workflow): bool
    {
        if (filled(data_get($workflow, 'media_id'))) {
            return true;
        }

        if (blank(data_get($workflow, 'container_id'))) {
            return false;
        }

        if (data_get($workflow, 'stage') !== self::FINAL_CONTAINER) {
            return false;
        }

        return self::containerPublishMayBeSent($workflow);
    }

    /**
     * @param  array<string, mixed>|null  $workflow
     */
    public static function containerPublishMayBeSent(?array $workflow): bool
    {
        return data_get($workflow, self::PUBLISH_SENT) !== false;
    }

    /**
     * @param  array<string, mixed>|null  $context
     */
    public static function instagramStatus(?array $context): ?string
    {
        return self::string($context, self::INSTAGRAM_STATUS);
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array<string, mixed>|null
     */
    public static function threadsWorkflow(?array $context): ?array
    {
        return self::workflow($context, self::THREADS_WORKFLOW);
    }

    /**
     * The key of one post of a Threads thread: its text and media, and the
     * options of its container (topic, poll, ghost post, the post it replies
     * to), so an edit between two attempts starts a new container.
     *
     * @param  array<string, mixed>  $options
     */
    public static function threadsSegment(string $segmentHash, array $options): string
    {
        return sha1((string) json_encode([$segmentHash, $options]));
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array<string, mixed>|null
     */
    public static function pinterestWorkflow(?array $context): ?array
    {
        return self::workflow($context, self::PINTEREST_WORKFLOW);
    }

    /**
     * @param  array<string, mixed>|null  $context
     */
    public static function pinterestPinIsUnconfirmed(?array $context): bool
    {
        return data_get($context, self::PINTEREST_PIN_PENDING) === true;
    }

    /**
     * The key of the video a Pinterest upload was made from. The Pin's text,
     * link, board and cover frame go with the Pin, not with the upload, so
     * they are left out: editing them never uploads the video again.
     */
    public static function pinterestMediaKey(string $mediaItemId, string $url): string
    {
        return sha1((string) json_encode([$mediaItemId, $url]));
    }

    /**
     * X media ids already uploaded for this target, keyed by media item id.
     *
     * @param  array<string, mixed>|null  $context
     * @return array<string, string>
     */
    public static function xMedia(?array $context): array
    {
        $media = data_get($context, self::X_MEDIA);

        if (! is_array($media)) {
            return [];
        }

        return collect($media)
            ->filter(fn (mixed $id): bool => is_scalar($id) && filled((string) $id))
            ->map(fn (mixed $id): string => (string) $id)
            ->all();
    }

    /**
     * The alt texts X already holds, each keyed by its media id and its text,
     * so an alt text edited since is sent again on the same media.
     *
     * @param  array<string, mixed>|null  $context
     * @return list<string>
     */
    public static function xAltTextKeys(?array $context): array
    {
        $keys = data_get($context, self::X_ALT_TEXT);

        if (! is_array($keys)) {
            return [];
        }

        return collect($keys)
            ->filter(fn (mixed $id): bool => is_string($id) && filled($id))
            ->values()
            ->all();
    }

    public static function xAltTextKey(string $mediaId, string $altText): string
    {
        return sha1((string) json_encode([$mediaId, $altText]));
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array<string, mixed>|null
     */
    private static function workflow(?array $context, string $key): ?array
    {
        $workflow = data_get($context, $key);

        if (! is_array($workflow)) {
            return null;
        }

        return filled($workflow) ? $workflow : null;
    }

    /**
     * @param  array<string, mixed>|null  $context
     */
    private static function string(?array $context, string $key): ?string
    {
        $value = data_get($context, $key);

        if (! is_string($value)) {
            return null;
        }

        return filled($value) ? $value : null;
    }

    /**
     * Keep in-flight checkpoints only. Confirmed remote failures must start over,
     * except the live segments of a thread, which are never posted twice.
     *
     * @param  array<string, mixed>|null  $context
     * @return array<string, mixed>|null
     */
    public static function keptForRetry(?array $context): ?array
    {
        $checkpoints = Arr::whereNotNull([
            ThreadProgress::KEY => self::retryThreadProgress($context),
            ...self::networkCheckpoints($context),
            ...self::xMediaCheckpoints($context),
            self::X_CREATE_PENDING => self::xPostConfirmedMissingMarker($context),
        ]);

        return filled($checkpoints) ? $checkpoints : null;
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array<array-key, mixed>|null
     */
    private static function retryThreadProgress(?array $context): ?array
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
    private static function networkCheckpoints(?array $context): array
    {
        if (! self::canResume($context)) {
            return [];
        }

        return [
            self::TIKTOK_PUBLISH_ID => self::tiktokPublishId($context),
            self::TIKTOK_DERIVATIVE_PATHS => self::retryTiktokDerivativePaths($context),
            self::INSTAGRAM_WORKFLOW => self::instagramWorkflow($context),
            self::THREADS_WORKFLOW => self::threadsWorkflow($context),
            self::PINTEREST_WORKFLOW => self::pinterestWorkflow($context),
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
    private static function xMediaCheckpoints(?array $context): array
    {
        if (! collect(self::KEEPS_X_MEDIA)->containsStrict(ErrorCategory::tryFromContext($context))) {
            return [];
        }

        return self::xMediaHeld($context);
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array<string, mixed>
     */
    private static function xMediaHeld(?array $context): array
    {
        $media = self::xMedia($context);
        $altText = self::xAltTextKeys($context);

        return [
            self::X_MEDIA => filled($media) ? $media : null,
            self::X_ALT_TEXT => filled($altText) ? $altText : null,
        ];
    }

    /**
     * A Pin checked missing on Pinterest reuses the video Pinterest already
     * processed, whatever lost its answer. A container whose publish may have
     * gone out is resumed whatever the failure, so a retry never posts it twice.
     *
     * @param  array<string, mixed>|null  $context
     */
    private static function canResume(?array $context): bool
    {
        if (self::pinterestPinIsUnconfirmed($context)) {
            return true;
        }

        if (self::containerMayBeLive(self::instagramWorkflow($context))) {
            return true;
        }

        if (self::containerMayBeLive(self::threadsWorkflow($context))) {
            return true;
        }

        return ErrorCategory::tryFromContext($context)?->isResumable() === true;
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array<array-key, mixed>|null
     */
    private static function retryTiktokDerivativePaths(?array $context): ?array
    {
        if (blank(self::tiktokPublishId($context))) {
            return null;
        }

        $paths = self::tiktokDerivativePaths($context);

        return filled($paths) ? $paths : null;
    }

    /**
     * A post failed for the daily posting limit never reached the network, so when
     * it is sent again, possibly edited, it keeps only the checkpoints keyed by its
     * content: the Threads containers, the Pinterest upload and the media X holds.
     *
     * @param  array<string, mixed>|null  $context
     * @return array<string, mixed>|null
     */
    public static function keptForReschedule(?array $context): ?array
    {
        $kept = Arr::whereNotNull([
            self::THREADS_WORKFLOW => self::threadsWorkflow($context),
            self::PINTEREST_WORKFLOW => self::pinterestWorkflow($context),
            ...self::xMediaHeld($context),
        ]);

        return filled($kept) ? $kept : null;
    }

    /**
     * @param  array<string, mixed>|null  $context
     */
    private static function xCreatePendingOtherThan(?array $context, int $segment, string $hash): bool
    {
        $pending = data_get($context, self::X_CREATE_PENDING);

        if (data_get($pending, 'segment') !== $segment) {
            return false;
        }

        return (string) data_get($pending, 'hash') !== $hash;
    }

    /**
     * @param  array<string, mixed>|null  $context
     */
    private static function xPostIsConfirmedMissing(?array $context): bool
    {
        return data_get($context, [self::X_CREATE_PENDING, 'confirmed_missing']) === true;
    }
}
