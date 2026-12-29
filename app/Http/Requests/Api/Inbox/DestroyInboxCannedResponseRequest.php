<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Inbox;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class DestroyInboxCannedResponseRequest extends FormRequest
{
    public function authorize(): Response
    {
        $workspace = $this->user()->currentWorkspace;

        if ($this->route('cannedResponse')->workspace_id !== $workspace->id) {
            return Response::denyAsNotFound();
        }

        return Gate::inspect('publishDirectly', $workspace);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
