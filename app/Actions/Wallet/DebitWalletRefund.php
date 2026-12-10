<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\WalletTransactionType;
use App\Models\Account;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\ChargeKey;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletBilling;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DebitWalletRefund
{
    private const string REFUNDED = 'refunded_payment_intent_id';

    private const string DISPUTED = 'disputed_payment_intent_id';

    public function __construct(private RecordWalletEntry $recordEntry) {}

    /**
     * Stripe reports a charge's refunds as the running total, so the debit is
     * what that total adds to what this payment already took back: events
     * that repeat or arrive out of order debit nothing.
     */
    public function execute(Account $account, string $paymentIntentId, int $refundedCents): ?WalletTransaction
    {
        return $this->underLock($account, function (Wallet $wallet) use ($paymentIntentId, $refundedCents): ?WalletTransaction {
            $wanted = Micros::fromCents($refundedCents) - $this->taken($wallet, $paymentIntentId, [self::REFUNDED]);
            $key = ChargeKey::forAttempt("wallet-refund:{$paymentIntentId}:{$refundedCents}", $this->restored($wallet, $paymentIntentId) + 1);

            return $this->debit($wallet, $paymentIntentId, $wanted, $key, self::REFUNDED);
        });
    }

    /**
     * A refund that failed or was canceled lowers the charge's running total
     * again, so the wallet gets back what its refunds took above that total.
     */
    public function restoreUndone(Account $account, string $paymentIntentId, string $refundId, int $refundedCents): ?WalletTransaction
    {
        $key = "wallet-refund-undone:{$refundId}";

        return $this->underLock($account, function (Wallet $wallet) use ($paymentIntentId, $refundedCents, $key): ?WalletTransaction {
            $excess = $this->taken($wallet, $paymentIntentId, [self::REFUNDED]) - Micros::fromCents($refundedCents);

            if ($excess <= 0 || $wallet->transactions()->where('idempotency_key', $key)->exists()) {
                return null;
            }

            return $this->recordEntry->execute($wallet, WalletTransactionType::Adjustment, $excess, [
                'idempotency_key' => $key,
                'meta' => [self::REFUNDED => $paymentIntentId],
            ]);
        });
    }

    public function forLostDispute(Account $account, string $paymentIntentId, string $disputeId, int $disputedCents): ?WalletTransaction
    {
        $key = "wallet-dispute:{$disputeId}";

        return $this->underLock($account, function (Wallet $wallet) use ($paymentIntentId, $disputedCents, $key): ?WalletTransaction {
            if ($wallet->transactions()->where('idempotency_key', $key)->exists()) {
                return null;
            }

            $wallet->forceFill(['auto_top_up_enabled' => false, 'auto_top_up_failed_at' => now()])->save();

            return $this->debit($wallet, $paymentIntentId, Micros::fromCents($disputedCents), $key, self::DISPUTED);
        });
    }

    /**
     * @param  Closure(Wallet): ?WalletTransaction  $callback
     */
    private function underLock(Account $account, Closure $callback): ?WalletTransaction
    {
        $walletId = $account->walletOrCreate()->id;

        return DB::transaction(
            fn (): ?WalletTransaction => $callback(Wallet::query()->lockForUpdate()->findOrFail($walletId)),
            attempts: WalletBilling::DEADLOCK_ATTEMPTS,
        );
    }

    private function debit(Wallet $wallet, string $paymentIntentId, int $wantedMicros, string $key, string $reason): ?WalletTransaction
    {
        $debit = min($wantedMicros, $this->left($wallet, $paymentIntentId, $wantedMicros));

        if ($debit <= 0) {
            return null;
        }

        return $this->recordEntry->withoutBalanceCheck($wallet, WalletTransactionType::Adjustment, -$debit, [
            'idempotency_key' => $key,
            'meta' => [$reason => $paymentIntentId],
        ]);
    }

    /**
     * What refunds and disputes may still take back: never more than the
     * top-up credited, once it is credited.
     */
    private function left(Wallet $wallet, string $paymentIntentId, int $wantedMicros): int
    {
        $credited = $wallet->transactions()->where('stripe_payment_intent_id', $paymentIntentId)->value('amount_micros');

        if ($credited === null) {
            return $wantedMicros;
        }

        return (int) $credited - $this->taken($wallet, $paymentIntentId, [self::REFUNDED, self::DISPUTED]);
    }

    private function restored(Wallet $wallet, string $paymentIntentId): int
    {
        return $wallet->transactions()
            ->where('type', WalletTransactionType::Adjustment)
            ->where('amount_micros', '>', 0)
            ->where('meta->'.self::REFUNDED, $paymentIntentId)
            ->count();
    }

    /**
     * @param  list<string>  $reasons
     */
    private function taken(Wallet $wallet, string $paymentIntentId, array $reasons): int
    {
        return -1 * (int) $wallet->transactions()
            ->where('type', WalletTransactionType::Adjustment)
            ->where(function (Builder $query) use ($reasons, $paymentIntentId): void {
                foreach ($reasons as $reason) {
                    $query->orWhere("meta->{$reason}", $paymentIntentId);
                }
            })
            ->sum('amount_micros');
    }
}
