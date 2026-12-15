<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Dto\Wallet\TopUpPayment;
use App\Models\Account;
use App\Support\Wallet\WalletStripeMetadata;
use Laravel\Cashier\Cashier;
use Stripe\Invoice as StripeInvoice;
use Stripe\PaymentIntent;

/**
 * Stripe answers a repeated idempotency key with its first response (the draft),
 * so the invoice is read again before finalizing or attaching the payment.
 */
class IssueWalletTopUpInvoice
{
    public function execute(Account $account, string $paymentIntentId): void
    {
        $paymentIntent = Cashier::stripe()->paymentIntents->retrieve($paymentIntentId);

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
            $invoice = $this->finalize($account, $invoice, $paymentIntent);
        }

        if ($invoice->status !== StripeInvoice::STATUS_OPEN) {
            return;
        }

        Cashier::stripe()->invoices->attachPayment($invoice->id, ['payment_intent' => $paymentIntent->id]);
    }

    private function finalize(Account $account, StripeInvoice $invoice, PaymentIntent $paymentIntent): StripeInvoice
    {
        Cashier::stripe()->invoiceItems->create([
            'customer' => $paymentIntent->customer,
            'invoice' => $invoice->id,
            'currency' => $paymentIntent->currency,
            'amount' => $paymentIntent->amount,
            'description' => TopUpPayment::itemName(
                WalletStripeMetadata::amountMicros($paymentIntent->metadata->toArray()),
                $account->owner->preferredLocale(),
            ),
        ], ['idempotency_key' => "wallet-top-up-invoice-item:{$paymentIntent->id}"]);

        return Cashier::stripe()->invoices->finalizeInvoice($invoice->id, ['auto_advance' => false]);
    }
}
