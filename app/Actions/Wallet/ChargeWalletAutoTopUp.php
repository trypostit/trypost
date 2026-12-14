<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Dto\Wallet\TopUpPayment;
use App\Enums\Wallet\TransactionType;
use App\Models\Wallet;
use App\Support\Billing\StripeApiError;
use App\Support\Wallet\WalletLock;
use App\Support\Wallet\WalletStripeMetadata;
use Laravel\Cashier\Cashier;
use Stripe\Exception\CardException;
use Stripe\Exception\InvalidRequestException;

class ChargeWalletAutoTopUp
{
    public function __construct(private FailWalletAutoTopUp $failAutoTopUp) {}

    public function execute(Wallet $wallet): void
    {
        $attemptStartedAt = $wallet->auto_top_up_pending_at->getTimestamp();
        $amountMicros = (int) $wallet->auto_top_up_pending_amount_micros;
        $payment = TopUpPayment::fromArray($wallet->auto_top_up_pending_payment);

        try {
            $paymentIntent = Cashier::stripe()->paymentIntents->create([
                'amount' => $payment->amountMinorUnits,
                'currency' => $payment->currency->value,
                'customer' => $wallet->account->stripeId(),
                'payment_method' => $payment->paymentMethodId,
                'payment_method_types' => ['card'],
                'off_session' => true,
                'confirm' => true,
                'metadata' => WalletStripeMetadata::for($wallet->account_id, $amountMicros, TransactionType::AutoTopUp, null, $payment),
            ], ['idempotency_key' => "wallet-auto-top-up:{$wallet->id}:{$attemptStartedAt}"]);
        } catch (CardException $exception) {
            $this->failDeclined($wallet, $attemptStartedAt, data_get($exception->getError(), 'payment_intent.id'));

            return;
        } catch (InvalidRequestException $exception) {
            if (! StripeApiError::isLostCard($exception)) {
                throw $exception;
            }

            $this->failDeclined($wallet, $attemptStartedAt, data_get($exception->getError(), 'payment_intent.id'));

            return;
        }

        $this->recordPayment($wallet, $attemptStartedAt, $paymentIntent->id);
        $this->failAutoTopUp->ifNeedsCustomer($wallet, $paymentIntent);
    }

    private function failDeclined(Wallet $wallet, int $attemptStartedAt, ?string $paymentIntentId): void
    {
        if (blank($paymentIntentId)) {
            $this->failAutoTopUp->forAttempt($wallet, $attemptStartedAt);

            return;
        }

        $this->recordPayment($wallet, $attemptStartedAt, $paymentIntentId);
        $this->failAutoTopUp->execute($wallet, $paymentIntentId);
    }

    /** Its webhook may already have credited it, before the payment was recorded here. */
    private function recordPayment(Wallet $wallet, int $attemptStartedAt, string $paymentIntentId): void
    {
        WalletLock::run($wallet->id, function (Wallet $locked) use ($attemptStartedAt, $paymentIntentId): void {
            if ($locked->auto_top_up_pending_at?->getTimestamp() !== $attemptStartedAt || filled($locked->auto_top_up_pending_payment_intent_id)) {
                return;
            }

            if ($locked->transactions()->where('stripe_payment_intent_id', $paymentIntentId)->exists()) {
                $locked->update(Wallet::NO_PENDING_AUTO_TOP_UP);

                return;
            }

            $locked->update(['auto_top_up_pending_payment_intent_id' => $paymentIntentId]);
        });
    }
}
