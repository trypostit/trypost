<?php

declare(strict_types=1);

namespace App\Support\Social;

use App\Enums\Post\DailyLimit;
use App\Enums\Post\PublishStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Social\Meta\PublishingQuota;
use App\Support\ThreadReplies;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

class DailyPostingLimit
{
    public const string FAILURE_LIMIT_KEY = 'daily_limit';

    public const string FAILURE_CAP_KEY = 'limit';

    /** The expression of the posts_social_account_id_attempted_at_index: a query only uses the index while the two match. */
    public const string ATTEMPTED_AT = 'coalesce(posts.submitted_at, posts.published_at, posts.publication_updated_at)';

    private const int WINDOW_HOURS = 24;

    private const int IN_FLIGHT_HOURS = 1;

    private const array THREAD_SEGMENT_PLATFORMS = [Platform::X, Platform::Bluesky, Platform::Mastodon];

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function weight(Platform $platform, array $meta): int
    {
        if (! self::countsThreadSegments($platform)) {
            return 1;
        }

        return 1 + count(ThreadReplies::fromMeta($meta));
    }

    public static function reachedBy(Post $post): ?DailyLimit
    {
        foreach ([DailyLimit::Channel, DailyLimit::FacebookReels] as $limit) {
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
            DailyLimit::Channel => self::forChannel($post->socialAccount),
            DailyLimit::FacebookReels => config()->integer('trypost.platforms.facebook.daily_reel_limit'),
            DailyLimit::NetworkQuota => null,
        };
    }

    public static function forChannel(SocialAccount $channel): int
    {
        if (filled($channel->verified_badge)) {
            return config()->integer('trypost.platforms.x.daily_post_limit_verified');
        }

        return config()->integer("trypost.platforms.{$channel->platform->value}.daily_post_limit");
    }

    private static function quotaExhausted(Post $post): bool
    {
        $remaining = app(PublishingQuota::class)->remaining($post->socialAccount);

        if (blank($remaining)) {
            return false;
        }

        return $remaining <= 0;
    }

    private static function exceeds(Post $post, DailyLimit $limit): bool
    {
        if (! self::applies($post, $limit)) {
            return false;
        }

        $cap = self::limitFor($post, $limit);

        return self::countedPosts($post, $limit) + self::weight($post->platform, Arr::wrap($post->meta)) > $cap;
    }

    private static function applies(Post $post, DailyLimit $limit): bool
    {
        return match ($limit) {
            DailyLimit::Channel => true,
            DailyLimit::FacebookReels => $post->content_type === ContentType::FacebookReel,
            DailyLimit::NetworkQuota => false,
        };
    }

    /**
     * One query per kind of counted row, so each reads its own index range
     * instead of every post the channel ever sent: MySQL does not merge
     * indexes across an OR.
     */
    private static function countedPosts(Post $post, DailyLimit $limit): int
    {
        $now = now();

        $rows = self::attemptedOnNetworkBetween(self::postsOnChannel($post, $limit), $now->subHours(self::WINDOW_HOURS), $now)
            ->unionAll(self::publishingSince(self::postsOnChannel($post, $limit), $now->subHours(self::IN_FLIGHT_HOURS)))
            ->unionAll(self::retryingAfterLimitCheck(self::postsOnChannel($post, $limit)))
            ->get();

        return $rows->sum(fn (Post $row): int => self::countOf($row));
    }

    /**
     * A failed row is only a candidate here: whether it reached the network is read from its context.
     *
     * @param  Builder<Post>  $posts
     * @return Builder<Post>
     */
    private static function attemptedOnNetworkBetween(Builder $posts, CarbonInterface $from, CarbonInterface $until): Builder
    {
        return $posts->publicationIn(PublishStatus::Published, PublishStatus::Deleted, PublishStatus::PendingReview, PublishStatus::Failed, PublishStatus::Rejected)
            ->whereRaw(self::ATTEMPTED_AT.' > ?', [$from])
            ->whereRaw(self::ATTEMPTED_AT.' <= ?', [$until]);
    }

    /**
     * @param  Builder<Post>  $posts
     * @return Builder<Post>
     */
    private static function publishingSince(Builder $posts, CarbonInterface $since): Builder
    {
        return $posts->publicationIn(PublishStatus::Publishing)
            ->where('posts.publication_updated_at', '>=', $since);
    }

    /**
     * @param  Builder<Post>  $posts
     * @return Builder<Post>
     */
    private static function retryingAfterLimitCheck(Builder $posts): Builder
    {
        return $posts->publicationIn(PublishStatus::Retrying)
            ->whereNotNull('posts.error_context->'.PublishCheckpoint::DAILY_LIMIT_CHECKED_AT);
    }

    /**
     * @return Builder<Post>
     */
    private static function postsOnChannel(Post $post, DailyLimit $limit): Builder
    {
        return Post::query()
            ->createdInTryPost()
            ->onChannels([$post->social_account_id])
            ->whereKeyNot($post->id)
            ->when($limit === DailyLimit::FacebookReels,
                fn (Builder $query): Builder => $query->where('posts.content_type', ContentType::FacebookReel))
            ->select(['posts.platform', 'posts.meta', 'posts.publish_status', 'posts.error_context']);
    }

    private static function countOf(Post $row): int
    {
        if ($row->publish_status !== PublishStatus::Failed) {
            return self::weight($row->platform, Arr::wrap($row->meta));
        }

        if (! PublishCheckpoint::mayHaveReachedNetwork($row->error_context)) {
            return 0;
        }

        if (! self::countsThreadSegments($row->platform)) {
            return 1;
        }

        return max(1, ThreadProgress::publishedCount($row->error_context));
    }

    private static function countsThreadSegments(Platform $platform): bool
    {
        return collect(self::THREAD_SEGMENT_PLATFORMS)->contains($platform);
    }
}
