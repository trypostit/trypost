<?php

declare(strict_types=1);

namespace App\Actions\Admin\User\Profile;

use App\Actions\Wallet\VerifyWalletLedger;
use App\Models\Account;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\Micros;

class BuildWallet
{
    private const int TRANSACTIONS_LIMIT = 20;

    /**
     * @return array{balance: string, auto_top_up: array{enabled: bool, threshold: string|null, amount: string|null, monthly_limit: string|null}, ledger_mismatch: array{ledger_sum: string, difference: string, failed_checks: list<string>}|null, transactions: list<array{id: string, type: string, operation: string|null, amount: string, balance_after: string, reason: string|null, actor: string|null, created_at: string}>}
     */
    public static function execute(Account $account): array
    {
        $wallet = $account->wallet;

        return [
            'balance' => Micros::format($wallet->balance_micros),
            'auto_top_up' => [
                'enabled' => $wallet->auto_top_up_enabled,
                'threshold' => Micros::formatOrNull($wallet->auto_top_up_threshold_micros),
                'amount' => Micros::formatOrNull($wallet->auto_top_up_amount_micros),
                'monthly_limit' => Micros::formatOrNull($wallet->auto_top_up_monthly_limit_micros),
            ],
            'ledger_mismatch' => self::ledgerMismatch($wallet),
            'transactions' => self::transactions($wallet),
        ];
    }

    /**
     * @return array{ledger_sum: string, difference: string, failed_checks: list<string>}|null
     */
    private static function ledgerMismatch(Wallet $wallet): ?array
    {
        $verifyWalletLedger = app(VerifyWalletLedger::class);
        $ledgerSum = $verifyWalletLedger->ledgerSum($wallet);

        if ($ledgerSum === $wallet->balance_micros) {
            return null;
        }

        return [
            'ledger_sum' => Micros::format($ledgerSum),
            'difference' => Micros::format($wallet->balance_micros - $ledgerSum),
            'failed_checks' => $verifyWalletLedger->failedChecks($wallet),
        ];
    }

    /**
     * @return list<array{id: string, type: string, operation: string|null, amount: string, balance_after: string, reason: string|null, actor: string|null, created_at: string}>
     */
    private static function transactions(Wallet $wallet): array
    {
        return $wallet->transactions()
            ->with('actor')
            ->latest()
            ->orderByDesc('id')
            ->limit(self::TRANSACTIONS_LIMIT)
            ->get()
            ->map(fn (WalletTransaction $transaction): array => [
                'id' => $transaction->id,
                'type' => $transaction->type->value,
                'operation' => $transaction->operation?->value,
                'amount' => Micros::format($transaction->amount_micros),
                'balance_after' => Micros::format($transaction->balance_after_micros),
                'reason' => data_get($transaction->meta, 'reason'),
                'actor' => $transaction->actor?->name,
                'created_at' => $transaction->created_at->toIso8601String(),
            ])
            ->all();
    }
}
