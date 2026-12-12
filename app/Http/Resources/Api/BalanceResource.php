<?php

declare(strict_types=1);

namespace App\Http\Resources\Api;

use App\Models\Wallet;
use App\Support\Wallet\Micros;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Wallet
 */
class BalanceResource extends JsonResource
{
    /**
     * @return array{balance: float, balance_formatted: string, auto_top_up: array{enabled: bool, threshold: int|null, amount: int|null, monthly_limit: int|null}}
     */
    public function toArray(Request $request): array
    {
        return [
            'balance' => Micros::toDollars($this->balance_micros),
            'balance_formatted' => Micros::format($this->balance_micros),
            'auto_top_up' => [
                'enabled' => $this->auto_top_up_enabled,
                'threshold' => $this->wholeDollars($this->auto_top_up_threshold_micros),
                'amount' => $this->wholeDollars($this->auto_top_up_amount_micros),
                'monthly_limit' => $this->wholeDollars($this->auto_top_up_monthly_limit_micros),
            ],
        ];
    }

    private function wholeDollars(?int $micros): ?int
    {
        return transform($micros, Micros::toWholeDollars(...));
    }
}
