<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\TransactionType;
use App\Models\Wallet;
use App\Models\WalletTransaction;

class RefundWalletCharge
{
    public function __construct(private RecordWalletEntry $recordWalletEntry) {}

    /**
     * Runs under the lock of the charge's wallet, which the caller holds.
     */
    public function execute(Wallet $wallet, WalletTransaction $charge, int $amountMicros, ChargeOutcome $outcome): ?WalletTransaction
    {
        $refundMicros = min($amountMicros, $charge->refundableMicrosFromLedger());

        if ($refundMicros <= 0) {
            return null;
        }

        return $this->recordWalletEntry->execute($wallet, TransactionType::Refund, $refundMicros, [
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
