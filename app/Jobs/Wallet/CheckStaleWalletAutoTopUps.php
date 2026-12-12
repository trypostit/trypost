<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Actions\Wallet\ResolveStaleWalletAutoTopUp;
use App\Models\Wallet;
use App\Support\Wallet\WalletBilling;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CheckStaleWalletAutoTopUps implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('wallet');
    }

    public function handle(): void
    {
        if (! WalletBilling::isEnabled()) {
            return;
        }

        Wallet::query()
            ->where('auto_top_up_pending_at', '<', now()->subMinutes(ResolveStaleWalletAutoTopUp::STALE_AFTER_MINUTES))
            ->each(fn (Wallet $wallet) => CheckWalletBalance::dispatch($wallet));
    }
}
