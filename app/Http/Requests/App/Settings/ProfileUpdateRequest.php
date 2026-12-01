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
        if (! is_string($this->input('email'))) {
            return;
        }

        $email = Str::lower($this->input('email'));

        if ($email === Str::lower($this->user()->email)) {
            $email = $this->user()->email;
        }

        $this->merge(['email' => $email]);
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
