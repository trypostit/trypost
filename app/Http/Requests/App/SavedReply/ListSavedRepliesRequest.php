<?php

declare(strict_types=1);

namespace App\Http\Requests\App\SavedReply;

use App\Enums\SocialAccount\Platform;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ListSavedRepliesRequest extends FormRequest
{
    public function authorize(): Response
    {
        if (! Platform::inboxModuleEnabled()) {
            return Response::denyAsNotFound();
        }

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
