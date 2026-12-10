<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\WalletTransactionType;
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
    public function execute(Wallet $wallet, WalletTransactionType $type, int $amountMicros, array $attributes = []): WalletTransaction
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
    public function withoutBalanceCheck(Wallet $wallet, WalletTransactionType $type, int $amountMicros, array $attributes = []): WalletTransaction
    {
        return $this->write($wallet, $type, $amountMicros, $attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function write(Wallet $wallet, WalletTransactionType $type, int $amountMicros, array $attributes): WalletTransaction
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Wallet entries are recorded inside a transaction holding the wallet lock.');
        }

        $balanceAfter = $wallet->balance_micros + $amountMicros;

        $transaction = $wallet->transactions()->create([
            ...$attributes,
            'type' => $type,
            'amount_micros' => $amountMicros,
            'balance_after_micros' => $balanceAfter,
        ]);

        $wallet->forceFill(['balance_micros' => $balanceAfter])->save();

        DB::afterCommit(fn () => ShowWalletStatus::forget($wallet->account_id));

        return $transaction;
    }
}
