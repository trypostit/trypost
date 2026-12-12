<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Models\Account;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Number;
use Laravel\Cashier\Cashier;
use Stripe\Invoice as StripeInvoice;
use Stripe\PaymentIntent;

/**
 * A top-up is paid before it has an invoice: the invoice is issued for the
 * payment afterwards and the paid payment attached to it, so it is paid at
 * once and a declined card never leaves an open invoice behind. Each request
 * carries an idempotency key of the payment, so a retry finds the invoice it
 * already made instead of issuing a second one. Stripe answers a repeated key
 * with its first response, the invoice as a draft, so a retry reads the
 * invoice again before finalizing or paying it.
 */
class IssueWalletTopUpInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Account $account, public string $paymentIntentId)
    {
        $this->onQueue('wallet');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function handle(): void
    {
        $paymentIntent = Cashier::stripe()->paymentIntents->retrieve($this->paymentIntentId);

        if ($paymentIntent->status !== PaymentIntent::STATUS_SUCCEEDED) {
            return;
        }

        $invoice = Cashier::stripe()->invoices->create([
            'customer' => $paymentIntent->customer,
            'currency' => $paymentIntent->currency,
            'collection_method' => 'charge_automatically',
            'auto_advance' => false,
            'pending_invoice_items_behavior' => 'exclude',
            'metadata' => $paymentIntent->metadata->toArray(),
        ], ['idempotency_key' => "wallet-top-up-invoice:{$paymentIntent->id}"]);
        $invoice = Cashier::stripe()->invoices->retrieve($invoice->id);

        if ($invoice->status === StripeInvoice::STATUS_DRAFT) {
            $invoice = $this->finalize($invoice, $paymentIntent);
        }

        if ($invoice->status !== StripeInvoice::STATUS_OPEN) {
            return;
        }

        Cashier::stripe()->invoices->attachPayment($invoice->id, ['payment_intent' => $paymentIntent->id]);
    }

    private function finalize(StripeInvoice $invoice, PaymentIntent $paymentIntent): StripeInvoice
    {
        Cashier::stripe()->invoiceItems->create([
            'customer' => $paymentIntent->customer,
            'invoice' => $invoice->id,
            'currency' => $paymentIntent->currency,
            'amount' => $paymentIntent->amount,
            'description' => $this->description($paymentIntent),
        ], ['idempotency_key' => "wallet-top-up-invoice-item:{$paymentIntent->id}"]);

        return Cashier::stripe()->invoices->finalizeInvoice($invoice->id, ['auto_advance' => false]);
    }

    private function description(PaymentIntent $paymentIntent): string
    {
        $locale = $this->account->owner?->preferredLocale() ?? app()->getLocale();
        $micros = (int) data_get($paymentIntent->metadata->toArray(), WalletStripeMetadata::AMOUNT_MICROS);

        return __('billing.wallet.checkout_item', [
            'amount' => Number::format(Micros::toDollars($micros), precision: 2, locale: $locale),
        ], $locale);
    }
}
