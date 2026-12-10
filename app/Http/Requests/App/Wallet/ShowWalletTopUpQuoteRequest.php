<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Wallet;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ShowWalletTopUpQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $account = $this->user()->account;

        return $this->user()->can('manageBilling', $account) && $account->canFundWallet();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}
