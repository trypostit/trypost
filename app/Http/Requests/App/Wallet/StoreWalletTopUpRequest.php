<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Wallet;

use App\Support\Wallet\WalletBilling;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreWalletTopUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageBilling', $this->user()->account);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:'.WalletBilling::TOP_UP_MIN_DOLLARS, 'max:'.WalletBilling::TOP_UP_MAX_DOLLARS],
        ];
    }
}
