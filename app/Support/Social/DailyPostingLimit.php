<?php

declare(strict_types=1);

namespace App\Support\Social;

use App\Enums\Post\DailyLimit;
use App\Enums\Post\PublishStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Jobs\PublishToSocialPlatform;
use App\Models\Post;
use App\Services\Social\Meta\PublishingQuota;
use App\Support\ThreadReplies;
use Illuminate\Database\Eloquent\Builder;

class DailyPostingLimit
{
    private const int WINDOW_HOURS = 24;

    private const int IN_FLIGHT_HOURS = 1;

    private const array THREAD_WEIGHT_PLATFORMS = [Platform::X, Platform::Bluesky, Platform::Mastodon];

    private const array QUOTA_PLATFORMS = [Platform::Instagram, Platform::InstagramFacebook, Platform::Threads];

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function weight(Platform $platform, array $meta): int
    {
        if (! in_array($platform, self::THREAD_WEIGHT_PLATFORMS, true)) {
            return 1;
        }

        return 1 + count(ThreadReplies::of($meta));
    }

    public static function exceededBy(Post $post): ?DailyLimit
    {
        foreach ([DailyLimit::Channel, DailyLimit::FacebookReels, DailyLimit::YouTubeApp] as $limit) {
            if (self::exceeds($post, $limit)) {
                return $limit;
            }
        }

        if (self::quotaExhausted($post)) {
            return DailyLimit::NetworkQuota;
        }

        return null;
    }

    public static function limitFor(Post $post, DailyLimit $limit): ?int
    {
        return match ($limit) {
            DailyLimit::Channel => $post->socialAccount->dailyPostLimit(),
            DailyLimit::FacebookReels => $post->socialAccount->dailyReelLimit(),
            DailyLimit::YouTubeApp => self::youtubeAppLimit(),
            DailyLimit::NetworkQuota => null,
        };
    }

    public static function youtubeAppLimit(): ?int
    {
        return config('trypost.platforms.youtube.app_daily_upload_limit');
    }

    private static function quotaExhausted(Post $post): bool
    {
        if (! in_array($post->platform, self::QUOTA_PLATFORMS, true)) {
            return false;
        }

        $remaining = app(PublishingQuota::class)->remaining($post->socialAccount);

        return $remaining !== null && $remaining <= 0;
    }

    private static function exceeds(Post $post, DailyLimit $limit): bool
    {
        $cap = self::limitFor($post, $limit);

        if ($cap === null || ! self::applies($post, $limit)) {
            return false;
        }

        return self::used($post, $limit) + self::weight($post->platform, (array) $post->meta) > $cap;
    }

    private static function applies(Post $post, DailyLimit $limit): bool
    {
        return match ($limit) {
            DailyLimit::Channel => true,
            DailyLimit::FacebookReels => $post->content_type === ContentType::FacebookReel,
            DailyLimit::YouTubeApp => $post->platform === Platform::YouTube,
            DailyLimit::NetworkQuota => false,
        };
    }

    private static function used(Post $post, DailyLimit $limit): int
    {
        $rows = self::counted($post->id)
            ->when($limit === DailyLimit::YouTubeApp,
                fn (Builder $query) => $query->where('posts.platform', Platform::YouTube),
                fn (Builder $query) => $query->where('posts.social_account_id', $post->social_account_id))
            ->when($limit === DailyLimit::FacebookReels,
                fn (Builder $query) => $query->where('posts.content_type', ContentType::FacebookReel))
            ->get(['posts.platform', 'posts.meta']);

        return $rows->sum(fn (Post $row): int => self::weight($row->platform, (array) $row->meta));
    }

    /**
     * @return Builder<Post>
     */
    private static function counted(string $excludedPostId): Builder
    {
        $now = now();
        $windowStart = $now->subHours(self::WINDOW_HOURS);

        return Post::query()
            ->createdInTryPost()
            ->where('posts.id', '!=', $excludedPostId)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $sent) => $sent
                    ->whereIn('posts.publish_status', [PublishStatus::Published, PublishStatus::Deleted, PublishStatus::PendingReview])
                    ->where(fn (Builder $at) => $at
                        ->where(fn (Builder $submitted) => $submitted
                            ->where('posts.submitted_at', '>', $windowStart)
                            ->where('posts.submitted_at', '<=', $now))
                        ->orWhere(fn (Builder $published) => $published
                            ->whereNull('posts.submitted_at')
                            ->where('posts.published_at', '>', $windowStart)
                            ->where('posts.published_at', '<=', $now))))
                ->orWhere(fn (Builder $inFlight) => $inFlight
                    ->where('posts.publish_status', PublishStatus::Publishing)
                    ->where('posts.publication_updated_at', '>=', $now->subHours(self::IN_FLIGHT_HOURS)))
                ->orWhere(fn (Builder $retrying) => $retrying
                    ->where('posts.publish_status', PublishStatus::Retrying)
                    ->whereNotNull('posts.error_context->'.PublishToSocialPlatform::DAILY_LIMIT_PASSED_KEY)));
    }
}
