<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\TransactionType;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use LogicException;

class RecordWalletEntry
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function execute(Wallet $wallet, TransactionType $type, int $amountMicros, array $attributes = []): WalletTransaction
    {
        $transaction = $this->write($wallet, $type, $amountMicros, $attributes);

        if ($amountMicros < 0) {
            CheckWalletBalance::dispatch($wallet)->afterCommit();
        }

        return $transaction;
    }

    /**
     * A debit that is not usage never starts an automatic top-up: money taken
     * back through Stripe or by an admin is not charged again to the card.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function withoutAutoTopUp(Wallet $wallet, TransactionType $type, int $amountMicros, array $attributes = []): WalletTransaction
    {
        return $this->write($wallet, $type, $amountMicros, $attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function write(Wallet $wallet, TransactionType $type, int $amountMicros, array $attributes): WalletTransaction
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Wallet entries are recorded inside a transaction holding the wallet lock.');
        }

        $balanceAfterMicros = $wallet->balance_micros + $amountMicros;

        $transaction = $wallet->transactions()->create([
            ...$attributes,
            'type' => $type,
            'amount_micros' => $amountMicros,
            'balance_after_micros' => $balanceAfterMicros,
        ]);

        $wallet->fill(['balance_micros' => $balanceAfterMicros]);

        if ($this->rearmsLowBalanceWarning($wallet, $type, $amountMicros)) {
            $wallet->fill(['low_balance_notified_at' => null]);
        }

        $wallet->save();

        return $transaction;
    }

    private function rearmsLowBalanceWarning(Wallet $wallet, TransactionType $type, int $amountMicros): bool
    {
        if ($amountMicros <= 0) {
            return false;
        }

        return match ($type) {
            TransactionType::TopUp, TransactionType::AutoTopUp => true,
            TransactionType::Adjustment => ! $wallet->isBelowLowBalance(),
            TransactionType::Charge, TransactionType::Refund => false,
        };
    }
}
