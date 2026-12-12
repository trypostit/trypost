<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Actions\Wallet\SettleWalletCharge as SettleWalletChargeAction;
use App\Enums\Wallet\ChargeOutcome;
use App\Models\WalletTransaction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use InvalidArgumentException;

class SettleWalletCharge implements ShouldQueue
{
    use Queueable;

    public int $tries = 10;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public WalletTransaction $charge,
        public ChargeOutcome $outcome,
        public int $returnedQuantity = 0,
        public ?string $xPostId = null,
        public bool $skipsIfResent = false,
    ) {
        if ($outcome === ChargeOutcome::Partial && $charge->operation->isWrite()) {
            throw new InvalidArgumentException("A {$charge->operation->value} charge cannot be settled as partial.");
        }

        $this->onQueue('wallet');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 60, 120, 300];
    }

    public function handle(SettleWalletChargeAction $settleWalletCharge): void
    {
        $settleWalletCharge->execute($this->charge, $this->outcome, $this->returnedQuantity, $this->xPostId, $this->skipsIfResent);
    }
}
