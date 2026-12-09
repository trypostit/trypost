<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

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

    public const int STALE_PENDING_MINUTES = 60;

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

    public function handle(): void
    {
        if (! WalletBilling::applies()) {
            return;
        }

        $this->clearStalePending();

        $wallet = $this->wallet->fresh();

        if (blank($wallet)) {
            return;
        }

        if (TopUpWalletAutomatically::isDue($wallet)) {
            TopUpWalletAutomatically::dispatch($wallet);
        }

        if ($this->autoTopUpCovers($wallet)) {
            return;
        }

        $this->warnLowBalance($wallet);
    }

    private function clearStalePending(): void
    {
        Wallet::query()
            ->whereKey($this->wallet->id)
            ->where('auto_top_up_pending_at', '<', now()->subMinutes(self::STALE_PENDING_MINUTES))
            ->update(['auto_top_up_pending_intent_id' => null, 'auto_top_up_pending_at' => null]);
    }

    private function autoTopUpCovers(Wallet $wallet): bool
    {
        if (! TopUpWalletAutomatically::isArmed($wallet)) {
            return false;
        }

        if (filled($wallet->auto_top_up_pending_at)) {
            return true;
        }

        return ! $wallet->autoTopUpPassesMonthlyLimit();
    }

    private function warnLowBalance(Wallet $wallet): void
    {
        if ($wallet->balance_micros >= $this->lowBalanceMicros($wallet)) {
            return;
        }

        $claimed = Wallet::query()
            ->whereKey($wallet->id)
            ->whereNull('low_balance_notified_at')
            ->update(['low_balance_notified_at' => now()]);

        if ($claimed === 0 || blank($wallet->account->owner)) {
            return;
        }

        Mail::to($wallet->account->owner)->send(new WalletLowBalance($wallet));
    }

    private function lowBalanceMicros(Wallet $wallet): int
    {
        return max(WalletBilling::LOW_BALANCE_MICROS, (int) $wallet->auto_top_up_threshold_micros);
    }
}
