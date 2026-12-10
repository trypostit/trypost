<?php

declare(strict_types=1);

namespace App\Http\Resources\App;

use App\Actions\Wallet\ResolveTopUpCurrency;
use App\Enums\Billing\Currency;
use App\Models\Wallet;
use App\Support\Wallet\Micros;
use App\Support\Wallet\UsdBrlRate;
use App\Support\Wallet\WalletBilling;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Wallet
 */
class WalletResource extends JsonResource
{
    /**
     * @return array{balance: string, has_card: bool, auto_top_up: array{enabled: bool, threshold: int|null, amount: int|null, monthly_limit: int|null, threshold_formatted: string|null, amount_formatted: string|null, monthly_limit_formatted: string|null, failed: bool, failed_at: string|null}, top_up: array{presets: list<int>, min: int, max: int, brl_rate: float|null}}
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
                'threshold_formatted' => Micros::formatOrNull($this->auto_top_up_threshold_micros),
                'amount_formatted' => Micros::formatOrNull($this->auto_top_up_amount_micros),
                'monthly_limit_formatted' => Micros::formatOrNull($this->auto_top_up_monthly_limit_micros),
                'failed' => filled($this->auto_top_up_failed_at),
                'failed_at' => $this->auto_top_up_failed_at?->toIso8601String(),
            ],
            'top_up' => [
                'presets' => WalletBilling::TOP_UP_PRESET_DOLLARS,
                'min' => WalletBilling::TOP_UP_MIN_DOLLARS,
                'max' => WalletBilling::TOP_UP_MAX_DOLLARS,
                'brl_rate' => $this->brlRate(),
            ],
        ];
    }

    private function brlRate(): ?float
    {
        $currency = rescue(fn (): Currency => app(ResolveTopUpCurrency::class)->execute($this->account), Currency::Usd, report: false);

        return match ($currency) {
            Currency::Usd => null,
            Currency::Brl => UsdBrlRate::currentOrNull(),
        };
    }

    private function dollars(?int $micros): ?int
    {
        return transform($micros, fn (int $value): int => intdiv($value, Micros::PER_DOLLAR));
    }
}
