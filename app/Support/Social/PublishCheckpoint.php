<?php

declare(strict_types=1);

namespace App\Support\Social;

use Carbon\CarbonImmutable;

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

    public const string INSTAGRAM_WORKFLOW = 'instagram_workflow';

    public const string INSTAGRAM_STATUS = 'instagram_status';

    public const string INSTAGRAM_COMMENT_PENDING = 'instagram_comment_pending';

    public const string X_MEDIA = 'x_media';

    public const string X_CREATE_PENDING = 'x_create_pending';

    /**
     * @param  array<string, mixed>|null  $context
     */
    public static function tiktokPublishId(?array $context): ?string
    {
        $value = data_get($context, self::TIKTOK_PUBLISH_ID);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * When TikTok accepted the publish, which the status checks are timed from.
     *
     * @param  array<string, mixed>|null  $context
     */
    public static function tiktokInitAt(?array $context): ?CarbonImmutable
    {
        $value = data_get($context, self::TIKTOK_INIT_AT);

        if (blank($value) || ! is_string($value)) {
            return null;
        }

        return rescue(fn (): CarbonImmutable => CarbonImmutable::parse($value), null, report: false);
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
        $value = data_get($context, self::TIKTOK_STATUS);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array<string, mixed>|null
     */
    public static function instagramWorkflow(?array $context): ?array
    {
        $workflow = data_get($context, self::INSTAGRAM_WORKFLOW);

        if (! is_array($workflow)) {
            return null;
        }

        return filled($workflow) ? $workflow : null;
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
    public static function xCreateIsUnconfirmed(?array $context): bool
    {
        $segment = data_get($context, [self::X_CREATE_PENDING, 'segment']);

        if (! is_int($segment) || self::isConfirmedMissing($context)) {
            return false;
        }

        return blank(data_get($context, [ThreadProgress::KEY, $segment, 'id']));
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

        if (! self::isConfirmedMissing($context) || blank($key)) {
            return null;
        }

        return $key;
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @return array<string, mixed>|null
     */
    public static function markXCreateConfirmedMissing(?array $context): ?array
    {
        $pending = data_get($context, self::X_CREATE_PENDING);

        if (! is_array($pending)) {
            return null;
        }

        if (self::isConfirmedMissing($context) || self::xCreateIsUnconfirmed($context)) {
            return [...$pending, 'confirmed_missing' => true];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $context
     */
    public static function instagramStatus(?array $context): ?string
    {
        $value = data_get($context, self::INSTAGRAM_STATUS);

        return is_string($value) && $value !== '' ? $value : null;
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

        return array_filter(
            array_map(fn (mixed $id): ?string => is_scalar($id) && (string) $id !== '' ? (string) $id : null, $media),
            fn (?string $id): bool => $id !== null,
        );
    }

    /**
     * @param  array<string, mixed>|null  $context
     */
    private static function isConfirmedMissing(?array $context): bool
    {
        return data_get($context, [self::X_CREATE_PENDING, 'confirmed_missing']) === true;
    }
}
