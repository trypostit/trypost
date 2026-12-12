<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Jobs\PostHog\TrackWalletAutoTopUpFailed;
use App\Mail\WalletAutoTopUpFailed;
use App\Models\Account;
use App\Models\Wallet;
use App\Services\PostHogService;
use App\Support\Wallet\WalletBilling;
use App\Support\Wallet\WalletStripeMetadata;
use Closure;
use Illuminate\Support\Facades\DB;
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
        $account = Account::query()->find(data_get($metadata, WalletStripeMetadata::ACCOUNT_ID));

        if (blank($account)) {
            return;
        }

        $this->execute($account->wallet, $paymentIntentId);
    }

    /** A decline Stripe answered without naming its payment ends the attempt that sent it. */
    public function forAttempt(Wallet $wallet, int $attemptStartedTimestamp): void
    {
        $this->fail($wallet, fn (Wallet $locked): bool => blank($locked->auto_top_up_pending_payment_intent_id)
            && $locked->auto_top_up_pending_at?->getTimestamp() === $attemptStartedTimestamp);
    }

    /**
     * @param  Closure(Wallet): bool  $isInFlight
     */
    private function fail(Wallet $wallet, Closure $isInFlight): void
    {
        $failed = DB::transaction(function () use ($wallet, $isInFlight): ?Wallet {
            $locked = Wallet::query()->lockForUpdate()->findOrFail($wallet->id);

            if (! $isInFlight($locked)) {
                return null;
            }

            $locked->update([
                'auto_top_up_enabled' => false,
                'auto_top_up_failed_at' => now(),
                ...Wallet::NO_PENDING_AUTO_TOP_UP,
            ]);

            return $locked;
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);

        if (blank($failed)) {
            return;
        }

        $owner = $failed->account->owner;

        if (filled($owner)) {
            Mail::to($owner)->send(new WalletAutoTopUpFailed($failed->balance_micros));
        }

        rescue(function () use ($failed): void {
            TrackWalletAutoTopUpFailed::dispatchIf(PostHogService::isEnabled(), (string) $failed->account_id);
        });
    }
}
