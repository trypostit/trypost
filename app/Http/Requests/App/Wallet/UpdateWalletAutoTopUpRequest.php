<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Wallet;

use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletBilling;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class UpdateWalletAutoTopUpRequest extends FormRequest
{
    private const int THRESHOLD_MIN_DOLLARS = 5;

    private const int MONTHLY_LIMIT_MAX_DOLLARS = 100_000;

    public function authorize(): bool
    {
        return $this->user()->can('manageBilling', $this->user()->account);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $thresholdMinDollars = self::THRESHOLD_MIN_DOLLARS;
        $minDollars = WalletBilling::TOP_UP_MIN_DOLLARS;
        $maxDollars = WalletBilling::TOP_UP_MAX_DOLLARS;
        $monthlyLimitMaxDollars = self::MONTHLY_LIMIT_MAX_DOLLARS;

        return [
            'enabled' => ['required', 'boolean'],
            'threshold' => ['exclude_unless:enabled,true', 'required', 'integer', "min:{$thresholdMinDollars}", "max:{$maxDollars}"],
            'amount' => ['exclude_unless:enabled,true', 'required', 'integer', "min:{$minDollars}", "max:{$maxDollars}"],
            'monthly_limit' => ['exclude_unless:enabled,true', 'nullable', 'integer', 'gte:amount', "max:{$monthlyLimitMaxDollars}"],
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
        $thresholdRange = __('billing.wallet.validation.threshold', [
            'min' => Micros::formatDollars(self::THRESHOLD_MIN_DOLLARS),
            'max' => Micros::formatDollars(WalletBilling::TOP_UP_MAX_DOLLARS),
        ]);
        $monthlyLimitMax = __('billing.wallet.validation.monthly_limit', [
            'max' => Micros::formatDollars(self::MONTHLY_LIMIT_MAX_DOLLARS),
        ]);

        return [
            'threshold.required' => __('billing.wallet.validation.threshold_required'),
            'threshold.integer' => $thresholdRange,
            'threshold.min' => $thresholdRange,
            'threshold.max' => $thresholdRange,
            'amount.required' => $amountRange,
            'amount.integer' => $amountRange,
            'amount.min' => $amountRange,
            'amount.max' => $amountRange,
            'monthly_limit.integer' => $monthlyLimitMax,
            'monthly_limit.max' => $monthlyLimitMax,
            'monthly_limit.gte' => __('billing.wallet.validation.monthly_limit_below_amount'),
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

                if ($this->integer('amount') < $this->integer('threshold')) {
                    $validator->errors()->add('amount', __('billing.wallet.validation.amount_below_threshold', [
                        'threshold' => Micros::formatDollars($this->integer('threshold')),
                    ]));

                    return;
                }

                $topUp = Gate::inspect('topUpWallet', $this->user()->account);

                if ($topUp->denied()) {
                    $validator->errors()->add('enabled', $topUp->message());

                    return;
                }

                if (! $this->user()->account->wallet->hasSavedCard()) {
                    $validator->errors()->add('enabled', __('billing.wallet.auto_top_up.needs_card'));
                }
            },
        ];
    }

    public function thresholdMicros(): int
    {
        return Micros::fromDollars((int) $this->validated('threshold'));
    }

    public function amountMicros(): int
    {
        return Micros::fromDollars((int) $this->validated('amount'));
    }

    public function monthlyLimitMicros(): ?int
    {
        $monthlyLimit = $this->validated('monthly_limit');

        if (blank($monthlyLimit)) {
            return null;
        }

        return Micros::fromDollars((int) $monthlyLimit);
    }
}
