<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Wallet;

use App\Enums\Admin\Wallet\AdjustmentDirection;
use App\Support\Wallet\Micros;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWalletAdjustmentRequest extends FormRequest
{
    private const int MAX_DOLLARS = 10_000_000;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $maxDollars = self::MAX_DOLLARS;

        return [
            'amount' => ['required', 'decimal:0,2', 'gt:0', "lt:{$maxDollars}"],
            'direction' => ['required', Rule::enum(AdjustmentDirection::class)],
            'idempotency_key' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function amountMicros(): int
    {
        return $this->enum('direction', AdjustmentDirection::class)->signed(Micros::fromDecimalDollars((string) $this->validated('amount')));
    }
}
