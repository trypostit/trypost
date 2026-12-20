<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Exceptions\Billing\ChannelChargeRefused;
use App\Models\Account;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\Billing\SubscriptionPlanSync;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Exceptions\IncompletePayment;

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
        Cache::lock("channel_billing:{$account->id}", self::LOCK_SECONDS)
            ->block(self::WAIT_SECONDS, fn () => $this->apply($account->fresh(), max(1, $channels)));
    }

    private function apply(Account $account, int $quantity): void
    {
        $subscription = $account->subscription(Account::SUBSCRIPTION_NAME);

        if (blank($subscription)) {
            return;
        }

        try {
            if ($account->plan?->bills_extra_channels) {
                $this->updateQuantity($subscription, $quantity);

                return;
            }

            if ($quantity > $account->includedChannels()) {
                $this->moveToPerChannelPlan($account, $subscription, $quantity);
            }
        } catch (IncompletePayment $exception) {
            throw ChannelChargeRefused::from($exception);
        }
    }

    private function updateQuantity(Subscription $subscription, int $quantity): void
    {
        if ($quantity === $subscription->quantity) {
            return;
        }

        if ($quantity < $subscription->quantity) {
            $subscription->updateQuantity($quantity);

            return;
        }

        $subscription->alwaysInvoice()->pendingIfPaymentFails()->updateQuantity($quantity);
    }

    private function moveToPerChannelPlan(Account $account, Subscription $subscription, int $quantity): void
    {
        $plan = Plan::perChannel();

        $subscription->alwaysInvoice()->pendingIfPaymentFails()->swap([
            $plan->stripe_monthly_price_id => ['quantity' => $quantity],
        ]);

        if (SubscriptionPlanSync::allows($subscription->stripe_status)) {
            $account->update(['plan_id' => $plan->id]);
        }
    }
}
