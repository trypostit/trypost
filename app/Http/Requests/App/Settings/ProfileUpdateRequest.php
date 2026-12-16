<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Settings;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * A new email is lowercase, as at signup, so another case can never slip
     * past the unique check or into the admin list.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::when($this->changesEmail(), ['lowercase']),
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
        ];
    }

    private function changesEmail(): bool
    {
        return $this->input('email') !== $this->user()->email;
    }
}
