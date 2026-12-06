<?php

declare(strict_types=1);

namespace App\Actions\Billing\Invoice;

use App\Enums\Billing\Currency;
use App\Models\Invoice;

/**
 * Fills an invoice's `*_usd` columns at the rate Stripe used. Stripe settles
 * every charge in the account's currency and records the rate on the charge's
 * balance transaction: a charge in another currency carries its own rate, and
 * a charge in the settlement currency carries none. A charge in neither USD
 * nor the settlement currency borrows the USD rate of the USD charge settled
 * closest in time.
 */
class ConvertInvoiceToUsd
{
    public static function execute(Invoice $invoice): void
    {
        $settlementPerUsd = self::settlementPerUsd($invoice);
        $usdRate = self::usdRate($invoice, $settlementPerUsd);

        $invoice->fill([
            'usd_rate' => $usdRate,
            'discount_usd' => self::times($invoice->discount_amount, $usdRate),
            'amount_paid_usd' => self::times($invoice->amount_paid, $usdRate),
            'amount_refunded_usd' => self::times($invoice->amount_refunded, $usdRate),
            'fee_usd' => self::dividedBy($invoice->fee, $settlementPerUsd),
            'net_usd' => self::dividedBy($invoice->net, $settlementPerUsd),
        ]);
    }

    private static function settlementPerUsd(Invoice $invoice): ?float
    {
        if ($invoice->settlement_currency === Currency::Usd) {
            return 1.0;
        }

        if ($invoice->currency === Currency::Usd) {
            return $invoice->stripe_exchange_rate ?? 1.0;
        }

        return Invoice::nearestUsdExchangeRate($invoice->paid_at ?? $invoice->stripe_created_at);
    }

    private static function usdRate(Invoice $invoice, ?float $settlementPerUsd): ?float
    {
        if ($invoice->currency === Currency::Usd) {
            return 1.0;
        }

        if (blank($settlementPerUsd)) {
            return null;
        }

        return self::settlementPerUnit($invoice) / $settlementPerUsd;
    }

    private static function settlementPerUnit(Invoice $invoice): float
    {
        if (blank($invoice->settlement_currency) || $invoice->settlement_currency === $invoice->currency) {
            return 1.0;
        }

        return $invoice->stripe_exchange_rate ?? 1.0;
    }

    private static function times(?int $amount, ?float $rate): ?int
    {
        if (blank($amount) || blank($rate)) {
            return null;
        }

        return (int) round($amount * $rate);
    }

    private static function dividedBy(?int $amount, ?float $rate): ?int
    {
        if (blank($amount) || blank($rate)) {
            return null;
        }

        return (int) round($amount / $rate);
    }
}
