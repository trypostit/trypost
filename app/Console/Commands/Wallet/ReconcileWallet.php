<?php

declare(strict_types=1);

namespace App\Console\Commands\Wallet;

use App\Actions\Wallet\ReconcileXCharges;
use App\Actions\Wallet\VerifyWalletLedger;
use App\Models\Wallet;
use App\Support\Wallet\WalletBilling;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class ReconcileWallet extends Command
{
    public const int GRACE_MINUTES = 30;

    protected $signature = 'wallet:reconcile';

    protected $description = 'Settle the X charges the queue missed, charge live X posts nobody paid for and check the ledgers touched in the last hour';

    public function handle(ReconcileXCharges $reconcileXCharges, VerifyWalletLedger $verifyWalletLedger): int
    {
        if (! WalletBilling::applies()) {
            return self::SUCCESS;
        }

        ['settled' => $settled, 'refunded' => $refunded, 'charged' => $charged] = $reconcileXCharges->execute(now()->subMinutes(self::GRACE_MINUTES));

        Wallet::query()
            ->whereHas('transactions', fn (Builder $query): Builder => $query->where('created_at', '>=', now()->subHour()))
            ->lazyById()
            ->each(fn (Wallet $wallet): bool => $verifyWalletLedger->execute($wallet));

        $this->info("Settled {$settled}, refunded {$refunded}, charged {$charged}.");

        return self::SUCCESS;
    }
}
