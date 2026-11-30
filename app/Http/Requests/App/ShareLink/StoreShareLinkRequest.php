<?php

declare(strict_types=1);

namespace App\Http\Requests\App\ShareLink;

use App\Models\ShareLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreShareLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manageAccounts', $this->user()->currentWorkspace);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'label' => ['nullable', 'string', 'max:255'],
            'expires_in' => ['nullable', 'integer', Rule::in(ShareLink::EXPIRY_OPTIONS_SECONDS)],
        ];
    }
}
