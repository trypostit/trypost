<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Dto\Wallet\AutoTopUpAttempt;
use App\Support\Billing\StripeErrors;
use Laravel\Cashier\Cashier;
use Stripe\Exception\InvalidRequestException;
use Stripe\Invoice as StripeInvoice;

class IssueWalletAutoTopUpInvoice
{
    /**
     * The finalized invoice of the top-up, or null when the card has to be
     * charged without one (see `isChangedBySubscriptionCredit()`).
     *
     * A retry gets the first answer again for a repeated idempotency key (the
     * draft), so the invoice is read to resume it where the last try stopped.
     */
    public function execute(AutoTopUpAttempt $attempt): ?StripeInvoice
    {
        $invoice = $this->findUnlessDeleted($this->createDraft($attempt));

        if ($invoice?->status !== StripeInvoice::STATUS_DRAFT) {
            return $invoice;
        }

        if ($this->isChangedBySubscriptionCredit($invoice, $attempt)) {
            Cashier::stripe()->invoices->delete($invoice->id);

            return null;
        }

        return Cashier::stripe()->invoices->finalizeInvoice($invoice->id, ['auto_advance' => false, 'expand' => ['payments']]);
    }

    /**
     * Moving to a cheaper plan leaves the customer a subscription credit on
     * Stripe (not the wallet's balance), which Stripe takes off any invoice. It
     * belongs to the next renewals, never to a top-up.
     */
    private function isChangedBySubscriptionCredit(StripeInvoice $invoice, AutoTopUpAttempt $attempt): bool
    {
        return $invoice->amount_due !== $attempt->payment->amountMinorUnits;
    }

    private function createDraft(AutoTopUpAttempt $attempt): string
    {
        $invoice = Cashier::stripe()->invoices->create([
            'customer' => $attempt->customerId,
            'currency' => $attempt->payment->currency->value,
            'collection_method' => StripeInvoice::COLLECTION_METHOD_CHARGE_AUTOMATICALLY,
            'auto_advance' => false,
            'pending_invoice_items_behavior' => 'exclude',
            'payment_settings' => ['payment_method_types' => ['card']],
            'metadata' => $attempt->metadata,
        ], ['idempotency_key' => "{$attempt->idempotencyKey}:invoice"]);

        Cashier::stripe()->invoiceItems->create([
            'customer' => $attempt->customerId,
            'invoice' => $invoice->id,
            'currency' => $attempt->payment->currency->value,
            'amount' => $attempt->payment->amountMinorUnits,
            'description' => $attempt->description,
        ], ['idempotency_key' => "{$attempt->idempotencyKey}:invoice-item"]);

        return $invoice->id;
    }

    /** A draft deleted by an earlier try tells this one to charge without an invoice too, so the card is never charged both ways. */
    private function findUnlessDeleted(string $invoiceId): ?StripeInvoice
    {
        try {
            return Cashier::stripe()->invoices->retrieve($invoiceId, ['expand' => ['payments']]);
        } catch (InvalidRequestException $exception) {
            throw_unless(StripeErrors::isGone($exception), $exception);

            return null;
        }
    }
}
