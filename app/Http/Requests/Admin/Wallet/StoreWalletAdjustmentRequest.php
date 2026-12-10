<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Wallet;

use App\Support\Wallet\Micros;
use Illuminate\Foundation\Http\FormRequest;

class StoreWalletAdjustmentRequest extends FormRequest
{
    public const string CREDIT = 'credit';

    public const string DEBIT = 'debit';

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string', 'regex:/^\d{1,7}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'direction' => ['required', 'in:'.self::CREDIT.','.self::DEBIT],
            'idempotency_key' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.regex' => 'Enter dollars and cents, like 5.00.',
            'amount.not_regex' => 'The amount must be more than zero.',
        ];
    }

    public function amountMicros(): int
    {
        $micros = Micros::fromDollarText($this->string('amount')->toString());

        if ($this->string('direction')->toString() === self::DEBIT) {
            return -$micros;
        }

        return $micros;
    }

    public function idempotencyId(): string
    {
        return $this->string('idempotency_key')->toString();
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }
}
