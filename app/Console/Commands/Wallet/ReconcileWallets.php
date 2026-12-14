<?php

declare(strict_types=1);

namespace App\Console\Commands\Wallet;

use App\Actions\Wallet\ReconcileXCharges;
use App\Actions\Wallet\VerifyWalletLedger;
use App\Models\Wallet;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class ReconcileWallets extends Command
{
    /** The command runs hourly, so each window overlaps the one before. */
    private const int VERIFY_WINDOW_HOURS = 2;

    protected $signature = 'wallets:reconcile';

    protected $description = 'Settle the X charges the queue missed, charge live X posts nobody paid for and check the ledgers touched in the last two hours';

    public function handle(ReconcileXCharges $reconcileXCharges, VerifyWalletLedger $verifyWalletLedger): int
    {
        $verifySince = now()->subHours(self::VERIFY_WINDOW_HOURS);

        ['settled' => $settled, 'refunded' => $refunded, 'charged' => $charged] = $reconcileXCharges->execute();

        Wallet::query()
            ->select('wallets.id')
            ->whereHas('transactions', fn (Builder $query): Builder => $query->createdSince($verifySince))
            ->lazyById()
            ->each(function (Wallet $wallet) use ($verifyWalletLedger): void {
                $verifyWalletLedger->execute($wallet);
            });

        $this->info("Settled {$settled}, refunded {$refunded}, charged {$charged}.");

        return self::SUCCESS;
    }
}
