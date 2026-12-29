<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Inbox;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ListInboxCannedResponsesRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('publishDirectly', $this->user()->currentWorkspace);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function search(): string
    {
        return $this->string('search')->trim()->toString();
    }
}
