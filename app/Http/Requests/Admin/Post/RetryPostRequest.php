<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Post;

use Illuminate\Foundation\Http\FormRequest;

class RetryPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'confirmed_missing_on_network' => ['sometimes', 'boolean'],
        ];
    }

    public function confirmedMissingOnNetwork(): bool
    {
        return $this->boolean('confirmed_missing_on_network');
    }
}
