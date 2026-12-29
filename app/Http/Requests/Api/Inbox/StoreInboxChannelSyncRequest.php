<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Inbox;

use App\Enums\Inbox\ConversationKind;
use App\Models\SocialAccount;
use App\Services\Inbox\InboxDrivers;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreInboxChannelSyncRequest extends FormRequest
{
    public function authorize(): Response
    {
        $account = $this->route('socialAccount');
        $workspace = $this->user()->currentWorkspace;

        if (! $account instanceof SocialAccount || $account->workspace_id !== $workspace->id) {
            return Response::denyAsNotFound();
        }

        return Gate::inspect('publishDirectly', $workspace);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(collect(app(InboxDrivers::class)->enabledKinds($this->route('socialAccount')))
                ->map(fn (ConversationKind $kind): string => $kind->value)
                ->all())],
        ];
    }

    public function kind(): ConversationKind
    {
        return ConversationKind::from($this->validated('kind'));
    }
}
