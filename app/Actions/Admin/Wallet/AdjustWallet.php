<?php

declare(strict_types=1);

namespace App\Actions\Admin\Wallet;

use App\Actions\Admin\RecordAction;
use App\Actions\Wallet\RecordWalletEntry;
use App\Enums\Admin\ActionType;
use App\Enums\Wallet\WalletTransactionType;
use App\Models\Account;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\WalletBilling;
use Illuminate\Support\Facades\DB;

class AdjustWallet
{
    public function __construct(
        private readonly RecordWalletEntry $recordEntry,
        private readonly RecordAction $recordAction,
    ) {}

    public function execute(User $admin, Account $account, int $amountMicros, string $reason, string $idempotencyKey): WalletTransaction
    {
        $walletId = $account->walletOrCreate()->id;

        return DB::transaction(function () use ($admin, $walletId, $amountMicros, $reason, $idempotencyKey): WalletTransaction {
            $wallet = Wallet::query()->lockForUpdate()->findOrFail($walletId);

            $key = "admin-adjustment:{$idempotencyKey}";
            $existing = $wallet->transactions()->where('idempotency_key', $key)->first();

            if (filled($existing)) {
                return $existing;
            }

            $transaction = $this->recordEntry->withoutBalanceCheck($wallet, WalletTransactionType::Adjustment, $amountMicros, [
                'idempotency_key' => $key,
                'actor_id' => $admin->id,
                'meta' => ['reason' => $reason],
            ]);

            $this->recordAction->execute($admin, ActionType::WalletAdjusted, $wallet, [
                'transaction_id' => $transaction->id,
                'amount_micros' => $amountMicros,
                'reason' => $reason,
            ]);

            return $transaction;
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);
    }
}
