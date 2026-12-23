<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Admin\Post\BuildPublishingStats;
use App\Actions\Admin\SocialAccount\BuildNetworkHealth;
use App\Dto\Analytics\DateRange;
use App\Enums\Admin\QuotaSource;
use App\Enums\Post\PublishStatus;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Social\ErrorCategory;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Admin\PublishOutcomes;
use App\Support\Admin\Quota\QuotaSnapshot;
use App\Support\Admin\Quota\YouTubeQuota;
use App\Support\Math;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;

class BuildDashboard
{
    public const int CHART_DAYS = 14;

    public const int ALARMING_FAILED_POSTS = 3;

    public const int ALARMING_LOST_CHANNELS = 3;

    private const int STUCK_AFTER_MINUTES = 30;

    private const int OVERDUE_AFTER_MINUTES = 10;

    private const int RETRY_OVERDUE_AFTER_MINUTES = 15;

    private const float QUOTA_WARNING_PERCENT = 80.0;

    public const float X_LOW_BALANCE_USD = 10.0;

    /**
     * @return array{
     *     stuck_minutes: int,
     *     overdue_minutes: int,
     *     chart_days: int,
     *     horizon: array{dashboard: string, failed: string},
     *     attention: array{
     *         overdue_posts: int,
     *         stuck_posts: int,
     *         failed_jobs: int,
     *         networks: list<array{platform: string, label: string, network: string, failed: int, failure_rate: float}>,
     *         lost_channels: list<array{network: string, label: string, count: int}>,
     *         posts_on_lost_channels: array{posts: int, workspaces: int},
     *         quotas: list<array{source: string, label: string, detail: string}>
     *     },
     *     last_24h: array{published: int, failed: int, failure_rate: float},
     *     publishing_chart: array{resolution: 'daily'|'weekly'|'monthly', periods: list<array{start: string, end: string, published: int, failed: int}>}
     * }
     */
    public static function execute(string $timezone): array
    {
        $now = CarbonImmutable::now('UTC');
        $today = CarbonImmutable::parse(now($timezone)->toDateString(), 'UTC');
        $networks = collect(BuildNetworkHealth::execute());
        $published = $networks->sum('last_24h.published');
        $failed = $networks->sum('last_24h.failed');

        return [
            'stuck_minutes' => self::STUCK_AFTER_MINUTES,
            'overdue_minutes' => self::OVERDUE_AFTER_MINUTES,
            'chart_days' => self::CHART_DAYS,
            'horizon' => [
                'dashboard' => route('horizon.index'),
                'failed' => route('horizon.index', ['view' => 'failed']),
            ],
            'attention' => [
                'overdue_posts' => Post::query()
                    ->scheduled()
                    ->where('posts.scheduled_at', '<', $now->subMinutes(self::OVERDUE_AFTER_MINUTES))
                    ->notHeldByBlock()
                    ->count(),
                'stuck_posts' => Post::query()
                    ->where(fn (Builder $stuck): Builder => $stuck
                        ->where(fn (Builder $publishing): Builder => $publishing
                            ->publicationIn(PublishStatus::Publishing)
                            ->where('posts.publication_updated_at', '<', $now->subMinutes(self::STUCK_AFTER_MINUTES)))
                        ->orWhere(fn (Builder $retrying): Builder => $retrying
                            ->publicationIn(PublishStatus::Retrying)
                            ->where('posts.retry_at', '<', $now->subMinutes(self::RETRY_OVERDUE_AFTER_MINUTES))))
                    ->notHeldByBlock()
                    ->count(),
                'failed_jobs' => DB::table(config()->string('queue.failed.table'))
                    ->where('failed_at', '>=', $now->subDay())
                    ->count(),
                'networks' => self::failingNetworks($networks, $now),
                'lost_channels' => self::lostChannels($now),
                'posts_on_lost_channels' => self::postsOnLostChannels($now),
                'quotas' => self::quotaAlerts(),
            ],
            'last_24h' => [
                'published' => $published,
                'failed' => $failed,
                'failure_rate' => Math::percentage($failed, $published + $failed),
            ],
            'publishing_chart' => BuildPublishingStats::periodCounts(new DateRange($today->subDays(self::CHART_DAYS - 1), $today, timezone: $timezone)),
        ];
    }

