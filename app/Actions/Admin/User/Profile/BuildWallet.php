<?php

declare(strict_types=1);

namespace App\Actions\Admin\User\Profile;

use App\Actions\Wallet\ListWalletTransactions;
use App\Actions\Wallet\VerifyWalletLedger;
use App\Enums\Billing\Currency;
use App\Models\Account;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\Micros;
use Illuminate\Support\Number;

class BuildWallet
{
    private const int TRANSACTIONS = 20;

    /**
     * @return array{balance_micros: int, balance: string, auto_top_up: array{enabled: bool, threshold: string|null, amount: string|null, monthly_limit: string|null, failed_at: string|null}, ledger_mismatch: array{ledger_sum: string, difference: string, failed: list<string>}|null, transactions: list<array{id: string, type: string, operation: string|null, quantity: int, amount: string, balance_after: string, reason: string|null, charged: string|null, actor: string|null, created_at: string}>}
     */
    public static function execute(Account $account): array
    {
        $wallet = $account->wallet;

        return [
            'balance_micros' => $wallet->balance_micros,
            'balance' => Micros::format($wallet->balance_micros),
            'auto_top_up' => [
                'enabled' => $wallet->auto_top_up_enabled,
                'threshold' => Micros::formatOrNull($wallet->auto_top_up_threshold_micros),
                'amount' => Micros::formatOrNull($wallet->auto_top_up_amount_micros),
                'monthly_limit' => Micros::formatOrNull($wallet->auto_top_up_monthly_limit_micros),
                'failed_at' => $wallet->auto_top_up_failed_at?->toIso8601String(),
            ],
            'ledger_mismatch' => self::ledgerMismatch($wallet),
            'transactions' => self::transactions($account),
        ];
    }

    /**
     * @return array{ledger_sum: string, difference: string, failed: list<string>}|null
     */
    private static function ledgerMismatch(Wallet $wallet): ?array
    {
        if (! $wallet->exists) {
            return null;
        }

        $failed = app(VerifyWalletLedger::class)->failedChecks($wallet);

        if (blank($failed)) {
            return null;
        }

        $ledgerSum = (int) $wallet->transactions()->sum('amount_micros');

        return [
            'ledger_sum' => Micros::format($ledgerSum),
            'difference' => Micros::format($wallet->balance_micros - $ledgerSum),
            'failed' => $failed,
        ];
    }

    /**
     * @return list<array{id: string, type: string, operation: string|null, quantity: int, amount: string, balance_after: string, reason: string|null, charged: string|null, actor: string|null, created_at: string}>
     */
    private static function transactions(Account $account): array
    {
        return ListWalletTransactions::latest($account, self::TRANSACTIONS)
            ->load('actor')
            ->map(fn (WalletTransaction $transaction): array => [
                'id' => $transaction->id,
                'type' => $transaction->type->value,
                'operation' => $transaction->operation?->value,
                'quantity' => $transaction->quantity,
                'amount' => Micros::format($transaction->amount_micros),
                'balance_after' => Micros::format($transaction->balance_after_micros),
                'reason' => data_get($transaction->meta, 'reason'),
                'charged' => self::chargedInReais($transaction),
                'actor' => $transaction->actor?->name,
                'created_at' => $transaction->created_at->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    private static function chargedInReais(WalletTransaction $transaction): ?string
    {
        if (data_get($transaction->meta, 'charge.currency') !== Currency::Brl->value) {
            return null;
        }

        $amount = Number::currency(data_get($transaction->meta, 'charge.amount') / 100, 'BRL', 'en');
        $rate = data_get($transaction->meta, 'charge.rate');

        return "Paid {$amount} at R\${$rate} per dollar";
    }
}
