<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Actions\Wallet\ChargeWalletAutoTopUp;
use App\Actions\Wallet\ReserveWalletAutoTopUp;
use App\Models\Wallet;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class TopUpWalletAutomatically implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public bool $deleteWhenMissingModels = true;

    public int $uniqueFor = 300;

    public function __construct(public Wallet $wallet, public bool $chargeRefused = false)
    {
        $this->onQueue('wallet');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function uniqueId(): string
    {
        if ($this->chargeRefused) {
            return "{$this->wallet->id}:charge-refused";
        }

        return (string) $this->wallet->id;
    }

    public function handle(ReserveWalletAutoTopUp $reserveAutoTopUp, ChargeWalletAutoTopUp $chargeAutoTopUp): void
    {
        $reservedWallet = $reserveAutoTopUp->execute($this->wallet, $this->chargeRefused);

        if (blank($reservedWallet)) {
            return;
        }

        $chargeAutoTopUp->execute($reservedWallet);
    }
}
