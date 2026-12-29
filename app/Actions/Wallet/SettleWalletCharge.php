<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\TransactionType;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\WalletLock;

class SettleWalletCharge
{
    public function __construct(private RecordWalletEntry $recordWalletEntry) {}

    /**
     * @param  array{type: string, ids: list<string>, day: string}|array{}  $paidXResources
     */
    public function execute(
        WalletTransaction $charge,
        ChargeOutcome $outcome,
        int $returnedQuantity = 0,
        ?string $xPostId = null,
        bool $skipsIfResent = false,
        array $paidXResources = [],
    ): bool {
        return WalletLock::run($charge->wallet_id, function (Wallet $wallet) use ($charge, $outcome, $returnedQuantity, $xPostId, $skipsIfResent, $paidXResources): bool {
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

            $this->refund($wallet, $charge, $outcome, $this->refundMicros($charge, $outcome, $returnedQuantity));

            $charge->update([
                'settled_at' => now(),
                'x_post_id' => $charge->operation->isXPostCreate() ? $xPostId : null,
                ...$this->paidXResourcesMeta($charge, $paidXResources),
            ]);

            if (! $charge->operation->isWrite()) {
                CheckWalletBalance::dispatch($wallet)->afterCommit();
            }

            return true;
        });
    }

    /**
     * @param  array{type: string, ids: list<string>, day: string}|array{}  $paidXResources
     * @return array{meta?: array<string, mixed>}
     */
    private function paidXResourcesMeta(WalletTransaction $charge, array $paidXResources): array
    {
        if (blank($paidXResources)) {
            return [];
        }

        return ['meta' => [...($charge->meta ?? []), 'x_resources' => $paidXResources]];
    }

    private function refundMicros(WalletTransaction $charge, ChargeOutcome $outcome, int $returnedQuantity): int
    {
        return match ($outcome) {
            ChargeOutcome::Succeeded => 0,
            ChargeOutcome::Failed, ChargeOutcome::Unconfirmed => abs($charge->amount_micros),
            ChargeOutcome::Partial => max(0, $charge->quantity - $returnedQuantity) * $charge->unit_price_micros,
        };
    }

    private function refund(Wallet $wallet, WalletTransaction $charge, ChargeOutcome $outcome, int $wantedMicros): void
    {
        $refundMicros = min($wantedMicros, $charge->refundableMicrosFromLedger());

        if ($refundMicros <= 0) {
            return;
        }

        $this->recordWalletEntry->execute($wallet, TransactionType::Refund, $refundMicros, [
            'workspace_id' => $charge->workspace_id,
            'operation' => $charge->operation,
            'unit_price_micros' => $charge->unit_price_micros,
            'chargeable_type' => $charge->chargeable_type,
            'chargeable_id' => $charge->chargeable_id,
            'refunded_transaction_id' => $charge->id,
            'meta' => ['reason' => $outcome->value],
        ]);
    }
}
