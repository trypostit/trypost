<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\WalletBilling;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class VerifyWalletLedger
{
    public function execute(Wallet $wallet): bool
    {
        $addsUp = DB::transaction(function () use ($wallet): bool {
            $lockedWallet = Wallet::query()->lockForUpdate()->findOrFail($wallet->id);
            $rows = $lockedWallet->transactions()->get(['id', 'amount_micros', 'balance_after_micros', 'refunds_id', 'created_at']);

            return $rows->sum('amount_micros') === $lockedWallet->balance_micros
                && $this->followsEachOther($rows)
                && $this->refundsStayWithinTheirCharges($rows);
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);

        if (! $addsUp) {
            Log::error('Wallet ledger does not add up', ['wallet_id' => $wallet->id]);
        }

        return $addsUp;
    }

    /**
     * Rows written in the same second have no order of their own, so each one
     * is taken in turn by the balance it starts from.
     *
     * @param  Collection<int, WalletTransaction>  $rows
     */
    private function followsEachOther(Collection $rows): bool
    {
        $balance = 0;

        foreach ($rows->groupBy(fn (WalletTransaction $row): int => (int) $row->created_at?->getTimestamp())->sortKeys() as $second) {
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
            ->whereNotNull('refunds_id')
            ->groupBy('refunds_id')
            ->every(fn (Collection $refunds, string $chargeId): bool => $refunds->sum('amount_micros') <= abs((int) $charges->get($chargeId)?->amount_micros));
    }
}
