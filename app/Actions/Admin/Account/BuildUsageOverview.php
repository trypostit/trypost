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
use Illuminate\Support\Str;

class BuildUsageOverview
{
    public const array CUSTOMER_STAGES = [
        LifecycleStage::Onboarding,
        LifecycleStage::Connected,
        LifecycleStage::Active,
        LifecycleStage::AtRisk,
        LifecycleStage::Dormant,
    ];

    private const array CHANNEL_BUCKETS = ['1' => [1, 1], '2 to 3' => [2, 3], '4 to 10' => [4, 10], '11 or more' => [11, PHP_INT_MAX]];

    private const array POST_BUCKETS = ['1 to 5' => [1, 5], '6 to 20' => [6, 20], '21 to 100' => [21, 100], '101 or more' => [101, PHP_INT_MAX]];

    /** @return array<string, mixed> */
    public static function execute(AccountActivity $activity): array
    {
        $channels = $activity->channels->map(fn (array $health): int => data_get($health, 'total'));
        $totals = [...self::sending($activity->sent), 'channels_per_account' => (float) $channels->avg()];
        $previous = self::sending($activity->previousSent);

        return [
            'totals' => $totals,
            'changes' => collect(['active_accounts', 'posts', 'posts_per_active'])
                ->mapWithKeys(fn (string $metric): array => [$metric => MetricComparison::change(data_get($totals, $metric), data_get($previous, $metric))])
                ->all(),
            'lifecycle' => self::lifecycle(),
            'channel_buckets' => self::buckets($channels, self::CHANNEL_BUCKETS),
            'post_buckets' => self::buckets($activity->sent, self::POST_BUCKETS),
        ];
    }

    /**
     * @param  Collection<string, int>  $sent
     * @return array{active_accounts: int, posts: int, posts_per_active: float}
     */
    private static function sending(Collection $sent): array
    {
        return [
            'active_accounts' => $sent->count(),
            'posts' => (int) $sent->sum(),
            'posts_per_active' => (float) $sent->avg(),
        ];
    }

    /**
     * The stage stored on the account is refreshed only by the PostHog sync,
     * which self-hosted never runs, so it is worked out here.
     *
     * @return array{customers: int, stages: list<array{key: string, label: string, count: int, share: float}>}
     */
    private static function lifecycle(): array
    {
        $counts = Account::query()
            ->where(fn (Builder $access): Builder => $access
                ->whereHas('subscriptions', fn (Builder $subscriptions): Builder => $subscriptions->live())
                ->orWhere('trial_ends_at', '>', now()))
            ->with('subscriptions')
            ->withLifecycleActivity()
            ->get()
            ->countBy(fn (Account $account): string => ResolveLifecycleStage::execute($account, $account->last_published_at, (bool) $account->has_social_account)->value);
        $customers = collect(self::CUSTOMER_STAGES)->sum(fn (LifecycleStage $stage): int => (int) $counts->get($stage->value, 0));

        return [
            'customers' => $customers,
            'stages' => collect(self::CUSTOMER_STAGES)
                ->map(fn (LifecycleStage $stage): array => [
                    'key' => $stage->value,
                    'label' => Str::ucfirst(Str::replace('_', ' ', $stage->value)),
                    'count' => (int) $counts->get($stage->value, 0),
                    'share' => Math::percentage((int) $counts->get($stage->value, 0), $customers),
                ])
                ->all(),
        ];
    }

    /**
     * @param  Collection<string, int>  $counts
     * @param  array<string, array{0: int, 1: int}>  $ranges
     * @return list<array{key: string, label: string, count: int, share: float}>
     */
    private static function buckets(Collection $counts, array $ranges): array
    {
        return collect($ranges)
            ->map(function (array $range, string $label) use ($counts): array {
                $inRange = $counts->filter(fn (int $count): bool => $count >= data_get($range, 0) && $count <= data_get($range, 1))->count();

                return [
                    'key' => $label,
                    'label' => $label,
                    'count' => $inRange,
                    'share' => Math::percentage($inRange, $counts->count()),
                ];
            })
            ->values()
            ->all();
    }
}
