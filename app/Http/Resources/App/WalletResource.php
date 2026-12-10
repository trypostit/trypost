<?php

declare(strict_types=1);

namespace App\Http\Resources\App;

use App\Http\Requests\App\Wallet\StoreWalletTopUpRequest;
use App\Models\Wallet;
use App\Support\Wallet\Micros;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Wallet
 */
class WalletResource extends JsonResource
{
    /** @var list<int> */
    public const array TOP_UP_PRESET_DOLLARS = [10, 25, 50, 100];

    /**
     * @return array{balance: string, has_card: bool, auto_top_up: array{enabled: bool, threshold: int|null, amount: int|null, monthly_limit: int|null, threshold_formatted: string|null, amount_formatted: string|null, monthly_limit_formatted: string|null, failed: bool, failed_at: string|null}, top_up: array{presets: list<int>, min: int, max: int}}
     */
    public function toArray(Request $request): array
    {
        return [
            'balance' => Micros::format($this->balance_micros),
            'has_card' => filled($this->auto_top_up_payment_method_id),
            'auto_top_up' => [
                'enabled' => $this->auto_top_up_enabled,
                'threshold' => $this->dollars($this->auto_top_up_threshold_micros),
                'amount' => $this->dollars($this->auto_top_up_amount_micros),
                'monthly_limit' => $this->dollars($this->auto_top_up_monthly_limit_micros),
                'threshold_formatted' => $this->formatted($this->auto_top_up_threshold_micros),
                'amount_formatted' => $this->formatted($this->auto_top_up_amount_micros),
                'monthly_limit_formatted' => $this->formatted($this->auto_top_up_monthly_limit_micros),
                'failed' => filled($this->auto_top_up_failed_at),
                'failed_at' => $this->auto_top_up_failed_at?->toIso8601String(),
            ],
            'top_up' => [
                'presets' => self::TOP_UP_PRESET_DOLLARS,
                'min' => StoreWalletTopUpRequest::MIN_DOLLARS,
                'max' => StoreWalletTopUpRequest::MAX_DOLLARS,
            ],
        ];
    }

    private function dollars(?int $micros): ?int
    {
        return transform($micros, fn (int $value): int => intdiv($value, Micros::PER_DOLLAR));
    }

    private function formatted(?int $micros): ?string
    {
        return transform($micros, fn (int $value): string => Micros::format($value));
    }
}
