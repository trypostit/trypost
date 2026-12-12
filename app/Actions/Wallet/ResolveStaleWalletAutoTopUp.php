<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Jobs\Wallet\ProcessWalletStripeEvent;
use App\Jobs\Wallet\TopUpWalletAutomatically;
use App\Models\Wallet;
use Laravel\Cashier\Cashier;
use Stripe\ErrorObject;
use Stripe\Event as StripeEvent;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;
use Stripe\Exception\RateLimitException;
use Stripe\PaymentIntent;

class ResolveStaleWalletAutoTopUp
{
    public const int STALE_AFTER_MINUTES = 60;

    /** Stripe forgets an idempotency key after 24 hours; past that, asking again could charge twice, so the attempt fails. */
    public const int RESEND_WITHIN_HOURS = 23;

    public function __construct(private FailWalletAutoTopUp $failAutoTopUp) {}

    public function execute(Wallet $wallet): void
    {
        if (blank($wallet->auto_top_up_pending_at) || $wallet->auto_top_up_pending_at->isAfter(now()->subMinutes(self::STALE_AFTER_MINUTES))) {
            return;
        }

        if (blank($wallet->auto_top_up_pending_payment_intent_id) && ! $wallet->account->hasSubscription()) {
            $wallet->update(Wallet::NO_PENDING_AUTO_TOP_UP);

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
            ProcessWalletStripeEvent::dispatchSync(StripeEvent::TYPE_PAYMENT_INTENT_SUCCEEDED, $paymentIntent->toArray());

            $this->clearPending($wallet, $paymentIntentId);

            return;
        }

        if (collect(TopUpWalletAutomatically::STATUSES_NEEDING_CUSTOMER)->contains($paymentIntent->status)) {
            $this->failAutoTopUp->execute($wallet, $paymentIntentId);
        }
    }

    private function clearPendingIfMissing(Wallet $wallet, string $paymentIntentId, InvalidRequestException $exception): void
    {
        if ($exception instanceof RateLimitException || $exception->getStripeCode() !== ErrorObject::CODE_RESOURCE_MISSING) {
            return;
        }

        $this->clearPending($wallet, $paymentIntentId);
    }

    private function clearPending(Wallet $wallet, string $paymentIntentId): void
    {
        Wallet::query()
            ->whereKey($wallet->id)
            ->where('auto_top_up_pending_payment_intent_id', $paymentIntentId)
            ->update(Wallet::NO_PENDING_AUTO_TOP_UP);
    }
}
