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
     * Null when the customer has a balance on Stripe (a downgrade leaves a
     * credit): Stripe takes it off any invoice, which would charge another
     * amount and spend what belongs to the subscription.
     *
     * A repeated idempotency key answers with the first response (the draft),
     * so the invoice is read again to resume it where the last try stopped.
     */
    public function execute(AutoTopUpAttempt $attempt): ?StripeInvoice
    {
        $invoice = $this->find($this->draft($attempt));

        if ($invoice?->status !== StripeInvoice::STATUS_DRAFT) {
            return $invoice;
        }

        if ($invoice->amount_due !== $attempt->payment->amountMinorUnits) {
            Cashier::stripe()->invoices->delete($invoice->id);

            return null;
        }

        return Cashier::stripe()->invoices->finalizeInvoice($invoice->id, ['auto_advance' => false, 'expand' => ['payments']]);
    }

    private function draft(AutoTopUpAttempt $attempt): string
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

    /** An earlier try deletes the draft of a customer with a balance. */
    private function find(string $invoiceId): ?StripeInvoice
    {
        try {
            return Cashier::stripe()->invoices->retrieve($invoiceId, ['expand' => ['payments']]);
        } catch (InvalidRequestException $exception) {
            throw_unless(StripeErrors::isGone($exception), $exception);

            return null;
        }
    }
}
