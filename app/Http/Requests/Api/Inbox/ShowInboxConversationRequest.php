<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Inbox;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ShowInboxConversationRequest extends FormRequest
{
    public function authorize(): Response
    {
        $conversation = $this->route('conversation');

        if ($conversation->workspace_id !== $this->user()->currentWorkspace->id) {
            return Response::denyAsNotFound();
        }

        return Gate::inspect('view', $conversation);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
