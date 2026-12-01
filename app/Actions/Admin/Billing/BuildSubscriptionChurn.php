<?php

declare(strict_types=1);

namespace App\Actions\Admin\Billing;

use App\Dto\Analytics\DateRange;
use App\Enums\Admin\Billing\SubscriptionStatusFilter;
use App\Http\Resources\Admin\SubscriptionResource;
use App\Models\Subscription;
use App\Support\Admin\Billing\SubscriptionHistory;
use App\Support\Math;
use Illuminate\Support\Collection;

class BuildSubscriptionChurn
{
    private const int RECENT = 50;

    private const array LIFETIMES = [
        'Under 1 month' => [0, 30],
        '1 to 3 months' => [30, 90],
        '3 to 6 months' => [90, 180],
        '6 months or more' => [180, PHP_INT_MAX],
    ];

    /** @return array<string, mixed> */
    public static function execute(DateRange $range, SubscriptionHistory $history): array
    {
        $subscriptions = $history->subscriptions;
        $now = $history->now;
        $canceled = $history->canceledIn($range);

        $recent = $canceled
            ->sortByDesc('ends_at')
            ->take(self::RECENT)
            ->values()
            ->load(['owner.owner', 'owner.redeemedOffers']);

        return [
            'summary' => [
                'canceled' => $canceled->count(),
                'churn_rate' => $history->churnRate($range),
                'average_lifetime_days' => (int) round((float) $canceled->avg(fn (Subscription $subscription): int => self::lifetimeDays($subscription))),
                'cancelling' => $subscriptions->filter(fn (Subscription $subscription): bool => SubscriptionStatusFilter::forSubscription($subscription, $now) === SubscriptionStatusFilter::Cancelling)->count(),
            ],
            'days' => $range->calendarDays(),
            'canceled_by_day' => $history->canceledByDay($range),
            'churn_rate_by_day' => $history->churnRateByDay($range),
            'recent' => $recent->map(fn (Subscription $subscription): array => [
                ...SubscriptionResource::make($subscription)->resolve(),
                'lifetime_days' => self::lifetimeDays($subscription),
            ])->values()->all(),
            'lifetimes' => collect(self::LIFETIMES)
                ->map(fn (array $bounds, string $label): array => [
                    'label' => $label,
                    'count' => $history->ended->filter(fn (Subscription $subscription): bool => self::lastedWithin($subscription, $bounds))->count(),
                ])
                ->values()
                ->all(),
            'cohorts' => $subscriptions
                ->groupBy('account_id')
                ->map(fn (Collection $account): array => [
                    'month' => $account->min('created_at')->setTimezone($range->timezone)->format('Y-m'),
                    'stays' => $account->contains(fn (Subscription $subscription): bool => self::isRetained($subscription)),
                ])
                ->groupBy('month')
                ->sortKeys()
                ->map(fn (Collection $cohort, string $month): array => [
                    'month' => $month,
                    'started' => $cohort->count(),
                    'alive' => $cohort->where('stays', true)->count(),
                    'retention' => Math::percentage($cohort->where('stays', true)->count(), $cohort->count()),
                ])
                ->values()
                ->all(),
        ];
    }

    /** Still paying, and not cancelling at the end of the period it paid for. */
    private static function isRetained(Subscription $subscription): bool
    {
        if (filled($subscription->ends_at)) {
            return false;
        }

        return $subscription->isPaying();
    }

    /**
     * @param  array{0: int, 1: int}  $bounds
     */
    private static function lastedWithin(Subscription $subscription, array $bounds): bool
    {
        $days = self::lifetimeDays($subscription);

        return $days >= data_get($bounds, 0) && $days < data_get($bounds, 1);
    }

    private static function lifetimeDays(Subscription $subscription): int
    {
        return (int) $subscription->created_at->diffInDays($subscription->ends_at);
    }
}
