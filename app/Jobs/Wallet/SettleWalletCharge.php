<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Actions\Wallet\RefundWalletCharge;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\WalletOperation;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class SettleWalletCharge implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    private const array X_POST_OPERATIONS = [WalletOperation::XPostCreate, WalletOperation::XPostCreateWithUrl];

    public int $tries = 10;

    public bool $deleteWhenMissingModels = true;

    public int $uniqueFor = 3600;

    public function __construct(
        public WalletTransaction $charge,
        public ChargeOutcome $outcome,
        public int $returnedQuantity = 0,
        public ?string $providerReference = null,
    ) {
        $this->onQueue('wallet');
    }

    public function uniqueId(): string
    {
        return $this->charge->id;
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

            if (filled($charge->settled_at) || $this->staysUnsettled($charge)) {
                return;
            }

            $refundMicros = $this->refundMicros($charge);

            if ($refundMicros > 0) {
                $refundWalletCharge->execute($charge, $refundMicros, $this->outcome->value);
            }

            $charge->update(['settled_at' => now(), 'meta' => $this->settledMeta($charge)]);
        });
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
        if (blank($this->providerReference) || ! in_array($charge->operation, self::X_POST_OPERATIONS, true)) {
            return $charge->meta;
        }

        return [...($charge->meta ?? []), 'x_post_id' => $this->providerReference];
    }
}
