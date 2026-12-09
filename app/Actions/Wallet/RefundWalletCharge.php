<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\WalletTransactionType;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;

class RefundWalletCharge
{
    public function __construct(private RecordWalletEntry $recordWalletEntry) {}

    public function execute(WalletTransaction $charge, int $amountMicros, string $reason): ?WalletTransaction
    {
        return DB::transaction(function () use ($charge, $amountMicros, $reason): ?WalletTransaction {
            $wallet = Wallet::query()->lockForUpdate()->findOrFail($charge->wallet_id);
            $refundMicros = min($amountMicros, abs($charge->amount_micros) - $charge->refundedMicros());

            if ($refundMicros <= 0) {
                return null;
            }

            return $this->recordWalletEntry->execute($wallet, WalletTransactionType::Refund, $refundMicros, [
                'workspace_id' => $charge->workspace_id,
                'operation' => $charge->operation,
                'unit_price_micros' => $charge->unit_price_micros,
                'chargeable_type' => $charge->chargeable_type,
                'chargeable_id' => $charge->chargeable_id,
                'refunds_id' => $charge->id,
                'meta' => ['reason' => $reason],
            ]);
        });
    }
}
