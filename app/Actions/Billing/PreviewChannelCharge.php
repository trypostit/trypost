<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Dto\Billing\ChannelCharge;
use App\Models\Account;
use App\Models\Plan;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Laravel\Cashier\Invoice;

class PreviewChannelCharge
{
    private const int CENTS_PER_UNIT = 100;

    /**
     * Stripe prices the change, coupon and currency included: what is invoiced
     * now and the next month's invoice once the account has that many channels.
     */
    public function execute(Account $account, int $channels): ?ChannelCharge
    {
        $subscription = $account->subscription(Account::SUBSCRIPTION_NAME);

        if (blank($subscription)) {
            return null;
        }

        $plan = $account->plan?->bills_extra_channels ? $account->plan : Plan::perChannel();
        $prices = [$plan->stripe_monthly_price_id => ['quantity' => max(1, $channels)]];

        $dueNow = $subscription->alwaysInvoice()->previewInvoice($prices);
        $monthly = $subscription->noProrate()->previewInvoice($prices);

        if (blank($dueNow) || blank($monthly)) {
            return null;
        }

        return new ChannelCharge(
            dueNow: $this->format($dueNow),
            monthly: $this->format($monthly),
        );
    }

    private function format(Invoice $invoice): string
    {
        return Number::currency(
            $invoice->rawAmountDue() / self::CENTS_PER_UNIT,
            in: Str::upper($invoice->asStripeInvoice()->currency),
            locale: app()->getLocale(),
        );
    }
}
