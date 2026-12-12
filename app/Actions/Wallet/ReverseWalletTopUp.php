<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\TransactionType;
use App\Models\Account;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\ChargeKey;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletBilling;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ReverseWalletTopUp
{
    private const string REFUNDED = WalletTransaction::REFUNDED_PAYMENT_INTENT;

    private const string DISPUTED = WalletTransaction::DISPUTED_PAYMENT_INTENT;

    public function __construct(private RecordWalletEntry $recordWalletEntry) {}

    /**
     * Stripe reports a charge's refunds as the running total, so the debit is
     * what that total adds to what this payment already took back: events
     * that repeat or arrive out of order debit nothing.
     */
    public function forCardRefund(Account $account, string $paymentIntentId, int $topUpMicros, int $refundedCents): ?WalletTransaction
    {
        return $this->underLock($account, function (Wallet $wallet) use ($paymentIntentId, $topUpMicros, $refundedCents): ?WalletTransaction {
            $wanted = Micros::fromCents($refundedCents) - $this->takenBackMicros($wallet, $paymentIntentId, [self::REFUNDED]);
            $key = ChargeKey::forAttempt("card-refund:{$paymentIntentId}:{$refundedCents}", $this->restoredCount($wallet, $paymentIntentId) + 1);

            return $this->debit($wallet, $paymentIntentId, $topUpMicros, $wanted, $key, self::REFUNDED);
        });
    }

    /**
     * A refund that failed or was canceled lowers the charge's running total
     * again, so the wallet gets back what its refunds took above that total.
     */
    public function restoreUndoneCardRefund(Account $account, string $paymentIntentId, string $refundId, int $refundedCents): ?WalletTransaction
    {
        $key = "card-refund-undone:{$refundId}";

        return $this->underLock($account, function (Wallet $wallet) use ($paymentIntentId, $refundedCents, $key): ?WalletTransaction {
            $excess = $this->takenBackMicros($wallet, $paymentIntentId, [self::REFUNDED]) - Micros::fromCents($refundedCents);

            if ($excess <= 0 || $wallet->transactions()->where('idempotency_key', $key)->exists()) {
                return null;
            }

            return $this->recordWalletEntry->execute($wallet, TransactionType::Adjustment, $excess, [
                'idempotency_key' => $key,
                'meta' => [self::REFUNDED => $paymentIntentId],
            ]);
        });
    }

    public function forLostDispute(Account $account, string $paymentIntentId, string $disputeId, int $topUpMicros, int $disputedCents): ?WalletTransaction
    {
        $key = "card-dispute:{$disputeId}";

        return $this->underLock($account, function (Wallet $wallet) use ($paymentIntentId, $topUpMicros, $disputedCents, $key): ?WalletTransaction {
            if ($wallet->transactions()->where('idempotency_key', $key)->exists()) {
                return null;
            }

            $wallet->update(['auto_top_up_enabled' => false, 'auto_top_up_failed_at' => now()]);

            return $this->debit($wallet, $paymentIntentId, $topUpMicros, Micros::fromCents($disputedCents), $key, self::DISPUTED);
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

    private function debit(Wallet $wallet, string $paymentIntentId, int $topUpMicros, int $wantedMicros, string $key, string $reason): ?WalletTransaction
    {
        $debit = min($wantedMicros, $topUpMicros - $this->takenBackMicros($wallet, $paymentIntentId, [self::REFUNDED, self::DISPUTED]));

        if ($debit <= 0) {
            return null;
        }

        return $this->recordWalletEntry->withoutAutoTopUp($wallet, TransactionType::Adjustment, -$debit, [
            'idempotency_key' => $key,
            'meta' => [$reason => $paymentIntentId],
        ]);
    }

    private function restoredCount(Wallet $wallet, string $paymentIntentId): int
    {
        return $wallet->transactions()
            ->where('type', TransactionType::Adjustment)
            ->where('amount_micros', '>', 0)
            ->where('meta->'.self::REFUNDED, $paymentIntentId)
            ->count();
    }

    /**
     * @param  list<string>  $reasons
     */
    private function takenBackMicros(Wallet $wallet, string $paymentIntentId, array $reasons): int
    {
        return -1 * (int) $wallet->transactions()
            ->where('type', TransactionType::Adjustment)
            ->where(function (Builder $query) use ($reasons, $paymentIntentId): void {
                foreach ($reasons as $reason) {
                    $query->orWhere("meta->{$reason}", $paymentIntentId);
                }
            })
            ->sum('amount_micros');
    }
}
