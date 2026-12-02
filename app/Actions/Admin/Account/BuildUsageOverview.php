<?php

declare(strict_types=1);

namespace App\Actions\Admin\Account;

use App\Actions\Account\ResolveLifecycleStage;
use App\Dto\Admin\Account\AccountActivity;
use App\Enums\Account\LifecycleStage;
use App\Models\Account;
use App\Support\Analytics\MetricComparison;
use App\Support\Math;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class BuildUsageOverview
{
    /** Each bucket: its label, then the smallest and largest count it holds. */
    private const array CHANNEL_BUCKETS = ['1' => ['1', 1, 1], '2-3' => ['2 to 3', 2, 3], '4-10' => ['4 to 10', 4, 10], '11+' => ['11 or more', 11, PHP_INT_MAX]];

    private const array POST_BUCKETS = ['1-5' => ['1 to 5', 1, 5], '6-20' => ['6 to 20', 6, 20], '21-100' => ['21 to 100', 21, 100], '101+' => ['101 or more', 101, PHP_INT_MAX]];

    /**
     * @return array{totals: array{active_accounts: int, posts: int, posts_per_active: float, channels_per_account: float}, changes: array<string, ?float>, lifecycle: array{customers: int, stages: list<array{key: string, count: int, share: float}>}, channel_buckets: list<array{key: string, label: string, count: int, share: float}>, post_buckets: list<array{key: string, label: string, count: int, share: float}>}
     */
    public static function execute(AccountActivity $activity): array
    {
        $stages = Account::query()
            ->subscribedOrOnTrial()
            ->with('subscriptions')
            ->withLifecycleActivity()
            ->get()
            ->mapWithKeys(fn (Account $account): array => [$account->id => ResolveLifecycleStage::forAccount($account)])
            ->filter(fn (LifecycleStage $stage): bool => collect(LifecycleStage::appAccessStages())->contains($stage));
        $paying = Account::query()->whereHas('subscriptions', fn (Builder $subscriptions): Builder => $subscriptions->paying())->pluck('id');
        $channels = $activity->channels->only($paying)->map(fn (array $customer): int => data_get($customer, 'total'));
        $totals = [...self::sendingTotals($activity->sent), 'channels_per_account' => round((float) $channels->avg(), 1)];
        $previous = self::sendingTotals($activity->previousSent);

        return [
            'totals' => $totals,
            'changes' => collect(['active_accounts', 'posts', 'posts_per_active'])
                ->mapWithKeys(fn (string $metric): array => [$metric => MetricComparison::change(data_get($totals, $metric), data_get($previous, $metric))])
                ->all(),
            'lifecycle' => self::lifecycle($stages),
            'channel_buckets' => self::buckets($channels, self::CHANNEL_BUCKETS),
            'post_buckets' => self::buckets($activity->sent, self::POST_BUCKETS),
        ];
    }

    /**
     * @param  Collection<string, int>  $sent
     * @return array{active_accounts: int, posts: int, posts_per_active: float}
     */
    private static function sendingTotals(Collection $sent): array
    {
        return [
            'active_accounts' => $sent->count(),
            'posts' => (int) $sent->sum(),
            'posts_per_active' => round((float) $sent->avg(), 1),
        ];
    }

    /**
     * The stage stored on the account is refreshed only by the PostHog sync,
     * which self-hosted never runs, so it is worked out here.
     *
     * @param  Collection<string, LifecycleStage>  $stages
     * @return array{customers: int, stages: list<array{key: string, count: int, share: float}>}
     */
    private static function lifecycle(Collection $stages): array
    {
        $counts = $stages->countBy(fn (LifecycleStage $stage): string => $stage->value);

        return [
            'customers' => $stages->count(),
            'stages' => collect(LifecycleStage::appAccessStages())
                ->map(function (LifecycleStage $stage) use ($counts, $stages): array {
                    $count = (int) $counts->get($stage->value, 0);

                    return ['key' => $stage->value, 'count' => $count, 'share' => Math::percentage($count, $stages->count())];
                })
                ->all(),
        ];
    }

    /**
     * @param  Collection<string, int>  $counts
     * @param  array<string, array{0: string, 1: int, 2: int}>  $buckets
     * @return list<array{key: string, label: string, count: int, share: float}>
     */
    private static function buckets(Collection $counts, array $buckets): array
    {
        return collect($buckets)
            ->map(function (array $bucket, string $key) use ($counts): array {
                $inBucket = $counts->filter(fn (int $count): bool => $count >= data_get($bucket, 1) && $count <= data_get($bucket, 2))->count();

                return ['key' => $key, 'label' => data_get($bucket, 0), 'count' => $inBucket, 'share' => Math::percentage($inBucket, $counts->count())];
            })
            ->values()
            ->all();
    }
}
