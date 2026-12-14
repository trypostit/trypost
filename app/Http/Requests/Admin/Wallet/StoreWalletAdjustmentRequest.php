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

    private const int CENTS_PER_DOLLAR = 100;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'lt:'.self::MAX_DOLLARS],
            'direction' => ['required', Rule::enum(AdjustmentDirection::class)],
            'idempotency_key' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function amountMicros(): int
    {
        $cents = (int) round($this->float('amount') * self::CENTS_PER_DOLLAR);

        return $this->enum('direction', AdjustmentDirection::class)->signed(Micros::fromCents($cents));
    }

    public function idempotencyKey(): string
    {
        return $this->string('idempotency_key')->toString();
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }
}
