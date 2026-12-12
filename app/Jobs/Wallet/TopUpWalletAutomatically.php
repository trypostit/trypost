<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Actions\Wallet\FailWalletAutoTopUp;
use App\Enums\Wallet\TransactionType;
use App\Mail\WalletAutoTopUpLimitReached;
use App\Models\Wallet;
use App\Support\Wallet\TopUpPayment;
use App\Support\Wallet\UsdBrlRate;
use App\Support\Wallet\WalletBilling;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Cashier\Cashier;
use Stripe\ErrorObject;
use Stripe\Exception\CardException;
use Stripe\Exception\InvalidRequestException;
use Stripe\Exception\RateLimitException;
use Stripe\PaymentIntent;

class TopUpWalletAutomatically implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    private const array LOST_CARD_PARAMS = ['payment_method', 'customer'];

    public const array STATUSES_NEEDING_CUSTOMER = [
        PaymentIntent::STATUS_REQUIRES_ACTION,
        PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD,
        PaymentIntent::STATUS_CANCELED,
    ];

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

    public static function isDue(Wallet $wallet): bool
    {
        if (! $wallet->isAutoTopUpArmed() || filled($wallet->auto_top_up_pending_at)) {
            return false;
        }

        if ($wallet->balance_micros >= (int) $wallet->auto_top_up_threshold_micros) {
            return false;
        }

        return $wallet->account->hasSubscription();
    }

    public function handle(FailWalletAutoTopUp $failAutoTopUp): void
    {
        if (! WalletBilling::isEnabled()) {
            return;
        }

        $reservedWallet = $this->reserveAttempt();

        if (blank($reservedWallet)) {
            return;
        }

        $this->pay($reservedWallet, $failAutoTopUp);
    }

    /**
     * The attempt is the moment it was reserved, with its amount, its card and
     * what it charges (in reais, at the rate of that moment): a retry of this
     * job, or of a reservation left over an hour, sends the same request under
     * the same Stripe idempotency key, so Stripe answers with the payment it
     * already made instead of charging the card twice. The rate is asked of Stripe before the wallet is
     * locked, so a slow Stripe never holds up the wallet's charges.
     */
    private function reserveAttempt(): ?Wallet
    {
        $limitReached = false;
        $usdBrlRate = $this->rateForReservation();

        $reservedWallet = DB::transaction(function () use (&$limitReached, $usdBrlRate): ?Wallet {
            $wallet = Wallet::query()->lockForUpdate()->find($this->wallet->id);

            if (blank($wallet) || filled($wallet->auto_top_up_pending_payment_intent_id)) {
                return null;
            }

            if (self::isReservedWithoutPayment($wallet)) {
                $wallet->update(Wallet::NO_PENDING_AUTO_TOP_UP);
            }

            if (filled($wallet->auto_top_up_pending_at)) {
                return $this->resumeAttempt($wallet);
            }

            if (! self::isDue($wallet)) {
                return null;
            }

            if ($wallet->autoTopUpWouldExceedMonthlyLimit()) {
                $limitReached = true;

                return null;
            }

            $wallet->update([
                'auto_top_up_pending_at' => now()->startOfSecond(),
                'auto_top_up_pending_amount_micros' => $wallet->auto_top_up_amount_micros,
                'auto_top_up_pending_payment' => [
                    ...TopUpPayment::quote($wallet->auto_top_up_amount_micros, $wallet->autoTopUpCurrency(), $usdBrlRate)->toArray(),
                    'payment_method' => $wallet->auto_top_up_payment_method_id,
                ],
            ]);

            return $wallet;
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);

        if ($limitReached) {
            $this->notifyLimitReached();
        }

        return $reservedWallet;
    }

    private function rateForReservation(): ?float
    {
        $wallet = $this->wallet->fresh();

        if (blank($wallet) || filled($wallet->auto_top_up_pending_payment) || ! $wallet->account->hasSubscription()) {
            return null;
        }

        return UsdBrlRate::for($wallet->autoTopUpCurrency());
    }

    private static function isReservedWithoutPayment(Wallet $wallet): bool
    {
        return filled($wallet->auto_top_up_pending_at) && blank($wallet->auto_top_up_pending_payment);
    }

    private function resumeAttempt(Wallet $wallet): ?Wallet
    {
        if ($wallet->isAutoTopUpArmed() && $wallet->account->hasSubscription()) {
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
                'payment_method' => data_get($wallet->auto_top_up_pending_payment, 'payment_method'),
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

        if (collect(self::STATUSES_NEEDING_CUSTOMER)->contains($paymentIntent->status)) {
            $failAutoTopUp->execute($wallet, $paymentIntent->id);
        }
    }

    /**
     * Only a card or customer Stripe no longer has is final; any other refusal,
     * a rate limit above all, is retried and then left to the stale check.
     */
    private static function isLostCard(InvalidRequestException $exception): bool
    {
        if ($exception instanceof RateLimitException || $exception->getStripeCode() !== ErrorObject::CODE_RESOURCE_MISSING) {
            return false;
        }

        return collect(self::LOST_CARD_PARAMS)->contains($exception->getStripeParam());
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
        DB::transaction(function () use ($wallet, $attemptStartedAt, $paymentIntentId): void {
            $locked = Wallet::query()->lockForUpdate()->findOrFail($wallet->id);

            if ($locked->auto_top_up_pending_at?->getTimestamp() !== $attemptStartedAt || filled($locked->auto_top_up_pending_payment_intent_id)) {
                return;
            }

            if ($locked->transactions()->where('stripe_payment_intent_id', $paymentIntentId)->exists()) {
                $locked->update(Wallet::NO_PENDING_AUTO_TOP_UP);

                return;
            }

            $locked->update(['auto_top_up_pending_payment_intent_id' => $paymentIntentId]);
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);
    }

    private function notifyLimitReached(): void
    {
        $wallet = $this->wallet->fresh();
        $owner = $wallet?->account->owner;

        if (blank($owner)) {
            return;
        }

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
