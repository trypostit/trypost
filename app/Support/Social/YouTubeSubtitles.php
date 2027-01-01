<?php

declare(strict_types=1);

namespace App\Support\Social;

use App\Enums\Post\Origin;
use App\Enums\Post\PublishStatus;
use App\Enums\SocialAccount\Platform;
use App\Models\Post;

/**
 * The subtitle file of a YouTube video (`meta.subtitles`: its language and the
 * text of an SRT or VTT file), which `SetYouTubeSubtitles` adds once the video
 * is up. Subtitles YouTube did not take leave a warning in
 * posts.error_context; the post stays published.
 */
final class YouTubeSubtitles
{
    public const string WARNING = 'youtube_subtitles_warning';

    public const string FAILURE = 'youtube_subtitles_failure';

    /** Far more than the subtitles of a three minute Short; YouTube itself takes 20 MB. */
    public const int MAX_BYTES = 64 * 1024;

    /** A BCP 47 tag as YouTube writes them: a language, with an optional script and region (`ar`, `pt-BR`, `zh-Hant`). */
    public const string LANGUAGE_PATTERN = '/^[a-z]{2,3}(-[A-Z][a-z]{3})?(-([A-Z]{2}|[0-9]{3}))?$/D';

    private const string CUE_TIMING_PATTERN = '/^\s*(\d{2,}:)?[0-5]\d:[0-5]\d[.,]\d{3}\s+-->\s+(\d{2,}:)?[0-5]\d:[0-5]\d[.,]\d{3}/m';

    /** A YouTube video TryPost published with a subtitle file, waiting for it. */
    public static function isAwaitedBy(Post $post): bool
    {
        return $post->platform === Platform::YouTube
            && $post->origin === Origin::TryPost
            && $post->publish_status === PublishStatus::Published
            && filled($post->platform_post_id)
            && filled(data_get($post->meta, 'subtitles.content'));
    }

    /** The lang key of why YouTube could not use this text as a subtitle file, if it could not. */
    public static function violation(mixed $content): ?string
    {
        if (! is_string($content) || ! mb_check_encoding($content, 'UTF-8')) {
            return 'posts.form.youtube.subtitles_invalid';
        }

        if (strlen($content) > self::MAX_BYTES) {
            return 'posts.form.youtube.subtitles_max';
        }

        if (preg_match(self::CUE_TIMING_PATTERN, $content) !== 1) {
            return 'posts.form.youtube.subtitles_invalid';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $context
     */
    public static function hasWarning(?array $context): bool
    {
        return data_get($context, self::WARNING) === true;
    }

    /**
     * The warning sits next to the publication result, which publishing again clears.
     *
     * @param  array<string, mixed>  $failure
     */
    public static function recordWarning(Post $post, array $failure): void
    {
        $post->refresh()->writeErrorContext([self::WARNING => true, self::FAILURE => $failure]);
    }
}
