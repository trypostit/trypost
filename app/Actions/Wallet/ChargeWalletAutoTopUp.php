<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Dto\Wallet\AutoTopUpAttempt;
use App\Models\Wallet;
use App\Support\Billing\StripeErrors;
use App\Support\Wallet\WalletLock;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ApiErrorException;
use Stripe\Invoice as StripeInvoice;

class ChargeWalletAutoTopUp
{
    public function __construct(private IssueWalletAutoTopUpInvoice $issueInvoice, private FailWalletAutoTopUp $failAutoTopUp) {}

    public function execute(Wallet $wallet): void
    {
        $attempt = AutoTopUpAttempt::fromReservation($wallet);
        $invoice = null;

        try {
            $invoice = $this->issueInvoice->execute($attempt);
            $paymentIntentId = $this->charge($attempt, $invoice);
        } catch (ApiErrorException $exception) {
            throw_unless(StripeErrors::isCardRefused($exception), $exception);

            $this->failAttempt($wallet, $attempt, $invoice);

            return;
        }

        $this->recordPayment($wallet, $attempt->startedAt, $paymentIntentId);
    }

    private function charge(AutoTopUpAttempt $attempt, ?StripeInvoice $invoice): string
    {
        if (blank($invoice)) {
            return $this->chargeWithoutInvoice($attempt);
        }

        $paymentIntentId = $invoice->payments->first()->payment->payment_intent;

        if ($invoice->status === StripeInvoice::STATUS_OPEN) {
            Cashier::stripe()->paymentIntents->update($paymentIntentId, ['metadata' => $attempt->metadata]);
            Cashier::stripe()->invoices->pay($invoice->id, ['payment_method' => $attempt->payment->paymentMethodId, 'off_session' => true]);
        }

        return $paymentIntentId;
    }

    private function chargeWithoutInvoice(AutoTopUpAttempt $attempt): string
    {
        return Cashier::stripe()->paymentIntents->create([
            'amount' => $attempt->payment->amountMinorUnits,
            'currency' => $attempt->payment->currency->value,
            'customer' => $attempt->customerId,
            'payment_method' => $attempt->payment->paymentMethodId,
            'payment_method_types' => ['card'],
            'off_session' => true,
            'confirm' => true,
            'metadata' => $attempt->metadata,
        ], ['idempotency_key' => $attempt->idempotencyKey])->id;
    }

    /** The attempt ends first, so an invoice Stripe cannot void now never has its card charged again. */
    private function failAttempt(Wallet $wallet, AutoTopUpAttempt $attempt, ?StripeInvoice $invoice): void
    {
        $this->failAutoTopUp->forAttempt($wallet, $attempt->startedAt);

        if (filled($invoice)) {
            rescue(fn () => Cashier::stripe()->invoices->voidInvoice($invoice->id), report: false);
        }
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
