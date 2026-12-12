<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Post;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class PublishPostAgainRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('publishAgain', $this->route('post'));
    }

    /**
     * @return array<string, never>
     */
    public function rules(): array
    {
        return [];
    }
}
