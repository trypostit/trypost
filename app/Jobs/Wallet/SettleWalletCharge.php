<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Actions\Wallet\RefundWalletCharge;
use App\Enums\Wallet\ChargeOutcome;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\WalletBilling;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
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
        public ?string $providerReference = null,
        public bool $unlessResent = false,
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

    public function handle(RefundWalletCharge $refundWalletCharge): void
    {
        DB::transaction(function () use ($refundWalletCharge): void {
            Wallet::query()->lockForUpdate()->findOrFail($this->charge->wallet_id);
            $charge = $this->charge->fresh();

            if (filled($charge->settled_at) || ($this->unlessResent && $charge->wasResent())) {
                return;
            }

            if ($this->staysUnsettled($charge)) {
                $charge->update(['meta' => [...($charge->meta ?? []), WalletTransaction::UNCONFIRMED => true]]);

                return;
            }

            $refundMicros = $this->refundMicros($charge);

            if ($refundMicros > 0) {
                $refundWalletCharge->execute($charge, $refundMicros, $this->outcome->value);
            }

            $charge->update(['settled_at' => now(), 'meta' => $this->settledMeta($charge)]);
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);
    }

    private function staysUnsettled(WalletTransaction $charge): bool
    {
        return $this->outcome === ChargeOutcome::NoResponse && $charge->operation->isWrite();
    }

    private function refundMicros(WalletTransaction $charge): int
    {
        return match ($this->outcome) {
            ChargeOutcome::Succeeded => 0,
            ChargeOutcome::Failed, ChargeOutcome::NoResponse => abs($charge->amount_micros),
            ChargeOutcome::Partial => max(0, $charge->quantity - $this->returnedQuantity) * $charge->unit_price_micros,
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    private function settledMeta(WalletTransaction $charge): ?array
    {
        if (blank($this->providerReference) || ! $charge->operation->isXPostCreate()) {
            return $charge->meta;
        }

        return [...($charge->meta ?? []), 'x_post_id' => $this->providerReference];
    }
}
