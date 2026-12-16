<?php

declare(strict_types=1);

namespace App\Actions\Admin\Billing;

use App\Dto\Analytics\DateRange;
use App\Enums\Admin\Billing\SubscriptionStatusFilter;
use App\Models\Offer;
use App\Models\Subscription;
use App\Support\Admin\Billing\StripePriceAmounts;
use App\Support\Admin\Billing\SubscriptionHistory;
use App\Support\Admin\Billing\SubscriptionPlans;
use App\Support\Analytics\MetricComparison;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Stripe\Subscription as StripeSubscription;

class BuildSubscriptionOverview
{
    /** @return array<string, mixed> */
    public static function execute(DateRange $range, SubscriptionHistory $history): array
    {
        $subscriptions = $history->subscriptions;
        $first = $range->startsAt();
        $previous = $range->previous();
        $alive = $history->aliveAt($history->now);
        $standing = self::standing($alive, $history->now);
        $newPerDay = $subscriptions->countBy(fn (Subscription $subscription): string => $range->localDate($subscription->created_at));
        $aliveByDay = $history->aliveByDay($range);
        $newByDay = $range->countsPerDay($newPerDay);
        $canceledByDay = $history->canceledByDay($range);
        $mrr = self::mrr($alive);
        $pastDue = $alive->where('stripe_status', StripeSubscription::STATUS_PAST_DUE)->whereNull('ends_at');
        $cancelling = $alive->whereNotNull('ends_at')->whereIn('stripe_status', Subscription::PAYING_STATUSES);
        $before = [
            'new' => self::startedIn($subscriptions, $previous)->count(),
            'canceled' => $history->canceledIn($previous)->count(),
            'churn_rate' => $history->churnRate($previous),
            'mrr_cents' => StripePriceAmounts::totalMonthlyCents($subscriptions->filter(fn (Subscription $subscription): bool => self::paidAt($subscription, $first))),
        ];
        $period = [
            'new' => self::startedIn($subscriptions, $range)->count(),
            'canceled' => $history->canceledIn($range)->count(),
            'alive_at_start' => $history->aliveAt($first)->count(),
            'alive_at_end' => collect($aliveByDay)->last(),
            'churn_rate' => $history->churnRate($range),
        ];

        return [
            'previous' => $before,
            'changes' => [
                'mrr' => MetricComparison::change(data_get($mrr, 'cents'), data_get($before, 'mrr_cents')),
                'alive' => MetricComparison::change(data_get($period, 'alive_at_end'), data_get($period, 'alive_at_start')),
                'new' => MetricComparison::change(data_get($period, 'new'), data_get($before, 'new')),
                'canceled' => MetricComparison::change(data_get($period, 'canceled'), data_get($before, 'canceled')),
                'churn_rate' => MetricComparison::change(data_get($period, 'churn_rate'), data_get($before, 'churn_rate')),
            ],
            'now' => [
                'alive' => data_get($standing, SubscriptionStatusFilter::All->value),
                'active' => data_get($standing, SubscriptionStatusFilter::Active->value),
                'past_due' => data_get($standing, SubscriptionStatusFilter::PastDue->value),
                'trialing' => data_get($standing, SubscriptionStatusFilter::Trialing->value),
                'cancelling' => data_get($standing, SubscriptionStatusFilter::Cancelling->value),
            ],
            'period' => $period,
            'days' => $range->calendarDays(),
            'alive_by_day' => $aliveByDay,
            'new_by_day' => $newByDay,
            'canceled_by_day' => $canceledByDay,
            'net_by_day' => self::runningNet($newByDay, $canceledByDay),
            'churn_rate_by_day' => $history->churnRateByDay($range),
            'plans' => $alive
                ->groupBy(fn (Subscription $subscription): string => self::planKey($subscription))
                ->map(fn (Collection $group): array => [
                    ...SubscriptionPlans::describe($group->first()->stripe_price),
                    'count' => $group->count(),
                ])
                ->sortByDesc('count')
                ->values()
                ->all(),
            'mrr' => $mrr,
            'at_risk' => [
                'past_due' => $pastDue->count(),
                'past_due_cents' => StripePriceAmounts::totalMonthlyCents($pastDue),
                'cancelling' => $cancelling->count(),
                'cancelling_cents' => StripePriceAmounts::totalMonthlyCents($cancelling),
            ],
            'offers' => self::offers(),
        ];
    }

