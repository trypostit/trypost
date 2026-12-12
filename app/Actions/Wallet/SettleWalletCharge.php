<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\ChargeOutcome;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\WalletBilling;
use Illuminate\Support\Facades\DB;

class SettleWalletCharge
{
    public function __construct(private RefundWalletCharge $refundWalletCharge) {}

    public function execute(
        WalletTransaction $charge,
        ChargeOutcome $outcome,
        int $returnedQuantity = 0,
        ?string $xPostId = null,
        bool $skipsIfResent = false,
    ): void {
        DB::transaction(function () use ($charge, $outcome, $returnedQuantity, $xPostId, $skipsIfResent): void {
            Wallet::query()->lockForUpdate()->findOrFail($charge->wallet_id);
            $charge = $charge->fresh();

            if (filled($charge->settled_at) || ($skipsIfResent && $charge->wasResent())) {
                return;
            }

            if ($outcome === ChargeOutcome::Unconfirmed && $charge->operation->isWrite()) {
                $charge->stamp(WalletTransaction::UNCONFIRMED_AT);

                return;
            }

            $refundMicros = $this->refundMicros($charge, $outcome, $returnedQuantity);

            if ($refundMicros > 0) {
                $this->refundWalletCharge->execute($charge, $refundMicros, $outcome->value);
            }

            $charge->update(['settled_at' => now(), 'x_post_id' => $this->settledXPostId($charge, $xPostId)]);
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);
    }

    private function refundMicros(WalletTransaction $charge, ChargeOutcome $outcome, int $returnedQuantity): int
    {
        return match ($outcome) {
            ChargeOutcome::Succeeded => 0,
            ChargeOutcome::Failed, ChargeOutcome::Unconfirmed => abs($charge->amount_micros),
            ChargeOutcome::Partial => max(0, $charge->quantity - $returnedQuantity) * $charge->unit_price_micros,
        };
    }

    private function settledXPostId(WalletTransaction $charge, ?string $xPostId): ?string
    {
        if (! $charge->operation->isXPostCreate()) {
            return null;
        }

        return $xPostId;
    }
}
