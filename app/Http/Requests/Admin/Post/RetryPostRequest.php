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
            'network_checked' => ['sometimes', 'boolean'],
        ];
    }

    public function networkChecked(): bool
    {
        return $this->boolean('network_checked');
    }
}
