<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Billing;

use Illuminate\Foundation\Http\FormRequest;

class PreviewChannelChargeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAccountOwner();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'channels' => ['required', 'integer', 'min:1'],
        ];
    }
}
