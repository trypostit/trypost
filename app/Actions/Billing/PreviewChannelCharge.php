<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Dto\Billing\ChannelCharge;
use App\Dto\Billing\ChannelPriceTier;
use App\Models\Account;
use App\Models\Plan;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ApiErrorException;
use Stripe\Invoice as StripeInvoice;
use Stripe\Price;
use Stripe\StripeObject;
use Throwable;

class PreviewChannelCharge
{
    private const int CENTS_PER_UNIT = 100;

    /**
     * Stripe prices the change, coupon and currency included: what is invoiced
     * now, the next month's invoice once the account has that many channels,
     * and the price's tiers in the subscription's currency. A preview Stripe
     * cannot give is no preview: the page and the dialog show it as missing.
     */
    public function execute(Account $account, int $channels): ?ChannelCharge
    {
        if (config('trypost.self_hosted')) {
            return null;
        }

        $subscription = $account->subscription(Account::SUBSCRIPTION_NAME);

        if (blank($subscription)) {
            return null;
        }

        $price = $this->perChannelPrice($account);
        $quantity = max(1, $channels);

        try {
            $dueNow = $subscription->alwaysInvoice()->previewInvoice([$price => ['quantity' => $quantity]]);
            $monthly = $subscription->noProrate()->previewInvoice([$price => ['quantity' => $quantity]]);
        } catch (ApiErrorException) {
            return null;
        }

        if (blank($dueNow) || blank($monthly)) {
            return null;
        }

        $currency = Str::upper($monthly->asStripeInvoice()->currency);

        return new ChannelCharge(
            dueNow: $this->format($dueNow->rawAmountDue(), $currency),
            monthly: $this->format($this->recurringAmount($monthly->asStripeInvoice()), $currency),
            tiers: $this->tiers($price, $currency, $quantity),
        );
    }

    /**
     * The next invoice also carries the credits of earlier changes and the
     * customer's balance, which are not what the channels cost each month.
     */
    private function recurringAmount(StripeInvoice $invoice): int
    {
        return (int) collect($invoice->lines->autoPagingIterator())
            ->reject(fn (StripeObject $line): bool => (bool) data_get($line, 'parent.subscription_item_details.proration'))
            ->sum(fn (StripeObject $line): int => $line->amount - (int) collect($line->discount_amounts)->sum('amount'));
    }

    private function perChannelPrice(Account $account): string
    {
        if ($account->plan?->bills_extra_channels) {
            return $account->plan->stripe_monthly_price_id;
        }

        return Plan::perChannel()->stripe_monthly_price_id;
    }

    /**
     * A price Stripe cannot read leaves the tiers out; the totals above still
     * come from the preview.
     *
     * @return list<ChannelPriceTier>
     */
    private function tiers(string $priceId, string $currency, int $channels): array
    {
        $lowerCurrency = Str::lower($currency);

        try {
            $price = Cashier::stripe()->prices->retrieve($priceId, [
                'expand' => ['tiers', "currency_options.{$lowerCurrency}.tiers"],
            ]);
        } catch (Throwable) {
            return [];
        }

        $from = 1;

        return collect($this->tiersIn($price, $lowerCurrency))->map(function (StripeObject $tier) use (&$from, $currency, $channels): ChannelPriceTier {
            $flatAmount = (int) data_get($tier, 'flat_amount');
            $upTo = data_get($tier, 'up_to');
            $inTier = $this->channelsInTier($from, $upTo, $channels);
            $priced = new ChannelPriceTier(
                from: $from,
                upTo: $upTo,
                price: $this->format($this->tierAmount($tier), $currency),
                flat: $flatAmount > 0,
                channels: $inTier,
                amount: $this->tierTotal($tier, $inTier, $currency),
                unitPrice: $this->unitPrice($tier, $upTo, $currency),
            );
            $from = (int) $upTo + 1;

            return $priced;
        })->values()->all();
    }

    /**
     * @return list<StripeObject>
     */
    private function tiersIn(Price $price, string $currency): array
    {
        $tiers = data_get($price, "currency_options.{$currency}.tiers");

        if (filled($tiers)) {
            return $tiers;
        }

        if (Str::lower($price->currency) !== $currency) {
            return [];
        }

        return data_get($price, 'tiers') ?? [];
    }

    private function channelsInTier(int $from, ?int $upTo, int $channels): int
    {
        $last = min($channels, $upTo ?? $channels);

        return max(0, $last - $from + 1);
    }

    private function tierTotal(StripeObject $tier, int $channels, string $currency): string
    {
        if ($channels === 0) {
            return $this->format(0, $currency);
        }

        $cents = (int) data_get($tier, 'flat_amount') + ((int) data_get($tier, 'unit_amount') * $channels);

        return $this->format($cents, $currency);
    }

    private function unitPrice(StripeObject $tier, ?int $upTo, string $currency): ?string
    {
        $flatAmount = (int) data_get($tier, 'flat_amount');

        if ($flatAmount === 0) {
            return $this->format((int) data_get($tier, 'unit_amount'), $currency);
        }

        if (blank($upTo)) {
            return null;
        }

        return $this->format((int) round($flatAmount / $upTo), $currency);
    }

    private function tierAmount(StripeObject $tier): int
    {
        $flatAmount = (int) data_get($tier, 'flat_amount');

        if ($flatAmount > 0) {
            return $flatAmount;
        }

        return (int) data_get($tier, 'unit_amount');
    }

    private function format(int $cents, string $currency): string
    {
        return Number::currency(
            $cents / self::CENTS_PER_UNIT,
            in: $currency,
            locale: app()->getLocale(),
        );
    }
}
