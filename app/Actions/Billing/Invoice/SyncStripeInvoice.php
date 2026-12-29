<?php

declare(strict_types=1);

namespace App\Actions\Billing\Invoice;

use App\Enums\Billing\Interval;
use App\Enums\Invoice\Kind;
use App\Enums\Invoice\Status;
use App\Models\Invoice;
use App\Models\Offer;
use App\Models\Plan;
use App\Support\Billing\StripeValue;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Support\Str;
use Laravel\Cashier\Cashier;
use Stripe\Exception\InvalidRequestException;

class SyncStripeInvoice
{
    public static function execute(string $stripeInvoiceId): ?Invoice
    {
        try {
            $stripeInvoice = Cashier::stripe()->invoices->retrieve($stripeInvoiceId, ['expand' => ['payments']]);
        } catch (InvalidRequestException $exception) {
            if ($exception->getStripeCode() !== 'resource_missing') {
                throw $exception;
            }

            Invoice::query()->where('stripe_id', $stripeInvoiceId)->delete();

            return null;
        }

        return self::fromStripe($stripeInvoice->toArray());
    }

    /**
     * @param  array<string, mixed>  $stripeInvoice
     */
    public static function fromStripe(array $stripeInvoice): Invoice
    {
        $charge = self::charge($stripeInvoice);
        $priceId = self::priceId($stripeInvoice);
        $plan = transform($priceId, fn (string $priceId): ?Plan => Plan::query()->forStripePrices([$priceId])->first());

        $invoice = Invoice::query()->firstOrNew(['stripe_id' => data_get($stripeInvoice, 'id')]);

        $invoice->fill([
            'account_id' => Cashier::findBillable(data_get($stripeInvoice, 'customer'))?->getKey(),
            'stripe_customer_id' => data_get($stripeInvoice, 'customer'),
            'stripe_subscription_id' => data_get($stripeInvoice, 'parent.subscription_details.subscription'),
            'number' => data_get($stripeInvoice, 'number'),
            'status' => data_get($stripeInvoice, 'status'),
            'kind' => self::kind($stripeInvoice),
            'billing_reason' => data_get($stripeInvoice, 'billing_reason'),
            'plan_id' => $plan?->id,
            'stripe_price_id' => $priceId,
            'interval' => transform($plan, fn (Plan $plan): Interval => Interval::forPrice($plan, $priceId)),
            'offer_id' => self::offerId($stripeInvoice),
            'currency' => data_get($stripeInvoice, 'currency'),
            'subtotal' => data_get($stripeInvoice, 'subtotal'),
            'discount_amount' => collect(data_get($stripeInvoice, 'total_discount_amounts', []))->sum('amount'),
            'total' => data_get($stripeInvoice, 'total'),
            'amount_due' => data_get($stripeInvoice, 'amount_due'),
            'amount_paid' => data_get($stripeInvoice, 'amount_paid'),
            'amount_remaining' => data_get($stripeInvoice, 'amount_remaining'),
            'amount_refunded' => data_get($charge, 'amount_refunded', 0),
            'settlement_currency' => transform(data_get($charge, 'balance_transaction.currency'), fn (string $currency): string => Str::lower($currency)),
            'stripe_exchange_rate' => data_get($charge, 'balance_transaction.exchange_rate'),
            'fee' => data_get($charge, 'balance_transaction.fee'),
            'net' => data_get($charge, 'balance_transaction.net'),
            'customer_country' => data_get($charge, 'billing_details.address.country') ?? data_get($stripeInvoice, 'customer_address.country'),
            'card_brand' => data_get($charge, 'payment_method_details.card.brand'),
            'card_country' => data_get($charge, 'payment_method_details.card.country'),
            'period_start' => StripeValue::timestamp(data_get($stripeInvoice, 'period_start')),
            'period_end' => StripeValue::timestamp(data_get($stripeInvoice, 'period_end')),
            'finalized_at' => StripeValue::timestamp(data_get($stripeInvoice, 'status_transitions.finalized_at')),
            'paid_at' => StripeValue::timestamp(data_get($stripeInvoice, 'status_transitions.paid_at')),
            'refunded_at' => StripeValue::timestamp(collect(data_get($charge, 'refunds.data', []))->where('status', 'succeeded')->max('created')),
            'voided_at' => StripeValue::timestamp(data_get($stripeInvoice, 'status_transitions.voided_at')),
            'marked_uncollectible_at' => StripeValue::timestamp(data_get($stripeInvoice, 'status_transitions.marked_uncollectible_at')),
            'stripe_created_at' => StripeValue::timestamp(data_get($stripeInvoice, 'created')),
        ]);

        ConvertInvoiceToUsd::execute($invoice);

        $invoice->save();

        return $invoice;
    }

    /**
     * @param  array<string, mixed>  $stripeInvoice
     */
    private static function kind(array $stripeInvoice): Kind
    {
        if (WalletStripeMetadata::isWallet(WalletStripeMetadata::fromObject($stripeInvoice))) {
            return Kind::Wallet;
        }

        return Kind::Subscription;
    }

    /**
     * An invoice paid outside Stripe has no charge.
     *
     * @param  array<string, mixed>  $stripeInvoice
     * @return array<string, mixed>|null
     */
    private static function charge(array $stripeInvoice): ?array
    {
        if (data_get($stripeInvoice, 'status') !== Status::Paid->value) {
            return null;
        }

        $payment = collect(data_get($stripeInvoice, 'payments.data', []))->firstWhere('status', 'paid');
        $paymentIntentId = data_get($payment, 'payment.payment_intent');

        if (blank($paymentIntentId)) {
            return null;
        }

        $paymentIntent = Cashier::stripe()->paymentIntents->retrieve($paymentIntentId, [
            'expand' => ['latest_charge.balance_transaction', 'latest_charge.refunds'],
        ]);

        return data_get($paymentIntent->toArray(), 'latest_charge');
    }

    /**
     * The price of the line that charges the most: on a plan change the
     * invoice also credits the old plan, with a negative line.
     *
     * @param  array<string, mixed>  $stripeInvoice
     */
    private static function priceId(array $stripeInvoice): ?string
    {
        $line = collect(data_get($stripeInvoice, 'lines.data', []))->sortByDesc('amount')->first();

        return data_get($line, 'pricing.price_details.price');
    }

    /**
     * @param  array<string, mixed>  $stripeInvoice
     */
    private static function offerId(array $stripeInvoice): ?string
    {
        $offerId = data_get($stripeInvoice, 'parent.subscription_details.metadata.trypost_offer_id');

        if (! Str::isUuid($offerId)) {
            return null;
        }

        return Offer::query()->whereKey($offerId)->value('id');
    }
}
