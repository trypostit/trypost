<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Dto\Wallet\AutoTopUpReservation;
use App\Dto\Wallet\TopUpPayment;
use App\Exceptions\Wallet\ExchangeRateUnavailableException;
use App\Mail\WalletAutoTopUpLimitReached;
use App\Models\Wallet;
use App\Services\Wallet\ExchangeRate;
use App\Support\Wallet\WalletLock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class ReserveWalletAutoTopUp
{
    private const int LIMIT_NOTICE_DAYS = 32;

    /**
     * The reservation stores the exact request so a retry reuses the same
     * idempotency key; the rate is fetched before the lock.
     */
    public function execute(Wallet $wallet): ?Wallet
    {
        $reservation = $this->reserve($wallet, $this->rateForReservation($wallet));

        if (filled($reservation->missingRateFor)) {
            $reservation = $this->reserve($wallet, ExchangeRate::fromDollars($reservation->missingRateFor));
        }

        return $reservation->wallet;
    }

    private function reserve(Wallet $wallet, ?float $exchangeRate): AutoTopUpReservation
    {
        $reservation = WalletLock::run($wallet->id, fn (Wallet $locked): AutoTopUpReservation => $this->reserveLocked($locked, $exchangeRate));

        if ($reservation->limitReached) {
            $this->notifyLimitReached($wallet);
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

    private function rateForReservation(Wallet $wallet): ?float
    {
        if (filled($wallet->auto_top_up_pending_payment)) {
            return null;
        }

        if (! $wallet->isAutoTopUpDue()) {
            return null;
        }

        if (! $wallet->account->hasActiveSubscription()) {
            return null;
        }

        return ExchangeRate::fromDollars($wallet->autoTopUpCurrency());
    }

    private function resumeAttempt(Wallet $wallet): ?Wallet
    {
        if ($wallet->isAutoTopUpArmed() && $wallet->account->hasActiveSubscription()) {
            return $wallet;
        }

        $wallet->update(Wallet::NO_PENDING_AUTO_TOP_UP);

        return null;
    }

    private function notifyLimitReached(Wallet $wallet): void
    {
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
