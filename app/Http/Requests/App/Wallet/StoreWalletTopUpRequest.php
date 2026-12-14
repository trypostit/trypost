<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Wallet;

use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletBilling;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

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
        $minDollars = WalletBilling::TOP_UP_MIN_DOLLARS;
        $maxDollars = WalletBilling::TOP_UP_MAX_DOLLARS;

        return [
            'amount' => ['required', 'integer', "min:{$minDollars}", "max:{$maxDollars}"],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $amountRange = __('billing.wallet.validation.amount', [
            'min' => Micros::formatDollars(WalletBilling::TOP_UP_MIN_DOLLARS),
            'max' => Micros::formatDollars(WalletBilling::TOP_UP_MAX_DOLLARS),
        ]);

        return [
            'amount.required' => $amountRange,
            'amount.integer' => $amountRange,
            'amount.min' => $amountRange,
            'amount.max' => $amountRange,
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $topUp = Gate::inspect('topUpWallet', $this->user()->account);

                if ($topUp->denied()) {
                    $validator->errors()->add('amount', $topUp->message());
                }
            },
        ];
    }
}
