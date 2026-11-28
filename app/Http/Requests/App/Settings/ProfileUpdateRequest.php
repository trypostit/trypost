<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Settings;

use App\Http\Requests\App\Settings\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileValidationRules;

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (! is_string($email)) {
            return;
        }

        if (Str::lower($email) === Str::lower($this->user()->email)) {
            $this->merge(['email' => $this->user()->email]);

            return;
        }

        $this->merge(['email' => Str::lower($email)]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->profileRules($this->user()->id);
    }
}
