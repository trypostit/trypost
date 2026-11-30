<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\ShareLink;

use App\Enums\ShareLink\Type;
use App\Enums\SocialAccount\Platform;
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
            'type' => ['required', Rule::enum(Type::class)],
            'label' => ['nullable', 'string', 'max:255'],
            'expires_in' => ['nullable', 'integer', Rule::in(ShareLink::EXPIRY_OPTIONS_SECONDS)],
            'platforms' => ['nullable', 'array'],
            'platforms.*' => ['string', 'distinct', Rule::in(array_column(Platform::connectableOptions(), 'value'))],
        ];
    }
}
