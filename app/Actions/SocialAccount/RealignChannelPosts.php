<?php

declare(strict_types=1);

namespace App\Actions\SocialAccount;

use App\Enums\Post\PublishStatus;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Social\ErrorCategory;
use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A post carries its own platform snapshot, which picks the publisher, the
 * queue and the scopes checked before publishing. Reconnecting a channel
 * through the other variant of its network (Instagram directly after
 * Facebook, a LinkedIn profile after its page) moves the posts still to
 * publish to the new platform, so they do not fail on permissions they never
 * needed. Published posts keep the variant that sent them, and a publishing
 * one has a job that already read its snapshot.
 */
class RealignChannelPosts
{
    public static function execute(SocialAccount $channel, Platform $from, Platform $to): void
    {
        if ($from === $to) {
            return;
        }

        $failedForDailyLimit = self::failedForDailyLimit($channel);

        $stillToPublish = fn (): HasMany => $channel->posts()->where(fn (Builder $post): Builder => $post
            ->publicationIn(PublishStatus::Pending, PublishStatus::Retrying)
            ->orWhere(fn (Builder $failed): Builder => $failed
                ->where('posts.status', PostStatus::Failed)
                ->whereKey($failedForDailyLimit)));

        $stillToPublish()
            ->whereNotIn('posts.content_type', ContentType::forPlatform($to))
            ->toBase()
            ->update(['content_type' => ContentType::defaultFor($to)->value, 'publication_updated_at' => now()]);

        $stillToPublish()
            ->toBase()
            ->update(['platform' => $to->value, 'publication_updated_at' => now()]);
    }

    /**
     * @return list<string>
     */
    private static function failedForDailyLimit(SocialAccount $channel): array
    {
        return $channel->posts()
            ->where('posts.status', PostStatus::Failed)
            ->where('posts.error_context->category', ErrorCategory::DailyLimit->value)
            ->get(['posts.id', 'posts.status', 'posts.error_context'])
            ->filter(fn (Post $post): bool => $post->isFailedForDailyLimit())
            ->modelKeys();
    }
}
