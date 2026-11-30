<?php

declare(strict_types=1);

namespace App\Http\Requests\App\ShareLink;

use Illuminate\Foundation\Http\FormRequest;

class SendShareLinkEmailRequest extends FormRequest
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
            'email' => ['required', 'email', 'max:255'],
        ];
    }
}
