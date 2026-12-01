<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Laravel\Cashier\Subscription as CashierSubscription;
use Stripe\Subscription as StripeSubscription;

class Subscription extends CashierSubscription
{
    use HasUuids;

    public const array PAYING_STATUSES = [StripeSubscription::STATUS_ACTIVE, StripeSubscription::STATUS_PAST_DUE];

    public const array NEVER_BILLED_STATUSES = [StripeSubscription::STATUS_INCOMPLETE, StripeSubscription::STATUS_INCOMPLETE_EXPIRED];

    /** Incomplete / incomplete_expired never became billable. */
    public function becameBillable(): bool
    {
        return ! $this->incomplete() && $this->stripe_status !== StripeSubscription::STATUS_INCOMPLETE_EXPIRED;
    }

    /**
     * @param  Builder<Subscription>  $query
     * @return Builder<Subscription>
     */
    public function scopeBilled(Builder $query): Builder
    {
        return $query
            ->where('subscriptions.type', Account::SUBSCRIPTION_NAME)
            ->whereNotIn('subscriptions.stripe_status', self::NEVER_BILLED_STATUSES);
    }

    /**
     * @param  Builder<Subscription>  $query
     * @return Builder<Subscription>
     */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where(fn (Builder $live): Builder => $live
            ->whereNull('subscriptions.ends_at')
            ->orWhere('subscriptions.ends_at', '>', now()));
    }

    /**
     * A trial abandoned before its first charge: it never paid, so it is not churn.
     *
     * @param  Builder<Subscription>  $query
     * @return Builder<Subscription>
     */
    public function scopeEndedInTrial(Builder $query): Builder
    {
        return $query
            ->whereNotNull('subscriptions.trial_ends_at')
            ->whereColumn('subscriptions.ends_at', '<=', 'subscriptions.trial_ends_at');
    }

    /**
     * @param  Builder<Subscription>  $query
     * @return Builder<Subscription>
     */
    public function scopeStandingIn(Builder $query, string $stripeStatus): Builder
    {
        return $query->where('subscriptions.stripe_status', $stripeStatus)->whereNull('subscriptions.ends_at');
    }

    /**
     * @param  Builder<Subscription>  $query
     * @return Builder<Subscription>
     */
    public function scopeCancellingAfter(Builder $query, CarbonInterface $now): Builder
    {
        return $query->where('subscriptions.ends_at', '>', $now);
    }

    /**
     * @param  Builder<Subscription>  $query
     * @return Builder<Subscription>
     */
    public function scopeCanceledBy(Builder $query, CarbonInterface $now): Builder
    {
        return $query->where('subscriptions.ends_at', '<=', $now);
    }

    public function isPaying(): bool
    {
        if ($this->type !== Account::SUBSCRIPTION_NAME) {
            return false;
        }

        if (! collect(self::PAYING_STATUSES)->contains($this->stripe_status)) {
            return false;
        }

        return ! $this->endedBy(now());
    }

    public function isAliveAt(CarbonInterface $moment): bool
    {
        if ($this->created_at->gt($moment)) {
            return false;
        }

        return ! $this->endedBy($moment);
    }

    public function endedBy(CarbonInterface $moment): bool
    {
        if (blank($this->ends_at)) {
            return false;
        }

        return $this->ends_at->lte($moment);
    }
}
