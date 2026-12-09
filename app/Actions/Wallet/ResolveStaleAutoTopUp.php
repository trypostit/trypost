<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Jobs\Wallet\ProcessWalletStripeEvent;
use App\Jobs\Wallet\TopUpWalletAutomatically;
use App\Models\Wallet;
use Laravel\Cashier\Cashier;
use Stripe\Event as StripeEvent;
use Stripe\Exception\ApiErrorException;
use Stripe\PaymentIntent;

class ResolveStaleAutoTopUp
{
    public const int STALE_AFTER_MINUTES = 60;

    /** Stripe forgets an idempotency key after 24 hours; past that, asking again would charge again. */
    public const int RESEND_WITHIN_HOURS = 23;

    private const array DECLINED = [
        PaymentIntent::STATUS_CANCELED,
        PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD,
    ];

    public function __construct(private FailWalletAutoTopUp $failAutoTopUp) {}

    public function execute(Wallet $wallet): void
    {
        if (blank($wallet->auto_top_up_pending_at) || $wallet->auto_top_up_pending_at->isAfter(now()->subMinutes(self::STALE_AFTER_MINUTES))) {
            return;
        }

        if (blank($wallet->auto_top_up_pending_intent_id)) {
            $this->askAgain($wallet);

            return;
        }

        $this->settle($wallet, $wallet->auto_top_up_pending_intent_id);
    }

    private function askAgain(Wallet $wallet): void
    {
        if ($wallet->auto_top_up_pending_at->isAfter(now()->subHours(self::RESEND_WITHIN_HOURS))) {
            TopUpWalletAutomatically::dispatch($wallet);

            return;
        }

        Wallet::query()
            ->whereKey($wallet->id)
            ->whereNull('auto_top_up_pending_intent_id')
            ->where('auto_top_up_pending_at', $wallet->auto_top_up_pending_at)
            ->update(Wallet::NO_PENDING_AUTO_TOP_UP);
    }

    private function settle(Wallet $wallet, string $paymentIntentId): void
    {
        try {
            $intent = Cashier::stripe()->paymentIntents->retrieve($paymentIntentId);
        } catch (ApiErrorException) {
            return;
        }

        if ($intent->status === PaymentIntent::STATUS_SUCCEEDED) {
            ProcessWalletStripeEvent::dispatchSync(StripeEvent::TYPE_PAYMENT_INTENT_SUCCEEDED, $intent->toArray());

            Wallet::query()
                ->whereKey($wallet->id)
                ->where('auto_top_up_pending_intent_id', $paymentIntentId)
                ->update(Wallet::NO_PENDING_AUTO_TOP_UP);

            return;
        }

        if (collect(self::DECLINED)->contains($intent->status)) {
            $this->failAutoTopUp->execute($wallet, $paymentIntentId);
        }
    }
}
