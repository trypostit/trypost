<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\TransactionType;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\WalletBilling;
use Illuminate\Support\Facades\DB;

class RefundWalletCharge
{
    public function __construct(private RecordWalletEntry $recordWalletEntry) {}

    public function execute(WalletTransaction $charge, int $amountMicros, string $reason): ?WalletTransaction
    {
        return DB::transaction(function () use ($charge, $amountMicros, $reason): ?WalletTransaction {
            $wallet = Wallet::query()->lockForUpdate()->findOrFail($charge->wallet_id);
            $refundMicros = min($amountMicros, $this->refundableMicros($charge));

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
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);
    }

    public function refundableMicros(WalletTransaction $charge): int
    {
        $refundedMicros = $charge->refunds()->lockForUpdate()->pluck('amount_micros')->sum();

        return abs($charge->amount_micros) - $refundedMicros;
    }
}
