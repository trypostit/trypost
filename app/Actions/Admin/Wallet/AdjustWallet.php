<?php

declare(strict_types=1);

namespace App\Actions\Admin\Wallet;

use App\Actions\Admin\RecordAction;
use App\Actions\Wallet\RecordWalletEntry;
use App\Enums\Admin\ActionType;
use App\Enums\Wallet\TransactionType;
use App\Jobs\Analytics\QueueXFollowerReadsAfterCredit;
use App\Models\Account;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\WalletLock;

class AdjustWallet
{
    public function __construct(
        private readonly RecordWalletEntry $recordWalletEntry,
        private readonly RecordAction $recordAction,
    ) {}

    public function execute(User $admin, Account $account, int $amountMicros, string $reason, string $idempotencyKey): WalletTransaction
    {
        return WalletLock::run($account->wallet->id, function (Wallet $wallet) use ($admin, $amountMicros, $reason, $idempotencyKey): WalletTransaction {
            $existing = $wallet->transactions()->withIdempotencyKey($idempotencyKey)->first();

            if (filled($existing)) {
                return $existing;
            }

            $transaction = $this->recordWalletEntry->withoutAutoTopUp($wallet, TransactionType::Adjustment, $amountMicros, [
                'idempotency_key' => $idempotencyKey,
                'actor_id' => $admin->id,
                'meta' => ['reason' => $reason],
            ]);

            $this->recordAction->execute($admin, ActionType::AdjustWallet, $wallet, [
                'transaction_id' => $transaction->id,
                'amount_micros' => $amountMicros,
                'reason' => $reason,
            ]);

            if ($amountMicros > 0) {
                QueueXFollowerReadsAfterCredit::dispatch($wallet->account_id)->afterCommit();
            }

            return $transaction;
        });
    }
}
