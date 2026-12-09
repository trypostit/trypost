<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\WalletTransactionType;
use App\Models\Account;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletBilling;
use Illuminate\Support\Facades\DB;

class DebitWalletRefund
{
    public function __construct(private RecordWalletEntry $recordEntry) {}

    /**
     * Stripe reports a charge's refunds as the running total, so the debit is
     * what that total adds to what this payment already took back: events
     * that repeat or arrive out of order debit nothing.
     */
    public function execute(Account $account, string $paymentIntentId, int $refundedCents): ?WalletTransaction
    {
        $walletId = $account->walletOrCreate()->id;

        return DB::transaction(function () use ($walletId, $paymentIntentId, $refundedCents): ?WalletTransaction {
            $wallet = Wallet::query()->lockForUpdate()->findOrFail($walletId);

            $alreadyDebited = -1 * (int) $wallet->transactions()
                ->where('type', WalletTransactionType::Adjustment)
                ->where('meta->refunded_payment_intent_id', $paymentIntentId)
                ->sum('amount_micros');

            $debit = Micros::fromCents($refundedCents) - $alreadyDebited;

            if ($debit <= 0) {
                return null;
            }

            return $this->recordEntry->execute($wallet, WalletTransactionType::Adjustment, -$debit, [
                'idempotency_key' => "wallet-refund:{$paymentIntentId}:{$refundedCents}",
                'meta' => ['refunded_payment_intent_id' => $paymentIntentId],
            ]);
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);
    }

    public function forLostDispute(Account $account, string $paymentIntentId, string $disputeId, int $disputedCents): ?WalletTransaction
    {
        $walletId = $account->walletOrCreate()->id;
        $key = "wallet-dispute:{$disputeId}";

        return DB::transaction(function () use ($walletId, $paymentIntentId, $disputedCents, $key): ?WalletTransaction {
            $wallet = Wallet::query()->lockForUpdate()->findOrFail($walletId);

            if ($wallet->transactions()->where('idempotency_key', $key)->exists()) {
                return null;
            }

            return $this->recordEntry->execute($wallet, WalletTransactionType::Adjustment, -Micros::fromCents($disputedCents), [
                'idempotency_key' => $key,
                'meta' => ['disputed_payment_intent_id' => $paymentIntentId],
            ]);
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);
    }
}
