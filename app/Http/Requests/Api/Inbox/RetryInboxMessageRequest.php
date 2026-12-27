<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Inbox;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RetryInboxMessageRequest extends FormRequest
{
    public function authorize(): Response
    {
        $message = $this->route('message');
        $workspace = $this->user()->currentWorkspace;

        if ($message->conversation->workspace_id !== $workspace->id) {
            return Response::denyAsNotFound();
        }

        return Gate::inspect('reply', $message->parent ?? $message);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
