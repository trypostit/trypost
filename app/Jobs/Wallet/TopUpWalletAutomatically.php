<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Actions\Wallet\FailWalletAutoTopUp;
use App\Dto\Wallet\AutoTopUpReservation;
use App\Dto\Wallet\TopUpPayment;
use App\Enums\Wallet\TransactionType;
use App\Exceptions\Wallet\ExchangeRateUnavailableException;
use App\Mail\WalletAutoTopUpLimitReached;
use App\Models\Wallet;
use App\Services\Wallet\ExchangeRate;
use App\Support\Billing\StripeApiError;
use App\Support\Wallet\WalletLock;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Laravel\Cashier\Cashier;
use Stripe\Exception\CardException;
use Stripe\Exception\InvalidRequestException;

class TopUpWalletAutomatically implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    private const array LOST_CARD_PARAMS = ['payment_method', 'customer'];

    private const int LIMIT_NOTICE_DAYS = 32;

    public int $tries = 3;

    public int $timeout = 30;

    public bool $deleteWhenMissingModels = true;

    public int $uniqueFor = 300;

    public function __construct(public Wallet $wallet)
    {
        $this->onQueue('wallet');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function uniqueId(): string
    {
        return (string) $this->wallet->id;
    }

    public function handle(FailWalletAutoTopUp $failAutoTopUp): void
    {
        $reservedWallet = $this->reserveAttempt();

        if (blank($reservedWallet)) {
            return;
        }

        $this->pay($reservedWallet, $failAutoTopUp);
    }

    /**
     * The reservation stores the exact request so a retry reuses the same
     * idempotency key; the rate is fetched before the lock.
     */
    private function reserveAttempt(): ?Wallet
    {
        $reservation = $this->reserve($this->rateForReservation());

        if (filled($reservation->missingRateFor)) {
            $reservation = $this->reserve(ExchangeRate::fromDollars($reservation->missingRateFor));
        }

        return $reservation->wallet;
    }

    private function reserve(?float $exchangeRate): AutoTopUpReservation
    {
        $reservation = WalletLock::run($this->wallet->id, fn (Wallet $wallet): AutoTopUpReservation => $this->reserveLocked($wallet, $exchangeRate));

        if ($reservation->limitReached) {
            $this->notifyLimitReached();
        }

        return $reservation;
    }

    private function reserveLocked(Wallet $wallet, ?float $exchangeRate): AutoTopUpReservation
    {
        if (filled($wallet->auto_top_up_pending_payment_intent_id)) {
            return new AutoTopUpReservation;
        }

        if (filled($wallet->auto_top_up_pending_at)) {
            return new AutoTopUpReservation(wallet: $this->resumeAttempt($wallet));
        }

        if (! $wallet->isAutoTopUpDue()) {
            return new AutoTopUpReservation;
        }

        if ($wallet->autoTopUpWouldExceedMonthlyLimit()) {
            return new AutoTopUpReservation(limitReached: true);
        }

        try {
            $payment = TopUpPayment::quote($wallet->auto_top_up_amount_micros, $wallet->autoTopUpCurrency(), $exchangeRate, $wallet->auto_top_up_payment_method_id);
        } catch (ExchangeRateUnavailableException) {
            return new AutoTopUpReservation(missingRateFor: $wallet->autoTopUpCurrency());
        }

        $wallet->update([
            'auto_top_up_pending_at' => now()->startOfSecond(),
            'auto_top_up_pending_amount_micros' => $wallet->auto_top_up_amount_micros,
            'auto_top_up_pending_payment' => $payment->toArray(),
        ]);

        return new AutoTopUpReservation(wallet: $wallet);
    }

    private function rateForReservation(): ?float
    {
        if (filled($this->wallet->auto_top_up_pending_payment) || ! $this->wallet->account->hasActiveSubscription()) {
            return null;
        }

        return ExchangeRate::fromDollars($this->wallet->autoTopUpCurrency());
    }

    private function resumeAttempt(Wallet $wallet): ?Wallet
    {
        if ($wallet->isAutoTopUpArmed() && $wallet->account->hasActiveSubscription()) {
            return $wallet;
        }

        $wallet->update(Wallet::NO_PENDING_AUTO_TOP_UP);

        return null;
    }

    private function pay(Wallet $wallet, FailWalletAutoTopUp $failAutoTopUp): void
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
            $this->failDeclined($wallet, $attemptStartedAt, data_get($exception->getError(), 'payment_intent.id'), $failAutoTopUp);

            return;
        } catch (InvalidRequestException $exception) {
            if (! self::isLostCard($exception)) {
                throw $exception;
            }

            $this->failDeclined($wallet, $attemptStartedAt, data_get($exception->getError(), 'payment_intent.id'), $failAutoTopUp);

            return;
        }

        $this->recordPayment($wallet, $attemptStartedAt, $paymentIntent->id);
        $failAutoTopUp->ifNeedsCustomer($wallet, $paymentIntent);
    }

    /**
     * Only a card or customer Stripe no longer has is final; any other refusal,
     * a rate limit above all, is retried and then left to the stale check.
     */
    private static function isLostCard(InvalidRequestException $exception): bool
    {
        return StripeApiError::isGone($exception) && collect(self::LOST_CARD_PARAMS)->contains($exception->getStripeParam());
    }

    private function failDeclined(Wallet $wallet, int $attemptStartedAt, ?string $paymentIntentId, FailWalletAutoTopUp $failAutoTopUp): void
    {
        if (blank($paymentIntentId)) {
            $failAutoTopUp->forAttempt($wallet, $attemptStartedAt);

            return;
        }

        $this->recordPayment($wallet, $attemptStartedAt, $paymentIntentId);
        $failAutoTopUp->execute($wallet, $paymentIntentId);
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

    private function notifyLimitReached(): void
    {
        $wallet = $this->wallet;
        $owner = $wallet->account->owner;
        $month = now($owner->timezone)->format('Y-m');

        if (! Cache::add("wallet:auto-top-up-limit:{$wallet->id}:{$month}", true, now()->addDays(self::LIMIT_NOTICE_DAYS))) {
            return;
        }

        Mail::to($owner)->send(new WalletAutoTopUpLimitReached(
            $wallet->autoTopUpMonthTotalMicros(),
            (int) $wallet->auto_top_up_monthly_limit_micros,
            (int) $wallet->auto_top_up_amount_micros,
            $wallet->balance_micros,
        ));
    }
}
