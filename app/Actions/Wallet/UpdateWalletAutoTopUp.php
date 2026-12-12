<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\Wallet;

class UpdateWalletAutoTopUp
{
    public function execute(Wallet $wallet, bool $enabled, ?int $thresholdMicros, ?int $amountMicros, ?int $monthlyLimitMicros): void
    {
        if (! $enabled) {
            $wallet->update(['auto_top_up_enabled' => false]);

            return;
        }

        $wallet->update([
            'auto_top_up_enabled' => true,
            'auto_top_up_threshold_micros' => $thresholdMicros,
            'auto_top_up_amount_micros' => $amountMicros,
            'auto_top_up_monthly_limit_micros' => $monthlyLimitMicros,
            'auto_top_up_failed_at' => null,
        ]);

        CheckWalletBalance::dispatch($wallet);
    }
}
