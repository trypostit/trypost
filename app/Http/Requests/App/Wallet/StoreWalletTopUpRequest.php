<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Wallet;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreWalletTopUpRequest extends FormRequest
{
    public const int MIN_DOLLARS = 10;

    public const int MAX_DOLLARS = 1000;

    public function authorize(): bool
    {
        return $this->user()->can('manageBilling', $this->user()->currentWorkspace->account);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:'.self::MIN_DOLLARS, 'max:'.self::MAX_DOLLARS],
        ];
    }
}
