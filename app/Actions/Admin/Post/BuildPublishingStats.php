<?php

declare(strict_types=1);

namespace App\Actions\Admin\Post;

use App\Dto\Analytics\DateRange;
use App\Enums\Post\CreatedVia;
use App\Enums\Post\PublishStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Enums\User\WeekStart;
use App\Exceptions\Social\ErrorCategory;
use App\Models\Post;
use App\Support\Admin\PublishOutcomes;
use App\Support\Analytics\PeriodBuckets;
use Illuminate\Support\Collection;

class BuildPublishingStats
{
    private const int TOP_ERRORS = 10;

    private const int TOP_CONTENT_TYPES = 12;

    private const int MAX_DAILY_DAYS = 92;

    private const int MAX_WEEKLY_DAYS = 184;

    /**
     * @param  list<Platform>  $platforms
     * @return array{
     *     chart: array{resolution: 'daily'|'weekly'|'monthly', periods: list<array{start: string, end: string, published: int, failed: int}>},
     *     totals: array{published: int, failed: int, failure_rate: float},
     *     networks: list<array{network: string, published: int, failed: int, failure_rate: float}>,
     *     top_errors: list<array{platform: string, network: string, category: string, message: string, count: int}>,
     *     categories: list<array{category: string, count: int}>,
     *     created_via: list<array{created_via: string, published: int, failed: int, failure_rate: float}>,
     *     content_types: list<array{platform: string, platform_label: string, content_type: string, label: string, published: int, failed: int, failure_rate: float}>
     * }
     */
    public static function execute(DateRange $range, array $platforms = [], WeekStart $weekStart = WeekStart::DEFAULT): array
    {
        $groups = Post::query()
            ->createdInTryPost()
            ->settledBetween($range->startsAt(), $range->endsAt())
            ->onPlatforms($platforms)
            ->countPostsBy('posts.platform', 'posts.publish_status', 'posts.created_via', 'posts.content_type')
            ->toBase()
            ->get()
            ->map(fn (object $group): array => [
                'platform' => (string) $group->platform,
                'publish_status' => (string) $group->publish_status,
                'created_via' => (string) data_get($group, 'created_via', CreatedVia::Web->value),
                'content_type' => (string) $group->content_type,
                'total' => (int) $group->total,
            ]);

        $failures = self::failures($range, $platforms);

        return [
            'chart' => self::periodCounts($range, $platforms, $weekStart),
            'totals' => PublishOutcomes::tally($groups),
            'networks' => self::groupedByTotal($groups, fn (array $group): string => Platform::from(data_get($group, 'platform'))->network())
                ->map(fn (Collection $networkGroups, string $network): array => ['network' => $network, ...PublishOutcomes::tally($networkGroups)])
                ->values()
                ->all(),
            'top_errors' => $failures
                ->groupBy(fn (array $failure): string => collect([data_get($failure, 'platform'), data_get($failure, 'message')])->implode('|'))
                ->map(fn (Collection $group): array => [
                    'platform' => data_get($group->first(), 'platform'),
                    'network' => Platform::from(data_get($group->first(), 'platform'))->network(),
                    'category' => (string) $group->groupBy('category')->map->sum('total')->sortDesc()->keys()->first(),
                    'message' => data_get($group->first(), 'message'),
                    'count' => (int) $group->sum('total'),
                ])
                ->sortByDesc('count')
                ->take(self::TOP_ERRORS)
                ->values()
                ->all(),
            'categories' => $failures
                ->groupBy('category')
                ->map(fn (Collection $group): int => (int) $group->sum('total'))
                ->sortDesc()
                ->map(fn (int $count, string $category): array => ['category' => $category, 'count' => $count])
                ->values()
                ->all(),
            'created_via' => self::groupedByTotal($groups, fn (array $group): string => data_get($group, 'created_via'))
                ->map(fn (Collection $createdViaGroups, string $createdVia): array => ['created_via' => $createdVia, ...PublishOutcomes::tally($createdViaGroups)])
                ->values()
                ->all(),
            'content_types' => self::groupedByTotal(
                $groups->filter(fn (array $group): bool => filled(data_get($group, 'content_type'))),
                fn (array $group): string => collect([data_get($group, 'platform'), data_get($group, 'content_type')])->implode('|'),
            )
                ->map(fn (Collection $typeGroups): array => [
                    'platform' => data_get($typeGroups->first(), 'platform'),
                    'platform_label' => Platform::from(data_get($typeGroups->first(), 'platform'))->label(),
                    'content_type' => data_get($typeGroups->first(), 'content_type'),
                    'label' => self::contentTypeLabel(data_get($typeGroups->first(), 'content_type')),
                    ...PublishOutcomes::tally($typeGroups),
                ])
                ->take(self::TOP_CONTENT_TYPES)
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  list<Platform>  $platforms
     * @return array{resolution: 'daily'|'weekly'|'monthly', periods: list<array{start: string, end: string, published: int, failed: int}>}
     */
    public static function periodCounts(DateRange $range, array $platforms = [], WeekStart $weekStart = WeekStart::DEFAULT): array
    {
        $days = collect(self::dailyCounts($range, $platforms));
        $resolution = self::resolution($range);

        return [
            'resolution' => $resolution,
            'periods' => collect(app(PeriodBuckets::class)->for($range, $weekStart, $resolution))
                ->map(function (array $period) use ($days): array {
                    $periodDays = $days->whereBetween('date', [data_get($period, 'start'), data_get($period, 'end')]);

                    return [...$period, 'published' => (int) $periodDays->sum('published'), 'failed' => (int) $periodDays->sum('failed')];
                })
                ->all(),
        ];
    }

    /**
     * @return 'daily'|'weekly'|'monthly'
     */
    private static function resolution(DateRange $range): string
    {
        if ($range->days() <= self::MAX_DAILY_DAYS) {
            return 'daily';
        }

        if ($range->days() <= self::MAX_WEEKLY_DAYS) {
            return 'weekly';
        }

        return 'monthly';
    }

    /**
     * Bucketed in PHP, not SQL, so PostgreSQL and MySQL agree.
     *
     * @param  list<Platform>  $platforms
     * @return list<array{date: string, published: int, failed: int}>
     */
    private static function dailyCounts(DateRange $range, array $platforms = []): array
    {
        $counts = Post::query()
            ->createdInTryPost()
            ->settledBetween($range->startsAt(), $range->endsAt())
            ->onPlatforms($platforms)
            ->toBase()
            ->select(['posts.publish_status', 'posts.published_at', 'posts.publication_updated_at'])
            ->cursor()
            ->countBy(fn (object $post): string => "{$range->localDate(PublishOutcomes::countingTimestamp($post))}|{$post->publish_status}")
            ->collect();

        return collect($range->calendarDays())
            ->map(function (string $date) use ($counts): array {
                $dayCounts = PublishOutcomes::tally(collect(PublishOutcomes::settledStatuses())->map(fn (PublishStatus $status): array => [
                    'publish_status' => $status->value,
                    'total' => (int) $counts->get("{$date}|{$status->value}", 0),
                ]));

                return ['date' => $date, 'published' => data_get($dayCounts, 'published'), 'failed' => data_get($dayCounts, 'failed')];
            })
            ->all();
    }

    /**
     * @param  list<Platform>  $platforms
     * @return Collection<int, array{platform: string, message: string, category: string, total: int}>
     */
    private static function failures(DateRange $range, array $platforms): Collection
    {
        return Post::query()
            ->createdInTryPost()
            ->settledBetween($range->startsAt(), $range->endsAt())
            ->onPlatforms($platforms)
            ->publicationRefused()
            ->countPostsByErrorCategory('posts.platform', 'posts.error_message')
            ->toBase()
            ->get()
            ->map(fn (object $failure): array => [
                'platform' => (string) $failure->platform,
                'message' => (string) $failure->error_message,
                'category' => ErrorCategory::fromValueOrUnknown($failure->category)->value,
                'total' => (int) $failure->total,
            ]);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $groups
     * @param  callable(array<string, mixed>): string  $key
     * @return Collection<string, Collection<int, array<string, mixed>>>
     */
    private static function groupedByTotal(Collection $groups, callable $key): Collection
    {
        return $groups
            ->groupBy($key)
            ->sortByDesc(fn (Collection $group): int => (int) $group->sum('total'));
    }

    private static function contentTypeLabel(string $contentType): string
    {
        return ContentType::tryFrom($contentType)?->label() ?? $contentType;
    }
}
