<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\PostHog\ChannelBillingEvent;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Models\Account;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\Billing\SubscriptionPlanSync;
use App\Support\Billing\TrackChannelBilling;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Exceptions\IncompletePayment;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\CardException;

class ApplyChannelCount
{
    private const int LOCK_SECONDS = 30;

    private const int WAIT_SECONDS = 15;

    /**
     * Growth is invoiced at once and left pending when the card fails, so a
     * refused charge changes nothing; a shrink is credited on the next invoice.
     */
    public function execute(Account $account, int $channels): void
    {
        $this->locked($account, fn () => $this->apply($account->fresh(), max(1, $channels)));
    }

    /**
     * @throws ChannelChargeRefused
     */
    public function movePlan(Account $account): void
    {
        $this->locked($account, function () use ($account): void {
            $account = $account->fresh();
            $subscription = $account->subscription(Account::SUBSCRIPTION_NAME);

            if (blank($subscription) || $account->plan?->bills_extra_channels) {
                return;
            }

            $this->moveToPerChannelPlan($account, $subscription, $account->billedChannelQuantity());
        });
    }

    private function cancelledUntil(Subscription $subscription): ?CarbonInterface
    {
        if (! $subscription->onGracePeriod()) {
            return null;
        }

        return $subscription->ends_at;
    }

    /**
     * A swap always turns a scheduled cancellation off and restarts the period,
     * and Stripe refuses cancel_at next to the cancel_at_period_end Cashier
     * sends, so the cancellation is put back on its old day once moved.
     */
    private function keepCancellation(Subscription $subscription, CarbonInterface $cancelledUntil): void
    {
        try {
            $subscription->updateStripeSubscription(['cancel_at' => $cancelledUntil->getTimestamp()]);
        } catch (ApiErrorException $exception) {
            Log::error('A moved subscription lost the cancellation its owner scheduled.', [
                'subscription' => $subscription->stripe_id,
                'cancel_at' => $cancelledUntil->toIso8601String(),
                'error' => $exception->getMessage(),
            ]);

            return;
        }

        $subscription->forceFill(['ends_at' => $cancelledUntil])->save();
    }

    private function locked(Account $account, Closure $work): void
    {
        if (config('trypost.self_hosted')) {
            return;
        }

        Cache::lock("channel_billing:{$account->id}", self::LOCK_SECONDS)->block(self::WAIT_SECONDS, $work);
    }

    private function apply(Account $account, int $quantity): void
    {
        $subscription = $account->subscription(Account::SUBSCRIPTION_NAME);

        if (blank($subscription)) {
            return;
        }

        try {
            if ($account->plan?->bills_extra_channels) {
                $this->updateQuantity($account, $subscription, $quantity);

                return;
            }

            if ($quantity > $account->includedChannels()) {
                $this->moveToPerChannelPlan($account, $subscription, $quantity);
            }
        } catch (IncompletePayment $exception) {
            throw ChannelChargeRefused::chargeRefused($exception);
        }
    }

    private function updateQuantity(Account $account, Subscription $subscription, int $quantity): void
    {
        $previous = $subscription->quantity;

        if ($quantity === $previous) {
            return;
        }

        if ($quantity < $previous && $subscription->incomplete()) {
            return;
        }

        if ($quantity < $previous) {
            $subscription->ignoreIncompletePayments()->updateQuantity($quantity);
        } else {
            $this->growQuantity($subscription, $quantity);
        }

        TrackChannelBilling::capture($account, ChannelBillingEvent::ChannelsChanged, ['from' => $previous, 'to' => $quantity]);
    }

    /**
     * Stripe takes a pending update only on the subscription item, and a
     * declined card leaves it pending on an active subscription instead of
     * failing the request. Its open invoice is voided, so Stripe never
     * charges it later for a channel that was not connected.
     *
     * @throws ChannelChargeRefused
     */
    private function growQuantity(Subscription $subscription, int $quantity): void
    {
        $subscription->alwaysInvoice()->pendingIfPaymentFails()->updateQuantity($quantity, $subscription->stripe_price);

        $stripeSubscription = $subscription->asStripeSubscription();

        if (blank($stripeSubscription->pending_update)) {
            return;
        }

        $subscription->owner->stripe()->invoices->voidInvoice($stripeSubscription->latest_invoice);

        throw ChannelChargeRefused::chargeRefused();
    }

    private function moveToPerChannelPlan(Account $account, Subscription $subscription, int $quantity): void
    {
        if ($subscription->pastDue()) {
            throw ChannelChargeRefused::pastDue();
        }

        $plan = Plan::perChannel();
        $cancelledUntil = $this->cancelledUntil($subscription);

        try {
            $subscription->alwaysInvoice()->errorIfPaymentFails()->swap([
                $plan->stripe_monthly_price_id => ['quantity' => $quantity],
            ]);
        } catch (CardException $exception) {
            throw ChannelChargeRefused::chargeRefused($exception);
        }

        if (filled($cancelledUntil)) {
            $this->keepCancellation($subscription, $cancelledUntil);
        }

        if (SubscriptionPlanSync::allows($subscription->stripe_status)) {
            $account->update(['plan_id' => $plan->id]);
        }

        TrackChannelBilling::capture($account, ChannelBillingEvent::LegacyMoved, ['channels' => $quantity]);
    }
}
