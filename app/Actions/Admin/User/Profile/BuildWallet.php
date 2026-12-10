<?php

declare(strict_types=1);

namespace App\Actions\Admin\User\Profile;

use App\Actions\Wallet\ListWalletTransactions;
use App\Models\Account;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\Micros;

class BuildWallet
{
    private const int TRANSACTIONS = 20;

    /**
     * @return array{balance_micros: int, balance: string, auto_top_up: array{enabled: bool, threshold: string|null, amount: string|null, monthly_limit: string|null, failed_at: string|null}, ledger_mismatch: array{ledger_sum: string, difference: string}|null, transactions: list<array{id: string, type: string, operation: string|null, quantity: int, amount: string, balance_after: string, reason: string|null, actor: string|null, created_at: string}>}
     */
    public static function execute(Account $account): array
    {
        $wallet = $account->walletOrCreate();

        return [
            'balance_micros' => $wallet->balance_micros,
            'balance' => Micros::format($wallet->balance_micros),
            'auto_top_up' => [
                'enabled' => $wallet->auto_top_up_enabled,
                'threshold' => self::formatted($wallet->auto_top_up_threshold_micros),
                'amount' => self::formatted($wallet->auto_top_up_amount_micros),
                'monthly_limit' => self::formatted($wallet->auto_top_up_monthly_limit_micros),
                'failed_at' => $wallet->auto_top_up_failed_at?->toIso8601String(),
            ],
            'ledger_mismatch' => self::ledgerMismatch($wallet),
            'transactions' => self::transactions($account),
        ];
    }

    /**
     * @return array{ledger_sum: string, difference: string}|null
     */
    private static function ledgerMismatch(Wallet $wallet): ?array
    {
        $ledgerSum = (int) $wallet->transactions()->sum('amount_micros');

        if ($ledgerSum === $wallet->balance_micros) {
            return null;
        }

        return [
            'ledger_sum' => Micros::format($ledgerSum),
            'difference' => Micros::format($wallet->balance_micros - $ledgerSum),
        ];
    }

    /**
     * @return list<array{id: string, type: string, operation: string|null, quantity: int, amount: string, balance_after: string, reason: string|null, actor: string|null, created_at: string}>
     */
    private static function transactions(Account $account): array
    {
        return ListWalletTransactions::execute($account)
            ->getCollection()
            ->take(self::TRANSACTIONS)
            ->load('actor')
            ->map(fn (WalletTransaction $transaction): array => [
                'id' => $transaction->id,
                'type' => $transaction->type->value,
                'operation' => $transaction->operation?->value,
                'quantity' => $transaction->quantity,
                'amount' => Micros::format($transaction->amount_micros),
                'balance_after' => Micros::format($transaction->balance_after_micros),
                'reason' => data_get($transaction->meta, 'reason'),
                'actor' => $transaction->actor?->name,
                'created_at' => $transaction->created_at->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    private static function formatted(?int $micros): ?string
    {
        return transform($micros, fn (int $value): string => Micros::format($value));
    }
}
