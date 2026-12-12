<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Actions\Wallet\ResolveStaleWalletAutoTopUp;
use App\Mail\WalletLowBalance;
use App\Models\Wallet;
use App\Support\Wallet\WalletBilling;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class CheckWalletBalance implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public int $uniqueFor = 60;

    public function __construct(public Wallet $wallet)
    {
        $this->onQueue('wallet');
    }

    public function uniqueId(): string
    {
        return (string) $this->wallet->id;
    }

    public function handle(ResolveStaleWalletAutoTopUp $resolveStaleWalletAutoTopUp): void
    {
        if (! WalletBilling::isEnabled()) {
            return;
        }

        $wallet = $this->wallet->fresh();

        if (blank($wallet)) {
            return;
        }

        $resolveStaleWalletAutoTopUp->execute($wallet);
        $wallet->refresh();

        if (TopUpWalletAutomatically::isDue($wallet)) {
            TopUpWalletAutomatically::dispatch($wallet);
        }

        if ($wallet->canAutoTopUp()) {
            return;
        }

        $this->warnLowBalance($wallet);
    }

    private function warnLowBalance(Wallet $wallet): void
    {
        if ($wallet->balance_micros >= $this->lowBalanceMicros($wallet)) {
            return;
        }

        if (! $wallet->wasEverCredited() || ! $wallet->account->hasSubscription()) {
            return;
        }

        $claimed = Wallet::query()
            ->whereKey($wallet->id)
            ->whereNull('low_balance_notified_at')
            ->update(['low_balance_notified_at' => now()]);

        if ($claimed === 0 || blank($wallet->account->owner)) {
            return;
        }

        Mail::to($wallet->account->owner)->send(new WalletLowBalance($wallet->balance_micros));
    }

    private function lowBalanceMicros(Wallet $wallet): int
    {
        return max(WalletBilling::LOW_BALANCE_MICROS, (int) $wallet->auto_top_up_threshold_micros);
    }
}