    /**
     * @param  Collection<int, Subscription>  $subscriptions
     * @return array<string, int>
     */
    private static function standing(Collection $subscriptions, CarbonInterface $now): array
    {
        $grouped = $subscriptions->countBy(fn (Subscription $subscription): string => SubscriptionStatusFilter::forSubscription($subscription, $now)?->value ?? SubscriptionStatusFilter::All->value);

        return collect(SubscriptionStatusFilter::cases())
            ->mapWithKeys(fn (SubscriptionStatusFilter $status): array => [$status->value => (int) $grouped->get($status->value, 0)])
            ->put(SubscriptionStatusFilter::All->value, $subscriptions->count())
            ->all();
    }

    /**
     * New minus canceled, added up day by day since the period's first day.
     *
     * @param  list<int>  $newByDay
     * @param  list<int>  $canceledByDay
     * @return list<int>
     */
    private static function runningNet(array $newByDay, array $canceledByDay): array
    {
        $netByDay = collect($newByDay)->map(fn (int $new, int $day): int => $new - data_get($canceledByDay, $day, 0));

        return $netByDay->map(fn (int $net, int $day): int => $netByDay->take($day + 1)->sum())->all();
    }

    /**
     * @param  Collection<int, Subscription>  $subscriptions
     * @return Collection<int, Subscription>
     */
    private static function startedIn(Collection $subscriptions, DateRange $range): Collection
    {
        return $subscriptions->filter(fn (Subscription $subscription): bool => $subscription->created_at->between($range->startsAt(), $range->endsAt()));
    }

    /**
     * The status a subscription had then is not stored: one still alive counts
     * only in a paying status, as the MRR of now does, and one trialing at that
     * moment is left out.
     */
    private static function paidAt(Subscription $subscription, CarbonImmutable $moment): bool
    {
        if (! $subscription->isAliveAt($moment)) {
            return false;
        }

        if (blank($subscription->ends_at) && ! collect(Subscription::PAYING_STATUSES)->contains($subscription->stripe_status)) {
            return false;
        }

        if (blank($subscription->trial_ends_at)) {
            return true;
        }

        return $subscription->trial_ends_at->lte($moment);
    }

    private static function planKey(Subscription $subscription): string
    {
        $plan = SubscriptionPlans::describe($subscription->stripe_price);

        return collect([data_get($plan, 'plan'), data_get($plan, 'interval')])->implode('|');
    }

    /**
     * At each price's list amount: coupons are not taken off.
     *
     * @param  Collection<int, Subscription>  $alive
     * @return array{cents: int, unpriced: int}
     */
    private static function mrr(Collection $alive): array
    {
        $paying = $alive->whereIn('stripe_status', Subscription::PAYING_STATUSES)->whereNotNull('stripe_price');
        $amounts = $paying->map(fn (Subscription $subscription): ?float => StripePriceAmounts::forSubscription($subscription));
        $priced = $amounts->reject(fn (?float $amount): bool => blank($amount));

        return [
            'cents' => (int) round($priced->sum()),
            'unpriced' => $paying->count() - $priced->count(),
        ];
    }

    /** @return list<array{slug: string, redeemed: int, still_subscribed: int}> */
    private static function offers(): array
    {
        return Offer::query()
            ->whereHas('redemptions')
            ->withCount([
                'redemptions',
                'redemptions as still_subscribed_count' => fn (Builder $redemptions): Builder => $redemptions->whereIn('accounts.id', Subscription::query()->billed()->live()->select('account_id')),
            ])
            ->get()
            ->map(fn (Offer $offer): array => [
                'slug' => $offer->slug,
                'redeemed' => (int) $offer->redemptions_count,
                'still_subscribed' => (int) $offer->still_subscribed_count,
            ])
            ->sortByDesc('redeemed')
            ->values()
            ->all();
    }
}
