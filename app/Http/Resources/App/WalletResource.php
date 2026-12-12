<?php

declare(strict_types=1);

namespace App\Http\Resources\App;

use App\Models\Wallet;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletBilling;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Wallet
 */
class WalletResource extends JsonResource
{
    /**
     * @return array{balance: string, is_subscribed: bool, has_card: bool, auto_top_up: array{enabled: bool, threshold_dollars: int|null, amount_dollars: int|null, monthly_limit_dollars: int|null, threshold: string|null, amount: string|null, monthly_limit: string|null, failed: bool, failed_at: string|null}, top_up: array{presets: list<int>, min: int, max: int}}
     */
    public function toArray(Request $request): array
    {
        return [
            'balance' => Micros::format($this->balance_micros),
            'is_subscribed' => $this->account->canFundWallet(),
            'has_card' => filled($this->auto_top_up_payment_method_id),
            'auto_top_up' => [
                'enabled' => $this->auto_top_up_enabled,
                'threshold_dollars' => $this->dollars($this->auto_top_up_threshold_micros),
                'amount_dollars' => $this->dollars($this->auto_top_up_amount_micros),
                'monthly_limit_dollars' => $this->dollars($this->auto_top_up_monthly_limit_micros),
                'threshold' => Micros::formatOrNull($this->auto_top_up_threshold_micros),
                'amount' => Micros::formatOrNull($this->auto_top_up_amount_micros),
                'monthly_limit' => Micros::formatOrNull($this->auto_top_up_monthly_limit_micros),
                'failed' => filled($this->auto_top_up_failed_at),
                'failed_at' => $this->auto_top_up_failed_at?->toIso8601String(),
            ],
            'top_up' => [
                'presets' => WalletBilling::TOP_UP_PRESET_DOLLARS,
                'min' => WalletBilling::TOP_UP_MIN_DOLLARS,
                'max' => WalletBilling::TOP_UP_MAX_DOLLARS,
            ],
        ];
    }

    private function dollars(?int $micros): ?int
    {
        return transform($micros, Micros::toWholeDollars(...));
    }
}
