<?php

declare(strict_types=1);

namespace App\Actions\Admin\Billing;

use App\Enums\Admin\Billing\SubscriptionStatusFilter;
use App\Models\Subscription;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Stripe\Subscription as StripeSubscription;

class ListSubscriptions
{
    /** @return Builder<Subscription> */
    public static function execute(SubscriptionStatusFilter $status, ?string $search = null): Builder
    {
        return self::withStatus(self::billed($search), $status, now('UTC'))
            ->with(['owner.owner', 'owner.redeemedOffers'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /** @return array<string, int> */
    public static function statusCounts(?string $search = null): array
    {
        $now = now('UTC');

        return collect(SubscriptionStatusFilter::cases())
            ->mapWithKeys(fn (SubscriptionStatusFilter $status): array => [
                $status->value => self::withStatus(self::billed($search), $status, $now)->count(),
            ])
            ->all();
    }

    /** @return Builder<Subscription> */
    private static function billed(?string $search): Builder
    {
        return Subscription::query()
            ->billed()
            ->when(filled($search), fn (Builder $query): Builder => $query->whereHas('owner.owner', fn (Builder $owner): Builder => $owner->search($search)));
    }

    /**
     * @param  Builder<Subscription>  $subscriptions
     * @return Builder<Subscription>
     */
    private static function withStatus(Builder $subscriptions, SubscriptionStatusFilter $status, CarbonInterface $now): Builder
    {
        return match ($status) {
            SubscriptionStatusFilter::All => $subscriptions,
            SubscriptionStatusFilter::Active => $subscriptions->standingIn(StripeSubscription::STATUS_ACTIVE),
            SubscriptionStatusFilter::Cancelling => $subscriptions->endingAfter($now),
            SubscriptionStatusFilter::PastDue => $subscriptions->standingIn(StripeSubscription::STATUS_PAST_DUE),
            SubscriptionStatusFilter::Trialing => $subscriptions->standingIn(StripeSubscription::STATUS_TRIALING),
            SubscriptionStatusFilter::Canceled => $subscriptions->endedAsOf($now),
        };
    }
}
