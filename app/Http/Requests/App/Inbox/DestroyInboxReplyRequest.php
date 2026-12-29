<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Inbox;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class DestroyInboxReplyRequest extends FormRequest
{
    public function authorize(): Response
    {
        $message = $this->route('message');
        $workspace = $this->user()->currentWorkspace;

        if ($message->conversation->workspace_id !== $workspace->id) {
            return Response::denyAsNotFound();
        }

        $member = Gate::inspect('createPost', $workspace);

        if ($member->denied()) {
            return $member;
        }

        return Gate::inspect('delete', $message);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