    /**
     * A network alarms on the failures TryPost or the network caused, never on
     * the ones the user has to fix (media, content, permissions).
     *
     * @param  Collection<int, array<string, mixed>>  $networks
     * @return list<array{platform: string, label: string, network: string, failed: int, failure_rate: float}>
     */
    private static function failingNetworks(Collection $networks, CarbonImmutable $now): array
    {
        $failuresByPlatform = Post::query()
            ->createdInTryPost()
            ->publicationRefused()
            ->where('posts.publication_updated_at', '>=', $now->subDay())
            ->countPostsByErrorCategory('posts.platform')
            ->toBase()
            ->get()
            ->reject(fn (object $group): bool => ErrorCategory::fromValueOrUnknown($group->category)->needsUserAction())
            ->groupBy('platform')
            ->map(fn (Collection $groups): int => (int) $groups->sum('total'));

        return $networks
            ->map(function (array $network) use ($failuresByPlatform): array {
                $failed = (int) $failuresByPlatform->get(data_get($network, 'platform'), 0);
                $sent = data_get($network, 'last_24h.published') + data_get($network, 'last_24h.failed');

                return [
                    'platform' => data_get($network, 'platform'),
                    'label' => data_get($network, 'label'),
                    'network' => Platform::from(data_get($network, 'platform'))->network(),
                    'failed' => $failed,
                    'failure_rate' => Math::percentage($failed, $sent),
                ];
            })
            ->filter(fn (array $network): bool => self::isAlarming($network))
            ->values()
            ->all();
    }

    /** @param  array{failed: int, failure_rate: float}  $network */
    private static function isAlarming(array $network): bool
    {
        if (data_get($network, 'failure_rate') < PublishOutcomes::ALARMING_FAILURE_RATE) {
            return false;
        }

        return data_get($network, 'failed') >= self::ALARMING_FAILED_POSTS;
    }

    /** @return list<array{network: string, label: string, count: int}> */
    private static function lostChannels(CarbonImmutable $now): array
    {
        return SocialAccount::query()
            ->disconnected()
            ->where('disconnected_at', '>=', $now->subDay())
            ->countChannelsBy('platform')
            ->toBase()
            ->get()
            ->groupBy(fn (object $group): string => Platform::from($group->platform)->network())
            ->map(fn (Collection $groups, string $network): array => [
                'network' => $network,
                'label' => Platform::from($network)->label(),
                'count' => (int) $groups->sum('total'),
            ])
            ->filter(fn (array $network): bool => data_get($network, 'count') >= self::ALARMING_LOST_CHANNELS)
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /** @return array{posts: int, workspaces: int} */
    private static function postsOnLostChannels(CarbonImmutable $now): array
    {
        $posts = Post::query()
            ->scheduledBetween($now, $now->addDay())
            ->whereHas('socialAccount', fn (Builder $channel): Builder => $channel->disconnected());

        return [
            'posts' => (clone $posts)->count(),
            'workspaces' => $posts->distinct()->count('posts.workspace_id'),
        ];
    }

    /** @return list<array{source: string, label: string, detail: string}> */
    private static function quotaAlerts(): array
    {
        $alerts = collect(self::youtubeQuotasOfToday())
            ->map(fn (array $quota): array => YouTubeQuota::present($quota))
            ->filter(fn (array $quota): bool => data_get($quota, 'daily_limit') > 0)
            ->map(fn (array $quota): array => [...$quota, 'percent' => Math::percentage(data_get($quota, 'usage'), data_get($quota, 'daily_limit'))])
            ->filter(fn (array $quota): bool => data_get($quota, 'percent') >= self::QUOTA_WARNING_PERCENT)
            ->map(fn (array $quota): array => [
                'source' => QuotaSource::YouTube->value,
                'label' => data_get($quota, 'label'),
                'detail' => self::quotaDetail($quota),
            ])
            ->values();

        $balance = data_get(QuotaSnapshot::latest(QuotaSource::X), 'data.credits.total_balance');

        if (self::isLowBalance($balance)) {
            $formattedBalance = Number::currency($balance, 'USD', 'en');

            $alerts->push([
                'source' => QuotaSource::X->value,
                'label' => 'X credits',
                'detail' => "{$formattedBalance} left",
            ]);
        }

        return $alerts->values()->all();
    }

    /**
     * The snapshot is read every six hours, so after midnight Pacific it can
     * still hold yesterday's quota day: that one says nothing about today.
     *
     * @return list<array<string, mixed>>
     */
    private static function youtubeQuotasOfToday(): array
    {
        $snapshot = QuotaSnapshot::latest(QuotaSource::YouTube);
        $since = data_get($snapshot, 'data.since');

        if (blank($since)) {
            return [];
        }

        if (CarbonImmutable::parse($since)->lessThan(now(config()->string('admin.quotas.youtube.timezone'))->startOfDay())) {
            return [];
        }

        return data_get($snapshot, 'data.quotas', []);
    }

    /** @param  array<string, mixed>  $quota */
    private static function quotaDetail(array $quota): string
    {
        $percent = Number::percentage(data_get($quota, 'percent'), maxPrecision: 1, locale: 'en');

        return "{$percent} of today's quota used";
    }

    private static function isLowBalance(?float $balance): bool
    {
        if (blank($balance)) {
            return false;
        }

        return $balance < self::X_LOW_BALANCE_USD;
    }
}
