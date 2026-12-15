<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\WalletLock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class VerifyWalletLedger
{
    public const string SUM = 'balance_is_the_sum_of_the_ledger';

    public const string CHAIN = 'balance_after_follows_each_row';

    public const string REFUNDS = 'refunds_stay_within_their_charges';

    public function execute(Wallet $wallet): void
    {
        $failed = WalletLock::run($wallet->id, fn (Wallet $lockedWallet): array => $this->failedChecks($lockedWallet));

        if (filled($failed)) {
            Log::error('Wallet ledger does not add up', ['wallet_id' => $wallet->id, 'failed_checks' => $failed]);
        }
    }

    /**
     * @return list<string>
     */
    public function failedChecks(Wallet $wallet): array
    {
        return $this->failedChecksOf($wallet, $this->ledgerRows($wallet));
    }

    /**
     * @return Collection<int, WalletTransaction>
     */
    public function ledgerRows(Wallet $wallet): Collection
    {
        return $wallet->transactions()->oldest()->orderBy('id')->get(['id', 'amount_micros', 'balance_after_micros', 'refunded_transaction_id', 'created_at']);
    }

    /**
     * @param  Collection<int, WalletTransaction>  $rows
     * @return list<string>
     */
    public function failedChecksOf(Wallet $wallet, Collection $rows): array
    {
        return collect([
            self::SUM => $rows->sum('amount_micros') === $wallet->balance_micros,
            self::CHAIN => $this->balanceAfterFollowsEachRow($rows),
            self::REFUNDS => $this->refundsStayWithinTheirCharges($rows),
        ])->reject()->keys()->all();
    }

    /**
     * Rows written in the same second are ordered by their ordered ids, which a
     * write from another worker in the same millisecond may not follow, so each
     * one is taken in turn by the balance it starts from, the earliest id first.
     *
     * @param  Collection<int, WalletTransaction>  $rows
     */
    private function balanceAfterFollowsEachRow(Collection $rows): bool
    {
        $balance = 0;

        foreach ($rows->groupBy(fn (WalletTransaction $row): int => $row->created_at->getTimestamp()) as $second) {
            $pending = $second->values();

            while ($pending->isNotEmpty()) {
                $nextIndex = $pending->search(fn (WalletTransaction $row): bool => $row->balance_after_micros - $row->amount_micros === $balance);

                if ($nextIndex === false) {
                    return false;
                }

                $balance = $pending->pull($nextIndex)->balance_after_micros;
            }
        }

        return true;
    }

    /**
     * @param  Collection<int, WalletTransaction>  $rows
     */
    private function refundsStayWithinTheirCharges(Collection $rows): bool
    {
        $charges = $rows->keyBy('id');

        return $rows
            ->whereNotNull('refunded_transaction_id')
            ->groupBy('refunded_transaction_id')
            ->every(fn (Collection $refunds, string $chargeId): bool => $refunds->sum('amount_micros') <= abs((int) $charges->get($chargeId)?->amount_micros));
    }
}
