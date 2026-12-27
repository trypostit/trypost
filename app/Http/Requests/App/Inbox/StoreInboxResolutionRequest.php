<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Inbox;

use App\Dto\Inbox\ChannelSelection;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\ResolveScope;
use App\Enums\SocialAccount\Platform;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Workspace;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreInboxResolutionRequest extends FormRequest
{
    private ?InboxMessage $targetMessage = null;

    private ?InboxConversation $targetConversation = null;

    /**
     * @var list<string>
     */
    private array $targetChannelIds = [];

    public function authorize(): Response
    {
        $workspace = $this->user()->currentWorkspace;

        $member = Gate::inspect('createPost', $workspace);

        if ($member->denied()) {
            return $member;
        }

        $scope = ResolveScope::tryFrom((string) $this->input('scope'));

        if ($scope?->needsMessage()) {
            return $this->authorizeMessage($workspace);
        }

        if ($scope === ResolveScope::Conversation) {
            return $this->authorizeConversation($workspace);
        }

        if (filled($scope) && filled($this->input('channels'))) {
            return $this->authorizeChannels($workspace);
        }

        return Gate::inspect('publishDirectly', $workspace);
    }

    private function authorizeMessage(Workspace $workspace): Response
    {
        if (! $this->isUuidInput('message_id')) {
            return Response::allow();
        }

        $this->targetMessage = InboxMessage::query()->with('conversation')->find($this->input('message_id'));

        if (blank($this->targetMessage) || $this->targetMessage->conversation->workspace_id !== $workspace->id) {
            return Response::denyAsNotFound();
        }

        return Gate::inspect('resolve', $this->targetMessage);
    }

    private function authorizeConversation(Workspace $workspace): Response
    {
        if (! $this->isUuidInput('conversation_id')) {
            return Response::allow();
        }

        $this->targetConversation = InboxConversation::query()->find($this->input('conversation_id'));

        if (blank($this->targetConversation) || $this->targetConversation->workspace_id !== $workspace->id) {
            return Response::denyAsNotFound();
        }

        $view = Gate::inspect('view', $this->targetConversation);

        if ($view->denied()) {
            return $view;
        }

        return Gate::inspect('publishDirectly', $workspace);
    }

    private function authorizeChannels(Workspace $workspace): Response
    {
        $channelIds = collect((array) $this->input('channels'))->unique()->values();

        if (! $channelIds->every(fn (mixed $id): bool => is_string($id) && Str::isUuid($id))) {
            return Response::allow();
        }

        $this->targetChannelIds = $workspace->socialAccounts()->whereIn('platform', Platform::inboxNetworkValues())->whereKey($channelIds->all())->pluck('id')->all();

        if (collect($this->targetChannelIds)->count() !== $channelIds->count()) {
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
            'scope' => ['required', Rule::enum(ResolveScope::class)],
            'message_id' => ['required_if:scope,message,thread', 'nullable', 'uuid'],
            'conversation_id' => ['required_if:scope,conversation', 'nullable', 'uuid'],
            'channels' => ['nullable', 'array'],
            'channels.*' => ['uuid'],
            'tab' => ['sometimes', Rule::enum(InboxTab::class)],
        ];
    }

    private function isUuidInput(string $key): bool
    {
        $value = $this->input($key);

        return is_string($value) && Str::isUuid($value);
    }

    public function scope(): ResolveScope
    {
        return ResolveScope::from($this->validated('scope'));
    }

    public function message(): InboxMessage
    {
        return $this->targetMessage;
    }

    public function conversation(): InboxConversation
    {
        return $this->targetConversation;
    }

    public function channels(): ChannelSelection
    {
        return ChannelSelection::requested($this->targetChannelIds);
    }

    public function tab(): InboxTab
    {
        return InboxTab::tryFrom((string) $this->validated('tab')) ?? InboxTab::DEFAULT;
    }
}
