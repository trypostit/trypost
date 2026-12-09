<?php

declare(strict_types=1);

namespace App\Actions\Admin\Quota;

use App\Dto\Analytics\DateRange;
use App\Enums\Admin\QuotaSource;
use App\Enums\Wallet\WalletOperation;
use App\Services\Admin\Quota\XQuotaReader;
use App\Services\Admin\Quota\YouTubeQuotaReader;
use App\Support\Admin\Quota\QuotaSnapshot;
use App\Support\Admin\Quota\YouTubeQuota;
use App\Support\Wallet\Micros;

class BuildQuotaUsage
{
    /**
     * @return array{
     *     youtube: array{configured: bool, taken_at: string|null, since: string|null, quotas: list<array{key: string, label: string, usage: int, daily_limit: ?int}>},
     *     x: array{
     *         configured: bool,
     *         taken_at: string|null,
     *         credits: array<string, mixed>|null,
     *         usage: array<string, mixed>|null,
     *         estimate: list<array<string, mixed>>,
     *         prices: array{read: float, plain: float, with_link: float}
     *     }
     * }
     */
    public static function execute(DateRange $range): array
    {
        $youtube = QuotaSnapshot::latest(QuotaSource::YouTube);
        $x = QuotaSnapshot::latest(QuotaSource::X);

        return [
            'youtube' => [
                'configured' => app(YouTubeQuotaReader::class)->isConfigured(),
                'taken_at' => data_get($youtube, 'taken_at'),
                'since' => data_get($youtube, 'data.since'),
                'quotas' => collect(data_get($youtube, 'data.quotas', []))->map(fn (array $quota): array => YouTubeQuota::present($quota))->all(),
            ],
            'x' => [
                'configured' => app(XQuotaReader::class)->isConfigured(),
                'taken_at' => data_get($x, 'taken_at'),
                'credits' => data_get($x, 'data.credits'),
                'usage' => self::xUsageBetween(data_get($x, 'data.usage'), $range),
                'estimate' => self::xEstimate(data_get($x, 'data.usage.daily_project_usage', []), $range),
                'prices' => [
                    'read' => WalletOperation::XPostRead->priceMicros() / Micros::PER_DOLLAR,
                    'plain' => WalletOperation::XPostCreate->priceMicros() / Micros::PER_DOLLAR,
                    'with_link' => WalletOperation::XPostCreateWithUrl->priceMicros() / Micros::PER_DOLLAR,
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $usage
     * @return array<string, mixed>|null
     */
    private static function xUsageBetween(?array $usage, DateRange $range): ?array
    {
        if (blank($usage)) {
            return null;
        }

        $rangeDays = collect($range->calendarDays());
        $within = fn (array $days): array => collect($days)
            ->filter(fn (array $day): bool => $rangeDays->contains(data_get($day, 'date')))
            ->values()
            ->all();

        data_set($usage, 'daily_project_usage', $within(data_get($usage, 'daily_project_usage', [])));

        if (filled(data_get($usage, 'daily_client_app_usage'))) {
            data_set($usage, 'daily_client_app_usage', collect(data_get($usage, 'daily_client_app_usage'))
                ->map(fn (array $app): array => [...$app, 'usage' => $within(data_get($app, 'usage', []))])
                ->all());
        }

        return $usage;
    }

    /**
     * @param  list<array{date: string, usage: int}>  $dailyUsage
     * @return list<array<string, mixed>>
     */
    private static function xEstimate(array $dailyUsage, DateRange $range): array
    {
        return BuildXCostEstimate::execute($range->calendarDays(), collect($dailyUsage)->pluck('usage', 'date')->all());
    }
}
