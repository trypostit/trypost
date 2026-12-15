<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Dto\Wallet\TopUpPayment;
use App\Enums\Wallet\TransactionType;
use App\Models\Wallet;
use App\Support\Billing\StripeErrors;
use App\Support\Wallet\WalletLock;
use App\Support\Wallet\WalletStripeMetadata;
use Laravel\Cashier\Cashier;
use Stripe\Exception\CardException;
use Stripe\Exception\InvalidRequestException;
use Stripe\Invoice as StripeInvoice;

/**
 * Charges the card through the top-up's own invoice. A retry repeats the same
 * idempotency keys and reads the invoice again, so it resumes where the attempt
 * before it stopped; Stripe never charges a paid invoice twice.
 */
class ChargeWalletAutoTopUp
{
    public function __construct(private FailWalletAutoTopUp $failAutoTopUp) {}

    public function execute(Wallet $wallet): void
    {
        $attemptStartedAt = $wallet->auto_top_up_pending_at->getTimestamp();
        $payment = TopUpPayment::fromArray($wallet->auto_top_up_pending_payment);
        $metadata = WalletStripeMetadata::for($wallet->account_id, (int) $wallet->auto_top_up_pending_amount_micros, TransactionType::AutoTopUp, null, $payment);
        $idempotencyKey = "wallet-auto-top-up:{$wallet->id}:{$attemptStartedAt}";

        try {
            $invoice = $this->invoice($wallet, $payment, $metadata, $idempotencyKey);
            $paymentIntentId = $this->charge($wallet, $invoice, $payment, $metadata, $idempotencyKey);
        } catch (CardException) {
            $this->fail($wallet, $attemptStartedAt, $invoice ?? null);

            return;
        } catch (InvalidRequestException $exception) {
            if (! StripeErrors::isLostCard($exception)) {
                throw $exception;
            }

            $this->fail($wallet, $attemptStartedAt, $invoice ?? null);

            return;
        }

        $this->recordPayment($wallet, $attemptStartedAt, $paymentIntentId);
    }

    /**
     * Stripe takes a customer's credit (left by a plan downgrade) off any
     * invoice, which would charge less than the top-up and spend what belongs
     * to the subscription, so that customer's top-up has no invoice.
     *
     * @param  array<string, string|int>  $metadata
     */
    private function invoice(Wallet $wallet, TopUpPayment $payment, array $metadata, string $idempotencyKey): ?StripeInvoice
    {
        $invoices = Cashier::stripe()->invoices;
        $invoiceId = $this->createInvoice($wallet, $payment, $metadata, $idempotencyKey);

        try {
            $invoice = $invoices->retrieve($invoiceId, ['expand' => ['payments']]);
        } catch (InvalidRequestException $exception) {
            if (! StripeErrors::isGone($exception)) {
                throw $exception;
            }

            return null;
        }

        if ($invoice->status !== StripeInvoice::STATUS_DRAFT) {
            return $invoice;
        }

        if ($invoice->amount_due !== $payment->amountMinorUnits) {
            $invoices->delete($invoiceId);

            return null;
        }

        return $invoices->finalizeInvoice($invoiceId, ['auto_advance' => false, 'expand' => ['payments']]);
    }

    /**
     * @param  array<string, string|int>  $metadata
     */
    private function createInvoice(Wallet $wallet, TopUpPayment $payment, array $metadata, string $idempotencyKey): string
    {
        $customerId = $wallet->account->stripeId();

        $invoice = Cashier::stripe()->invoices->create([
            'customer' => $customerId,
            'currency' => $payment->currency->value,
            'collection_method' => StripeInvoice::COLLECTION_METHOD_CHARGE_AUTOMATICALLY,
            'auto_advance' => false,
            'pending_invoice_items_behavior' => 'exclude',
            'payment_settings' => ['payment_method_types' => ['card']],
            'metadata' => $metadata,
        ], ['idempotency_key' => "{$idempotencyKey}:invoice"]);

        Cashier::stripe()->invoiceItems->create([
            'customer' => $customerId,
            'invoice' => $invoice->id,
            'currency' => $payment->currency->value,
            'amount' => $payment->amountMinorUnits,
            'description' => TopUpPayment::itemName((int) $wallet->auto_top_up_pending_amount_micros, $wallet->account->owner->preferredLocale()),
        ], ['idempotency_key' => "{$idempotencyKey}:invoice-item"]);

        return $invoice->id;
    }

    /**
     * @param  array<string, string|int>  $metadata
     */
    private function charge(Wallet $wallet, ?StripeInvoice $invoice, TopUpPayment $payment, array $metadata, string $idempotencyKey): string
    {
        if (blank($invoice)) {
            return $this->chargeWithoutInvoice($wallet, $payment, $metadata, $idempotencyKey);
        }

        $paymentIntentId = data_get($invoice->toArray(), 'payments.data.0.payment.payment_intent');

        if ($invoice->status === StripeInvoice::STATUS_PAID) {
            return $paymentIntentId;
        }

        Cashier::stripe()->paymentIntents->update($paymentIntentId, ['metadata' => $metadata]);
        Cashier::stripe()->invoices->pay($invoice->id, ['payment_method' => $payment->paymentMethodId, 'off_session' => true]);

        return $paymentIntentId;
    }

    /**
     * @param  array<string, string|int>  $metadata
     */
    private function chargeWithoutInvoice(Wallet $wallet, TopUpPayment $payment, array $metadata, string $idempotencyKey): string
    {
        return Cashier::stripe()->paymentIntents->create([
            'amount' => $payment->amountMinorUnits,
            'currency' => $payment->currency->value,
            'customer' => $wallet->account->stripeId(),
            'payment_method' => $payment->paymentMethodId,
            'payment_method_types' => ['card'],
            'off_session' => true,
            'confirm' => true,
            'metadata' => $metadata,
        ], ['idempotency_key' => $idempotencyKey])->id;
    }

    /** The attempt ends first, so an invoice Stripe cannot void now never has its card charged again. */
    private function fail(Wallet $wallet, int $attemptStartedAt, ?StripeInvoice $invoice): void
    {
        $this->failAutoTopUp->forAttempt($wallet, $attemptStartedAt);

        if (blank($invoice)) {
            return;
        }

        rescue(fn () => Cashier::stripe()->invoices->voidInvoice($invoice->id), report: false);
    }

    /** Its webhook may already have credited it, before the payment was recorded here. */
    private function recordPayment(Wallet $wallet, int $attemptStartedAt, string $paymentIntentId): void
    {
        WalletLock::run($wallet->id, function (Wallet $locked) use ($attemptStartedAt, $paymentIntentId): void {
            if ($locked->auto_top_up_pending_at?->getTimestamp() !== $attemptStartedAt || filled($locked->auto_top_up_pending_payment_intent_id)) {
                return;
            }

            if ($locked->transactions()->creditedBy($paymentIntentId)->exists()) {
                $locked->update(Wallet::NO_PENDING_AUTO_TOP_UP);

                return;
            }

            $locked->update(['auto_top_up_pending_payment_intent_id' => $paymentIntentId]);
        });
    }
}
