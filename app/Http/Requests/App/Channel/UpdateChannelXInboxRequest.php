<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Channel;

use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateChannelXInboxRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('toggleXInbox', $this->route('account'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
        ];
    }
}
