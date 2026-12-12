<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Wallet;

use App\Enums\Admin\Wallet\AdjustmentDirection;
use App\Support\Wallet\Micros;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class StoreWalletAdjustmentRequest extends FormRequest
{
    private const int MAX_DOLLARS = 10_000_000;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['bail', 'required', 'string', $this->dollarsAndCents(...)],
            'direction' => ['required', Rule::enum(AdjustmentDirection::class)],
            'idempotency_key' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function amountMicros(): int
    {
        return $this->enum('direction', AdjustmentDirection::class)
            ->signed(Micros::fromDollarText($this->string('amount')->toString()));
    }

    public function idempotencyKey(): string
    {
        return $this->string('idempotency_key')->toString();
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }

    /**
     * @param  Closure(string): void  $fail
     */
    private function dollarsAndCents(string $attribute, string $value, Closure $fail): void
    {
        try {
            $micros = Micros::fromDollarText($value);
        } catch (InvalidArgumentException) {
            $fail('Enter dollars and cents, like 5.00.');

            return;
        }

        if ($micros >= Micros::fromDollars(self::MAX_DOLLARS)) {
            $cap = Number::currency(self::MAX_DOLLARS, precision: 0);
            $fail("The amount must be less than {$cap}.");

            return;
        }

        if ($micros === 0) {
            $fail('The amount must be more than zero.');
        }
    }
}
