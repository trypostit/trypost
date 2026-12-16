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
    public function execute(Wallet $wallet, ?int $refusedCostMicros = null): ?Wallet
    {
        $reservation = $this->reserve($wallet, $this->rateForReservation($wallet, $refusedCostMicros), $refusedCostMicros);

        if (filled($reservation->missingRateFor)) {
            $reservation = $this->reserve($wallet, ExchangeRate::fromDollars($reservation->missingRateFor), $refusedCostMicros);
        }

        return $reservation->wallet;
    }

    private function reserve(Wallet $wallet, ?float $exchangeRate, ?int $refusedCostMicros): AutoTopUpReservation
    {
        $reservation = WalletLock::run($wallet->id, fn (Wallet $locked): AutoTopUpReservation => $this->reserveLocked($locked, $exchangeRate, $refusedCostMicros));

        if ($reservation->limitReached) {
            $this->notifyLimitReached($wallet, $reservation->monthTotalMicros);
        }

        return $reservation;
    }

    private function reserveLocked(Wallet $wallet, ?float $exchangeRate, ?int $refusedCostMicros): AutoTopUpReservation
    {
        if (filled($wallet->auto_top_up_pending_payment_intent_id)) {
            return AutoTopUpReservation::nothing();
        }

        if (filled($wallet->auto_top_up_pending_at)) {
            return $this->resumeAttempt($wallet);
        }

        if (! $wallet->isAutoTopUpDue($refusedCostMicros)) {
            return AutoTopUpReservation::nothing();
        }

        $monthTotalOverLimit = $this->monthTotalOverLimit($wallet);

        if (filled($monthTotalOverLimit)) {
            return AutoTopUpReservation::monthlyLimitReached($monthTotalOverLimit);
        }

        try {
            $payment = TopUpPayment::quote($wallet->auto_top_up_amount_micros, $wallet->autoTopUpCurrency(), $exchangeRate, $wallet->auto_top_up_payment_method_id);
        } catch (ExchangeRateUnavailableException) {
            return AutoTopUpReservation::missingRate($wallet->autoTopUpCurrency());
        }

        $wallet->update([
            'auto_top_up_pending_at' => now()->startOfSecond(),
            'auto_top_up_pending_amount_micros' => $wallet->auto_top_up_amount_micros,
            'auto_top_up_pending_payment' => $payment->toArray(),
        ]);

        return AutoTopUpReservation::reserved($wallet);
    }

    private function rateForReservation(Wallet $wallet, ?int $refusedCostMicros): ?float
    {
        if (! $wallet->isAutoTopUpDue($refusedCostMicros)) {
            return null;
        }

        return ExchangeRate::fromDollars($wallet->autoTopUpCurrency());
    }

    private function resumeAttempt(Wallet $wallet): AutoTopUpReservation
    {
        if ($wallet->isAutoTopUpArmed() && $wallet->account->hasActiveSubscription()) {
            return AutoTopUpReservation::reserved($wallet);
        }

        $wallet->update(Wallet::NO_PENDING_AUTO_TOP_UP);

        return AutoTopUpReservation::nothing();
    }

    private function monthTotalOverLimit(Wallet $wallet): ?int
    {
        if (blank($wallet->auto_top_up_monthly_limit_micros)) {
            return null;
        }

        $monthTotalMicros = $wallet->autoTopUpMonthTotalMicros();

        if (! $wallet->autoTopUpExceedsMonthlyLimitAt($monthTotalMicros)) {
            return null;
        }

        return $monthTotalMicros;
    }

    private function notifyLimitReached(Wallet $wallet, int $monthTotalMicros): void
    {
        $owner = $wallet->account->owner;
        $month = now($owner->timezone)->format('Y-m');

        if (! Cache::add("wallet:auto-top-up-limit:{$wallet->id}:{$month}", true, now()->addDays(self::LIMIT_NOTICE_DAYS))) {
            return;
        }

        Mail::to($owner)->send(new WalletAutoTopUpLimitReached(
            $monthTotalMicros,
            (int) $wallet->auto_top_up_monthly_limit_micros,
            (int) $wallet->auto_top_up_amount_micros,
            $wallet->balance_micros,
        ));
    }
}
