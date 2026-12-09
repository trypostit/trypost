<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Wallet\WalletOperation;
use App\Enums\Wallet\WalletTransactionType;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WalletTransaction>
 */
class WalletTransactionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'wallet_id' => Wallet::factory(),
            'type' => WalletTransactionType::Charge,
            'operation' => WalletOperation::XPostCreate,
            'quantity' => 1,
            'unit_price_micros' => WalletOperation::XPostCreate->priceMicros(),
            'amount_micros' => -WalletOperation::XPostCreate->priceMicros(),
            'balance_after_micros' => 0,
        ];
    }
}
