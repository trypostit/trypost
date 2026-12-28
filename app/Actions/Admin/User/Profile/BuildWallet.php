<?php

declare(strict_types=1);

namespace App\Actions\Admin\User\Profile;

use App\Actions\Wallet\VerifyWalletLedger;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Models\Account;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletBilling;
use App\Support\Wallet\WalletLock;
use Illuminate\Support\Arr;

class BuildWallet
{
    private const int TRANSACTIONS_LIMIT = 20;

    private const array LEDGER_CHECK_LABELS = [
        VerifyWalletLedger::SUM => 'the balance is the sum of the ledger',
        VerifyWalletLedger::CHAIN => 'each row starts from the balance before it',
        VerifyWalletLedger::REFUNDS => 'refunds stay within their charges',
    ];

    /**
     * @return array{balance: string, auto_top_up: string, ledger_mismatch: array{ledger_sum: string|null, difference: string|null, failed_checks: string}|null, transactions: list<array{id: string, label: string, amount: string, balance_after: string, reason: string|null, actor: string|null, created_at: string}>}|null
     */
    public static function execute(Account $account): ?array
    {
        if (! WalletBilling::isEnabled()) {
            return null;
        }

        return WalletLock::run($account->wallet->id, fn (Wallet $wallet): array => [
            'balance' => Micros::format($wallet->balance_micros),
            'auto_top_up' => self::autoTopUp($wallet),
            'ledger_mismatch' => self::ledgerMismatch($wallet),
            'transactions' => self::transactions($wallet),
        ]);
    }

    private static function autoTopUp(Wallet $wallet): string
    {
        if (! $wallet->auto_top_up_enabled) {
            return 'Off';
        }

        $amount = Micros::format((int) $wallet->auto_top_up_amount_micros);
        $threshold = Micros::format((int) $wallet->auto_top_up_threshold_micros);

        if (blank($wallet->auto_top_up_monthly_limit_micros)) {
            return "Adds {$amount} below {$threshold}, no monthly limit";
        }

        $limit = Micros::format($wallet->auto_top_up_monthly_limit_micros);

        return "Adds {$amount} below {$threshold}, up to {$limit} a month";
    }

    /**
     * @return array{ledger_sum: string|null, difference: string|null, failed_checks: string}|null
     */
    private static function ledgerMismatch(Wallet $wallet): ?array
    {
        $verifyLedger = app(VerifyWalletLedger::class);
        $rows = $verifyLedger->ledgerRows($wallet);
        $failedChecks = $verifyLedger->failedChecksOf($wallet, $rows);

        if (blank($failedChecks)) {
            return null;
        }

        $sumFailed = collect($failedChecks)->containsStrict(VerifyWalletLedger::SUM);
        $ledgerSum = (int) $rows->sum('amount_micros');

        return [
            'ledger_sum' => $sumFailed ? Micros::format($ledgerSum) : null,
            'difference' => $sumFailed ? Micros::format($wallet->balance_micros - $ledgerSum) : null,
            'failed_checks' => Arr::join(Arr::map($failedChecks, fn (string $check): string => data_get(self::LEDGER_CHECK_LABELS, $check)), ', '),
        ];
    }

    /**
     * @return list<array{id: string, label: string, amount: string, balance_after: string, reason: string|null, actor: string|null, created_at: string}>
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
                'label' => self::transactionLabel($transaction),
                'amount' => Micros::format($transaction->amount_micros),
                'balance_after' => Micros::format($transaction->balance_after_micros),
                'reason' => data_get($transaction->meta, 'reason'),
                'actor' => $transaction->actor?->name,
                'created_at' => $transaction->created_at->toIso8601String(),
            ])
            ->all();
    }

    private static function transactionLabel(WalletTransaction $transaction): string
    {
        $type = self::typeLabel($transaction->type);

        if (blank($transaction->operation)) {
            return $type;
        }

        $operation = self::operationLabel($transaction->operation);

        return "{$type}: {$operation}";
    }

    private static function typeLabel(TransactionType $type): string
    {
        return match ($type) {
            TransactionType::TopUp => 'Top-up',
            TransactionType::AutoTopUp => 'Auto top-up',
            TransactionType::Charge => 'Charge',
            TransactionType::Refund => 'Refund',
            TransactionType::Adjustment => 'Adjustment',
        };
    }

    private static function operationLabel(Operation $operation): string
    {
        return match ($operation) {
            Operation::XPostCreate => 'X post',
            Operation::XPostCreateWithLink => 'X post with a link',
            Operation::XPostRead => 'X post metrics read',
            Operation::XUserRead => 'X followers read',
            Operation::XMediaMetadataCreate => 'X image alt text',
            Operation::XDirectMessageEventRead => 'X direct message read',
            Operation::XDirectMessageCreate => 'X direct message sent',
        };
    }
}
