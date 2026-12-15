<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Actions\Wallet\ResolveStaleWalletAutoTopUp;
use App\Actions\Wallet\WarnWalletLowBalance;
use App\Models\Wallet;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CheckWalletBalance implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public int $uniqueFor = 60;

    public function __construct(public Wallet $wallet, public ?int $refusedCostMicros = null)
    {
        $this->onQueue('wallet');
    }

    public function uniqueId(): string
    {
        return (string) $this->wallet->id;
    }

    public function handle(ResolveStaleWalletAutoTopUp $resolveStaleWalletAutoTopUp, WarnWalletLowBalance $warnWalletLowBalance): void
    {
        $wallet = $this->wallet;

        $resolveStaleWalletAutoTopUp->execute($wallet);
        $wallet->refresh();

        if ($wallet->isAutoTopUpDue($this->refusedCostMicros)) {
            TopUpWalletAutomatically::dispatch($wallet, $this->refusedCostMicros);
        }

        if ($wallet->canAutoTopUp()) {
            return;
        }

        $warnWalletLowBalance->execute($wallet);
    }
}
