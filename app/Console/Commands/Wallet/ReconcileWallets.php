<?php

declare(strict_types=1);

namespace App\Console\Commands\Wallet;

use App\Actions\Wallet\ReconcileXCharges;
use App\Actions\Wallet\VerifyWalletLedger;
use App\Models\Wallet;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class ReconcileWallets extends Command
{
    private const int FIRST_VERIFY_WINDOW_HOURS = 2;

    private const string VERIFIED_THROUGH_KEY = 'wallets:ledgers-verified-through';

    protected $signature = 'wallets:reconcile';

    protected $description = 'Settle the X charges the queue missed, charge live X posts nobody paid for and check the ledgers touched since the last run';

    public function handle(ReconcileXCharges $reconcileXCharges, VerifyWalletLedger $verifyWalletLedger): int
    {
        $startedAt = now();
        $verifySince = CarbonImmutable::parse(Cache::get(self::VERIFIED_THROUGH_KEY, $startedAt->subHours(self::FIRST_VERIFY_WINDOW_HOURS)->toIso8601String()));

        ['settled' => $settled, 'refunded' => $refunded, 'charged' => $charged] = $reconcileXCharges->execute();

        Wallet::query()
            ->whereHas('transactions', fn (Builder $query): Builder => $query->where('created_at', '>=', $verifySince))
            ->lazyById()
            ->each(function (Wallet $wallet) use ($verifyWalletLedger): void {
                $verifyWalletLedger->execute($wallet);
            });

        Cache::forever(self::VERIFIED_THROUGH_KEY, $startedAt->toIso8601String());

        $this->info("Settled {$settled}, refunded {$refunded}, charged {$charged}.");

        return self::SUCCESS;
    }
}
