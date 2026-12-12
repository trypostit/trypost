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
    public const int GRACE_MINUTES = 60;

    private const int VERIFY_WINDOW_HOURS = 1;

    protected $signature = 'wallet:reconcile';

    protected $description = 'Settle the X charges the queue missed, charge live X posts nobody paid for and check the ledgers touched in the last hour';

    public function handle(ReconcileXCharges $reconcileXCharges, VerifyWalletLedger $verifyWalletLedger): int
    {
        if (! WalletBilling::isEnabled()) {
            return self::SUCCESS;
        }

        ['settled' => $settled, 'refunded' => $refunded, 'charged' => $charged] = $reconcileXCharges->execute(now()->subMinutes(self::GRACE_MINUTES));

        Wallet::query()
            ->whereHas('transactions', fn (Builder $query): Builder => $query->where('created_at', '>=', now()->subHours(self::VERIFY_WINDOW_HOURS)))
            ->lazyById()
            ->each(function (Wallet $wallet) use ($verifyWalletLedger): void {
                $verifyWalletLedger->execute($wallet);
            });

        $this->info("Settled {$settled}, refunded {$refunded}, charged {$charged}.");

        return self::SUCCESS;
    }
}
