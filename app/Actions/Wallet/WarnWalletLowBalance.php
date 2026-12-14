<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Mail\WalletLowBalance;
use App\Models\Wallet;
use Illuminate\Support\Facades\Mail;

class WarnWalletLowBalance
{
    public function execute(Wallet $wallet): void
    {
        if ($wallet->balance_micros >= $wallet->lowBalanceMicros()) {
            return;
        }

        if (! $wallet->wasEverCredited() || ! $wallet->account->hasActiveSubscription()) {
            return;
        }

        $claimed = Wallet::query()
            ->whereKey($wallet->id)
            ->whereNull('low_balance_notified_at')
            ->update(['low_balance_notified_at' => now()]);

        if ($claimed === 0) {
            return;
        }

        Mail::to($wallet->account->owner)->send(new WalletLowBalance($wallet->balance_micros));
    }
}
