<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\TransactionType;
use App\Models\Account;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletBilling;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ReverseWalletTopUp
{
    private const string REFUNDED_PAYMENT_INTENT_ID = 'refunded_payment_intent_id';

    private const string DISPUTED_PAYMENT_INTENT_ID = 'disputed_payment_intent_id';

    public function __construct(private RecordWalletEntry $recordWalletEntry) {}

    /**
     * Stripe reports a charge's refunds as the running total, so the debit is
     * what that total adds to what this payment already took back: events
     * that repeat or arrive out of order debit nothing.
     */
    public function forCardRefund(Account $account, string $paymentIntentId, int $topUpMicros, int $refundedTopUpCents): ?WalletTransaction
    {
        return $this->underLock($account, function (Wallet $wallet) use ($paymentIntentId, $topUpMicros, $refundedTopUpCents): ?WalletTransaction {
            $wantedMicros = Micros::fromCents($refundedTopUpCents) - $this->takenBackMicros($wallet, $paymentIntentId, [self::REFUNDED_PAYMENT_INTENT_ID]);
            $key = "card-refund:{$paymentIntentId}:{$refundedTopUpCents}";
            $attempt = $this->restoredCount($wallet, $paymentIntentId) + 1;

            return $this->debit($wallet, $paymentIntentId, $topUpMicros, $wantedMicros, $key, $attempt, self::REFUNDED_PAYMENT_INTENT_ID);
        });
    }

    /**
     * A refund that failed or was canceled lowers the charge's running total
     * again, so the wallet gets back what its refunds took above that total.
     */
    public function restoreUndoneCardRefund(Account $account, string $paymentIntentId, string $refundId, int $refundedTopUpCents): ?WalletTransaction
    {
        $key = "card-refund-undone:{$refundId}";

        return $this->underLock($account, function (Wallet $wallet) use ($paymentIntentId, $refundedTopUpCents, $key): ?WalletTransaction {
            $excessMicros = $this->takenBackMicros($wallet, $paymentIntentId, [self::REFUNDED_PAYMENT_INTENT_ID]) - Micros::fromCents($refundedTopUpCents);

            if ($excessMicros <= 0 || $wallet->transactions()->where('idempotency_key', $key)->exists()) {
                return null;
            }

            return $this->recordWalletEntry->execute($wallet, TransactionType::Adjustment, $excessMicros, [
                'idempotency_key' => $key,
                'meta' => [self::REFUNDED_PAYMENT_INTENT_ID => $paymentIntentId],
            ]);
        });
    }

    public function forLostDispute(Account $account, string $paymentIntentId, string $disputeId, int $topUpMicros, int $disputedTopUpCents): ?WalletTransaction
    {
        $key = "card-dispute:{$disputeId}";

        return $this->underLock($account, function (Wallet $wallet) use ($paymentIntentId, $topUpMicros, $disputedTopUpCents, $key): ?WalletTransaction {
            if ($wallet->transactions()->where('idempotency_key', $key)->exists()) {
                return null;
            }

            $wallet->update(['auto_top_up_enabled' => false, 'auto_top_up_failed_at' => now()]);

            return $this->debit($wallet, $paymentIntentId, $topUpMicros, Micros::fromCents($disputedTopUpCents), $key, 1, self::DISPUTED_PAYMENT_INTENT_ID);
        });
    }

    /**
     * @param  Closure(Wallet): ?WalletTransaction  $callback
     */
    private function underLock(Account $account, Closure $callback): ?WalletTransaction
    {
        $walletId = $account->wallet->id;

        return DB::transaction(
            fn (): ?WalletTransaction => $callback(Wallet::query()->lockForUpdate()->findOrFail($walletId)),
            attempts: WalletBilling::DEADLOCK_ATTEMPTS,
        );
    }

    private function debit(Wallet $wallet, string $paymentIntentId, int $topUpMicros, int $wantedMicros, string $key, int $attempt, string $metaKey): ?WalletTransaction
    {
        $debitMicros = min($wantedMicros, $topUpMicros - $this->takenBackMicros($wallet, $paymentIntentId, [self::REFUNDED_PAYMENT_INTENT_ID, self::DISPUTED_PAYMENT_INTENT_ID]));

        if ($debitMicros <= 0) {
            return null;
        }

        return $this->recordWalletEntry->withoutAutoTopUp($wallet, TransactionType::Adjustment, -$debitMicros, [
            'idempotency_key' => $key,
            'attempt' => $attempt,
            'meta' => [$metaKey => $paymentIntentId],
        ]);
    }

    private function restoredCount(Wallet $wallet, string $paymentIntentId): int
    {
        return $wallet->transactions()
            ->where('type', TransactionType::Adjustment)
            ->where('amount_micros', '>', 0)
            ->where('meta->'.self::REFUNDED_PAYMENT_INTENT_ID, $paymentIntentId)
            ->count();
    }

    /**
     * @param  list<string>  $metaKeys
     */
    private function takenBackMicros(Wallet $wallet, string $paymentIntentId, array $metaKeys): int
    {
        return -1 * (int) $wallet->transactions()
            ->where('type', TransactionType::Adjustment)
            ->where(function (Builder $query) use ($metaKeys, $paymentIntentId): void {
                foreach ($metaKeys as $metaKey) {
                    $query->orWhere("meta->{$metaKey}", $paymentIntentId);
                }
            })
            ->sum('amount_micros');
    }
}
