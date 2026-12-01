<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Admin\Post\BuildPublishingStats;
use App\Actions\Admin\SocialAccount\BuildNetworkHealth;
use App\Dto\Analytics\DateRange;
use App\Enums\Admin\QuotaSource;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\Status as PostStatus;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Admin\NetworkFilter;
use App\Support\Admin\Percent;
use App\Support\Admin\PublishingCounts;
use App\Support\Admin\Quota\QuotaSnapshots;
use Carbon\CarbonImmutable;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

class BuildDashboard
{
    public const int CHART_DAYS = 14;

    public const int ALARMING_FAILURES = 3;

    public const int STUCK_MINUTES = 30;

    public const int NEW_CHANNEL_DAYS = 7;

    public const float QUOTA_WARNING_PERCENT = 80.0;

    public const float X_LOW_BALANCE = 10.0;

    /** @return array<string, mixed> */
    public static function execute(string $timezone): array
    {
        $now = CarbonImmutable::now('UTC');
        $networks = collect(BuildNetworkHealth::execute());
        $published = $networks->sum('last_24h.published');
        $failed = $networks->sum('last_24h.failed');
        $stuck = Post::query()
            ->where('publish_status', PublishStatus::Publishing)
            ->where('publication_updated_at', '<', $now->subMinutes(self::STUCK_MINUTES))
            ->count();

        return [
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
                'scheduled' => Post::query()->where('status', PostStatus::Scheduled)->count(),
                'publishing' => Post::query()->where('publish_status', PublishStatus::Publishing)->count(),
                'retrying' => Post::query()->where('publish_status', PublishStatus::Retrying)->count(),
                'pending_review' => Post::query()->where('publish_status', PublishStatus::PendingReview)->count(),
            ],
            'publishing_days' => BuildPublishingStats::days(DateRange::fromDates(
                $now->setTimezone($timezone)->subDays(self::CHART_DAYS - 1)->toDateString(),
                $now->setTimezone($timezone)->toDateString(),
                $timezone,
            )),
            'channels' => [
                'total' => SocialAccount::query()->count(),
                'last_7_days' => SocialAccount::query()->where('created_at', '>=', $now->subDays(self::NEW_CHANNEL_DAYS))->count(),
                'connected' => SocialAccount::query()->where('status', Status::Connected)->count(),
                'to_reconnect' => SocialAccount::query()->whereIn('status', NetworkFilter::RECONNECT_STATUSES)->count(),
            ],
        ];
    }

    /** @param  array<string, mixed>  $network */
    private static function isAlarming(array $network): bool
    {
        if (data_get($network, 'last_24h.failure_rate') < PublishingCounts::ALARMING_FAILURE_RATE) {
            return false;
        }

        return data_get($network, 'last_24h.failed') >= self::ALARMING_FAILURES;
    }

    /** @return list<array{source: string, label: string, detail: string}> */
    private static function quotaAlerts(): array
    {
        $alerts = collect(data_get(QuotaSnapshots::latest(QuotaSource::YouTube), 'data.quotas', []))
            ->flatMap(fn (array $quota): array => collect(data_get($quota, 'limits', []))
                ->filter(fn (array $limit): bool => Str::contains((string) data_get($limit, 'name'), 'PerDay') && (int) data_get($limit, 'value') > 0)
                ->map(fn (array $limit): float => Percent::of((int) data_get($quota, 'usage'), (int) data_get($limit, 'value')))
                ->filter(fn (float $percent): bool => $percent >= self::QUOTA_WARNING_PERCENT)
                ->map(fn (float $percent): array => [
                    'source' => QuotaSource::YouTube->value,
                    'label' => Str::after((string) data_get($quota, 'metric'), '/'),
                    'detail' => "{$percent}% of today's quota used",
                ])
                ->all());

        $balance = data_get(QuotaSnapshots::latest(QuotaSource::X), 'data.credits.total_balance');

        if (is_numeric($balance) && (float) $balance < self::X_LOW_BALANCE) {
            $formattedBalance = Number::currency((float) $balance, 'USD', 'en');

            $alerts->push([
                'source' => QuotaSource::X->value,
                'label' => 'X credits',
                'detail' => "{$formattedBalance} left",
            ]);
        }

        return $alerts->values()->all();
    }
}
