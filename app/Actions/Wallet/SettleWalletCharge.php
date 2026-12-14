<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\ChargeOutcome;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\WalletLock;

class SettleWalletCharge
{
    public function __construct(private RefundWalletCharge $refundWalletCharge) {}

    public function execute(
        WalletTransaction $charge,
        ChargeOutcome $outcome,
        int $returnedQuantity = 0,
        ?string $xPostId = null,
        bool $skipsIfResent = false,
    ): bool {
        return WalletLock::run($charge->wallet_id, function (Wallet $wallet) use ($charge, $outcome, $returnedQuantity, $xPostId, $skipsIfResent): bool {
            $charge = $charge->fresh();

            if (filled($charge->settled_at)) {
                return false;
            }

            if ($skipsIfResent && $charge->wasResent()) {
                return false;
            }

            if ($outcome === ChargeOutcome::Unconfirmed && $charge->operation->isWrite()) {
                $charge->markUnanswered();

                return true;
            }

            $refundMicros = $this->refundMicros($charge, $outcome, $returnedQuantity);

            if ($refundMicros > 0) {
                $this->refundWalletCharge->execute($wallet, $charge, $refundMicros, $outcome);
            }

            $charge->update(['settled_at' => now(), 'x_post_id' => $charge->operation->isXPostCreate() ? $xPostId : null]);

            return true;
        });
    }

    private function refundMicros(WalletTransaction $charge, ChargeOutcome $outcome, int $returnedQuantity): int
    {
        return match ($outcome) {
            ChargeOutcome::Succeeded => 0,
            ChargeOutcome::Failed, ChargeOutcome::Unconfirmed => abs($charge->amount_micros),
            ChargeOutcome::Partial => max(0, $charge->quantity - $returnedQuantity) * $charge->unit_price_micros,
        };
    }
}
