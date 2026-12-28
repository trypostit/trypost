<?php

declare(strict_types=1);

namespace App\Support\Social;

use App\Enums\Facebook\AiLabelFailure;
use App\Enums\Post\Origin;
use App\Enums\Post\PublishStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Models\Post;

/**
 * The AI label of a Facebook Page post. Meta takes it only by editing a post
 * that is already live (`LabelFacebookPost`); a Reel and a video Story carry
 * it in the request that publishes them.
 */
final class FacebookAiLabel
{
    public const string WARNING = 'facebook_ai_label_warning';

    public const string FAILURE = 'facebook_ai_label_failure';

    public static function isAwaitedBy(Post $post): bool
    {
        return $post->platform === Platform::Facebook
            && $post->origin === Origin::TryPost
            && $post->publish_status === PublishStatus::Published
            && filled($post->platform_post_id)
            && $post->content_type === ContentType::FacebookPost
            && self::isRequestedBy($post);
    }

    public static function isRequestedBy(Post $post): bool
    {
        return data_get($post->meta, 'is_ai_generated') === true;
    }

    public static function isVideo(Post $post): bool
    {
        return $post->mediaItems->first()?->isVideo() === true;
    }

    /**
     * @param  array<string, mixed>|null  $context
     */
    public static function hasWarning(?array $context): bool
    {
        return data_get($context, self::WARNING) === true;
    }

    /**
     * @param  array<string, int|string>  $detail
     */
    public static function recordWarning(Post $post, AiLabelFailure $reason, array $detail = []): void
    {
        $post->writePublication(['error_context' => [
            ...($post->error_context ?? []),
            self::WARNING => true,
            self::FAILURE => [...$detail, 'reason' => $reason->value],
        ]]);
    }
}
