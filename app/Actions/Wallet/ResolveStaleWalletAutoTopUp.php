<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Jobs\Wallet\TopUpWalletAutomatically;
use App\Models\Wallet;
use App\Support\Billing\StripeApiError;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;
use Stripe\PaymentIntent;

class ResolveStaleWalletAutoTopUp
{
    public const int STALE_AFTER_MINUTES = 60;

    /** Stripe forgets an idempotency key after 24 hours; past that, asking again could charge twice, so the attempt fails. */
    private const int RESEND_WITHIN_HOURS = 23;

    public function __construct(private FailWalletAutoTopUp $failAutoTopUp, private CreditWalletTopUp $creditWalletTopUp) {}

    public function execute(Wallet $wallet): void
    {
        if (blank($wallet->auto_top_up_pending_at) || $wallet->auto_top_up_pending_at->isAfter(now()->subMinutes(self::STALE_AFTER_MINUTES))) {
            return;
        }

        if (blank($wallet->auto_top_up_pending_payment_intent_id)) {
            $this->retryOrFailUnsentAttempt($wallet);

            return;
        }

        $this->resolvePendingPaymentIntent($wallet, $wallet->auto_top_up_pending_payment_intent_id);
    }

    private function retryOrFailUnsentAttempt(Wallet $wallet): void
    {
        if (! $wallet->account->hasActiveSubscription()) {
            $this->clearUnsentPending($wallet);

            return;
        }

        if ($wallet->auto_top_up_pending_at->isAfter(now()->subHours(self::RESEND_WITHIN_HOURS))) {
            TopUpWalletAutomatically::dispatch($wallet);

            return;
        }

        $this->failAutoTopUp->forAttempt($wallet, $wallet->auto_top_up_pending_at->getTimestamp());
    }

    private function resolvePendingPaymentIntent(Wallet $wallet, string $paymentIntentId): void
    {
        try {
            $paymentIntent = Cashier::stripe()->paymentIntents->retrieve($paymentIntentId);
        } catch (InvalidRequestException $exception) {
            $this->clearPendingIfMissing($wallet, $paymentIntentId, $exception);

            return;
        } catch (ApiErrorException) {
            return;
        }

        if ($paymentIntent->status === PaymentIntent::STATUS_SUCCEEDED) {
            $this->creditSucceeded($wallet, $paymentIntent);

            return;
        }

        $this->failAutoTopUp->ifNeedsCustomer($wallet, $paymentIntent);
    }

    /** A payment charged other than quoted is never credited, and its reservation stays so no other top-up charges the card until someone looks at it. */
    private function creditSucceeded(Wallet $wallet, PaymentIntent $paymentIntent): void
    {
        if (! WalletStripeMetadata::isChargedAsQuoted($paymentIntent->toArray())) {
            Log::error('A wallet auto top-up was charged other than quoted and was not credited', [
                'wallet_id' => $wallet->id,
                'payment_intent_id' => $paymentIntent->id,
            ]);

            return;
        }

        $this->creditWalletTopUp->forStripePayment($paymentIntent->metadata->toArray(), $paymentIntent->id, $paymentIntent->payment_method);

        $this->clearPending($wallet, $paymentIntent->id);
    }

    private function clearPendingIfMissing(Wallet $wallet, string $paymentIntentId, InvalidRequestException $exception): void
    {
        if (! StripeApiError::isGone($exception)) {
            return;
        }

        $this->clearPending($wallet, $paymentIntentId);
    }

    private function clearUnsentPending(Wallet $wallet): void
    {
        Wallet::query()
            ->whereKey($wallet->id)
            ->whereNull('auto_top_up_pending_payment_intent_id')
            ->where('auto_top_up_pending_at', $wallet->auto_top_up_pending_at)
            ->update(Wallet::NO_PENDING_AUTO_TOP_UP);
    }

    private function clearPending(Wallet $wallet, string $paymentIntentId): void
    {
        Wallet::query()
            ->whereKey($wallet->id)
            ->where('auto_top_up_pending_payment_intent_id', $paymentIntentId)
            ->update(Wallet::NO_PENDING_AUTO_TOP_UP);
    }
}
