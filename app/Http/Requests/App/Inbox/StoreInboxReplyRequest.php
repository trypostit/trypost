<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Inbox;

use App\Models\Post;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreInboxReplyRequest extends FormRequest
{
    public function authorize(): Response|bool
    {
        $message = $this->route('message');

        if ($message->conversation->workspace_id !== $this->user()->currentWorkspace->id) {
            return Response::denyAsNotFound();
        }

        $workspaceAccess = Gate::inspect('createPost', $this->user()->currentWorkspace);

        if ($workspaceAccess->denied()) {
            return $workspaceAccess;
        }

        return Gate::inspect('reply', $message);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'max:'.Post::CONTENT_MAX_LENGTH],
        ];
    }
}
