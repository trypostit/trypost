<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Wallet;

use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletBilling;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateWalletAutoTopUpRequest extends FormRequest
{
    private const int MIN_THRESHOLD_DOLLARS = 5;

    private const int MAX_LIMIT_DOLLARS = 100_000;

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
            'enabled' => ['required', 'boolean'],
            'threshold' => ['exclude_unless:enabled,true', 'required', 'integer', 'min:'.self::MIN_THRESHOLD_DOLLARS, 'max:'.WalletBilling::TOP_UP_MAX_DOLLARS],
            'amount' => ['exclude_unless:enabled,true', 'required', 'integer', 'min:'.WalletBilling::TOP_UP_MIN_DOLLARS, 'max:'.WalletBilling::TOP_UP_MAX_DOLLARS],
            'monthly_limit' => ['exclude_unless:enabled,true', 'nullable', 'integer', 'gte:amount', 'max:'.self::MAX_LIMIT_DOLLARS],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || ! $this->boolean('enabled')) {
                    return;
                }

                if (! $this->user()->account->canFundWallet()) {
                    $validator->errors()->add('enabled', __('billing.wallet.subscription_required'));

                    return;
                }

                if (blank($this->user()->account->wallet()->value('auto_top_up_payment_method_id'))) {
                    $validator->errors()->add('enabled', __('billing.wallet.auto_top_up.needs_card'));
                }
            },
        ];
    }

    public function micros(string $field): ?int
    {
        if (! $this->filled($field)) {
            return null;
        }

        return Micros::fromDollars($this->integer($field));
    }
}
