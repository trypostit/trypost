<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Jobs\PostHog\TrackWalletAutoTopUpFailed;
use App\Mail\WalletAutoTopUpFailed;
use App\Models\Wallet;
use App\Services\PostHogService;
use App\Support\Wallet\WalletLock;
use App\Support\Wallet\WalletStripeMetadata;
use Closure;
use Illuminate\Support\Facades\Mail;
use Stripe\PaymentIntent;

class FailWalletAutoTopUp
{
    private const array STATUSES_NEEDING_CUSTOMER = [
        PaymentIntent::STATUS_REQUIRES_ACTION,
        PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD,
        PaymentIntent::STATUS_CANCELED,
    ];

    public function ifNeedsCustomer(Wallet $wallet, PaymentIntent $paymentIntent): void
    {
        if (collect(self::STATUSES_NEEDING_CUSTOMER)->contains($paymentIntent->status)) {
            $this->execute($wallet, $paymentIntent->id);
        }
    }

    /** The decline reaches us twice (the request and its webhook); only the payment still in flight is acted on. */
    public function execute(Wallet $wallet, string $paymentIntentId): void
    {
        $this->fail($wallet, fn (Wallet $locked): bool => $locked->auto_top_up_pending_payment_intent_id === $paymentIntentId);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function forStripeEvent(array $metadata, string $paymentIntentId): void
    {
        $wallet = WalletStripeMetadata::wallet($metadata);

        if (blank($wallet)) {
            return;
        }

        $this->execute($wallet, $paymentIntentId);
    }

    /** A decline Stripe answered without naming its payment ends the attempt that sent it. */
    public function forAttempt(Wallet $wallet, int $attemptStartedTimestamp): void
    {
        $this->fail($wallet, fn (Wallet $locked): bool => blank($locked->auto_top_up_pending_payment_intent_id)
            && $locked->auto_top_up_pending_at?->getTimestamp() === $attemptStartedTimestamp);
    }

    public function turnOff(Wallet $wallet): void
    {
        $wallet->update(['auto_top_up_enabled' => false, 'auto_top_up_failed_at' => now()]);
    }

    /**
     * @param  Closure(Wallet): bool  $isInFlight
     */
    private function fail(Wallet $wallet, Closure $isInFlight): void
    {
        $failed = WalletLock::run($wallet->id, function (Wallet $locked) use ($isInFlight): ?Wallet {
            if (! $isInFlight($locked)) {
                return null;
            }

            $locked->fill(Wallet::NO_PENDING_AUTO_TOP_UP);
            $this->turnOff($locked);

            return $locked;
        });

        if (blank($failed)) {
            return;
        }

        Mail::to($failed->account->owner)->send(new WalletAutoTopUpFailed($failed->balance_micros));

        rescue(function () use ($failed): void {
            TrackWalletAutoTopUpFailed::dispatchIf(PostHogService::isEnabled(), (string) $failed->account_id);
        });
    }
}
