<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\TransactionType;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\WalletLock;

class RefundWalletCharge
{
    public function __construct(private RecordWalletEntry $recordWalletEntry) {}

    public function execute(WalletTransaction $charge, int $amountMicros, string $reason): ?WalletTransaction
    {
        return WalletLock::run($charge->wallet_id, function (Wallet $wallet) use ($charge, $amountMicros, $reason): ?WalletTransaction {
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
                'meta' => ['reason' => $reason],
            ]);
        });
    }
}
