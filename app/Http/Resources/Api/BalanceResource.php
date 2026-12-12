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
     * @return array{balance_micros: int, balance: string, auto_top_up: array{enabled: bool, threshold_micros: int|null, amount_micros: int|null, monthly_limit_micros: int|null}}
     */
    public function toArray(Request $request): array
    {
        return [
            'balance_micros' => $this->balance_micros,
            'balance' => Micros::format($this->balance_micros),
            'auto_top_up' => [
                'enabled' => $this->auto_top_up_enabled,
                'threshold_micros' => $this->auto_top_up_threshold_micros,
                'amount_micros' => $this->auto_top_up_amount_micros,
                'monthly_limit_micros' => $this->auto_top_up_monthly_limit_micros,
            ],
        ];
    }
}
