<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Admin\Post\BuildPublishingStats;
use App\Actions\Admin\SocialAccount\BuildNetworkHealth;
use App\Dto\Analytics\DateRange;
use App\Enums\Admin\QuotaSource;
use App\Enums\Post\PublishStatus;
use App\Enums\SocialAccount\Platform;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Admin\Percent;
use App\Support\Admin\PublishOutcomes;
use App\Support\Admin\Quota\QuotaSnapshot;
use App\Support\Admin\Quota\YouTubeQuota;
use Carbon\CarbonImmutable;
use Illuminate\Support\Number;

class BuildDashboard
{
    public const int CHART_DAYS = 14;

    public const int ALARMING_FAILED_POSTS = 3;

    private const int STUCK_AFTER_MINUTES = 30;

    private const int NEW_CHANNEL_DAYS = 7;

    private const float QUOTA_WARNING_PERCENT = 80.0;

    public const float X_LOW_BALANCE_USD = 10.0;

    /**
     * @return array{
     *     stuck_minutes: int,
     *     chart_days: int,
     *     attention: array{
     *         networks: list<array{platform: string, label: string, network: string, failed: int, failure_rate: float}>,
     *         stuck_publishing: int,
     *         quotas: list<array{source: string, label: string, detail: string}>
     *     },
     *     last_24h: array{published: int, failed: int, failure_rate: float},
     *     queue: array{scheduled: int, publishing: int, retrying: int, pending_review: int},
     *     publishing_days: list<array{date: string, published: int, failed: int}>,
     *     channels: array{total: int, new_last_7d: int, connected: int, to_reconnect: int}
     * }
     */
    public static function execute(string $timezone): array
    {
        $now = CarbonImmutable::now('UTC');
        $networks = collect(BuildNetworkHealth::execute());
        $published = $networks->sum('last_24h.published');
        $failed = $networks->sum('last_24h.failed');
        $stuck = Post::query()
            ->publicationIn(PublishStatus::Publishing)
            ->where('posts.publication_updated_at', '<', $now->subMinutes(self::STUCK_AFTER_MINUTES))
            ->count();

        return [
            'stuck_minutes' => self::STUCK_AFTER_MINUTES,
            'chart_days' => self::CHART_DAYS,
            'attention' => [
                'networks' => $networks
                    ->filter(fn (array $network): bool => self::isAlarming($network))
                    ->map(fn (array $network): array => [
                        'platform' => data_get($network, 'platform'),
                        'label' => data_get($network, 'label'),
                        'network' => Platform::from(data_get($network, 'platform'))->network(),
                        'failed' => data_get($network, 'last_24h.failed'),
                        'failure_rate' => data_get($network, 'last_24h.failure_rate'),
                    ])
                    ->values()
                    ->all(),
                'stuck_publishing' => $stuck,
                'quotas' => self::quotaAlerts(),
            ],
            'last_24h' => [
                'published' => $published,
                'failed' => $failed,
                'failure_rate' => Percent::of($failed, $published + $failed),
            ],
            'queue' => [
                'scheduled' => Post::query()->scheduled()->count(),
                'publishing' => Post::query()->publicationIn(PublishStatus::Publishing)->count(),
                'retrying' => Post::query()->publicationIn(PublishStatus::Retrying)->count(),
                'pending_review' => Post::query()->publicationIn(PublishStatus::PendingReview)->count(),
            ],
            'publishing_days' => BuildPublishingStats::dailyCounts(DateRange::fromDates(
                $now->setTimezone($timezone)->subDays(self::CHART_DAYS - 1)->toDateString(),
                $now->setTimezone($timezone)->toDateString(),
                $timezone,
            )),
            'channels' => [
                'total' => SocialAccount::query()->count(),
                'new_last_7d' => SocialAccount::query()->where('created_at', '>=', $now->subDays(self::NEW_CHANNEL_DAYS))->count(),
                'connected' => SocialAccount::query()->connected()->count(),
                'to_reconnect' => SocialAccount::query()->disconnected()->count(),
            ],
        ];
    }

    /** @param  array<string, mixed>  $network */
    private static function isAlarming(array $network): bool
    {
        if (data_get($network, 'last_24h.failure_rate') < PublishOutcomes::ALARMING_FAILURE_RATE) {
            return false;
        }

        return data_get($network, 'last_24h.failed') >= self::ALARMING_FAILED_POSTS;
    }

    /** @return list<array{source: string, label: string, detail: string}> */
    private static function quotaAlerts(): array
    {
        $alerts = collect(data_get(QuotaSnapshot::latest(QuotaSource::YouTube), 'data.quotas', []))
            ->map(fn (array $quota): array => YouTubeQuota::present($quota))
            ->filter(fn (array $quota): bool => data_get($quota, 'daily_limit') > 0)
            ->map(fn (array $quota): array => [...$quota, 'percent' => Percent::of(data_get($quota, 'usage'), data_get($quota, 'daily_limit'))])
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

    /** @param  array<string, mixed>  $quota */
    private static function quotaDetail(array $quota): string
    {
        $percent = data_get($quota, 'percent');

        return "{$percent}% of today's quota used";
    }

    private static function isLowBalance(?float $balance): bool
    {
        if (blank($balance)) {
            return false;
        }

        return $balance < self::X_LOW_BALANCE_USD;
    }
}
