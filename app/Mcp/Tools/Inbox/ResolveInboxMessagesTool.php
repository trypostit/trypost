<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Inbox;

use App\Actions\Inbox\ResolveInboxMessages;
use App\Dto\Inbox\ChannelSelection;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\ResolveScope;
use App\Enums\SocialAccount\Platform;
use App\Features\Inbox;
use App\Mcp\Attributes\RequiresFeature;
use App\Mcp\Concerns\AuthorizesMcpTool;
use App\Mcp\Concerns\RegistersWithRequiredFeature;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Workspace;
use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[RequiresFeature(Inbox::class)]
#[IsReadOnly(false)]
#[IsDestructive(true)]
#[IsOpenWorld(false)]
#[Description('Mark inbox messages (comments, reviews, mentions or direct messages) as resolved. scope is message (one message, needs message_id), thread (the message and every open reply under it, needs message_id), conversation (every open message of it, needs conversation_id), all (every open message of the tab) or older (open messages of the tab older than a month); all and older take optional channels and resolve only the given tab: comments (comments and reviews, the default), mentions or messages (direct messages). A tab turned off for a network resolves nothing there. Returns how many were resolved. Needs a member who publishes directly.')]
class ResolveInboxMessagesTool extends Tool
{
    use AuthorizesMcpTool;
    use RegistersWithRequiredFeature;

    public function handle(Request $request): Response|ResponseFactory
    {
        $workspace = $this->authorizeCurrentWorkspace($request, 'createPost');

        if (! $workspace instanceof Workspace) {
            return $workspace;
        }

        $validated = $request->validate([
            'scope' => ['required', Rule::enum(ResolveScope::class)],
            'message_id' => ['required_if:scope,message,thread', 'nullable', 'string', 'uuid'],
            'conversation_id' => ['required_if:scope,conversation', 'nullable', 'string', 'uuid'],
            'channels' => ['nullable', 'array'],
            'channels.*' => ['string', 'uuid'],
            'tab' => ['sometimes', Rule::enum(InboxTab::class)],
        ]);

        $user = $request->user();
        $tab = InboxTab::tryFrom((string) data_get($validated, 'tab')) ?? InboxTab::DEFAULT;
        $channels = (array) data_get($validated, 'channels', []);

        return match (ResolveScope::from((string) data_get($validated, 'scope'))) {
            ResolveScope::Message => $this->resolveMessage($request, $workspace, (string) data_get($validated, 'message_id'), fn (InboxMessage $message): int => ResolveInboxMessages::message($user, $message)),
            ResolveScope::Thread => $this->resolveMessage($request, $workspace, (string) data_get($validated, 'message_id'), fn (InboxMessage $message): int => ResolveInboxMessages::thread($user, $message)),
            ResolveScope::Conversation => $this->resolveConversation($request, $workspace, (string) data_get($validated, 'conversation_id')),
            ResolveScope::All => $this->resolveTab($request, $workspace, $channels, fn (ChannelSelection $selection): int => ResolveInboxMessages::all($workspace, $user, $tab, $selection)),
            ResolveScope::Older => $this->resolveTab($request, $workspace, $channels, fn (ChannelSelection $selection): int => ResolveInboxMessages::older($workspace, $user, $tab, $selection)),
        };
    }

    /**
     * @param  Closure(InboxMessage): int  $resolve
     */
    private function resolveMessage(Request $request, Workspace $workspace, string $messageId, Closure $resolve): Response|ResponseFactory
    {
        $message = InboxMessage::query()->visibleIn($workspace)->find($messageId);

        if (blank($message)) {
            return Response::error('Inbox message not found.');
        }

        if ($denied = $this->denyUnlessCan($request, 'resolve', $message, 'Inbox message not found.')) {
            return $denied;
        }

        return self::resolved($resolve($message));
    }

    private function resolveConversation(Request $request, Workspace $workspace, string $conversationId): Response|ResponseFactory
    {
        $conversation = InboxConversation::query()->visibleIn($workspace)->find($conversationId);

        if (blank($conversation)) {
            return Response::error('Inbox conversation not found.');
        }

        if ($denied = $this->denyUnlessCan($request, 'view', $conversation, 'Inbox conversation not found.')) {
            return $denied;
        }

        if ($denied = $this->denyUnlessCan($request, 'publishDirectly', $workspace)) {
            return $denied;
        }

        return self::resolved(ResolveInboxMessages::conversation($request->user(), $conversation));
    }

    /**
     * @param  array<int, string>  $requestedIds
     * @param  Closure(ChannelSelection): int  $resolve
     */
    private function resolveTab(Request $request, Workspace $workspace, array $requestedIds, Closure $resolve): Response|ResponseFactory
    {
        $requested = collect($requestedIds)->unique()->values();
        $channelIds = $workspace->socialAccounts()->whereIn('platform', Platform::inboxNetworkValues())->whereKey($requested->all())->pluck('id');

        if ($channelIds->count() !== $requested->count()) {
            return Response::error('Social account not found.');
        }

        if ($denied = $this->denyUnlessCan($request, 'publishDirectly', $workspace)) {
            return $denied;
        }

        return self::resolved($resolve(ChannelSelection::requested($channelIds->all())));
    }

    private static function resolved(int $count): ResponseFactory
    {
        return Response::structured(['resolved_count' => $count]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'scope' => $schema->string()->enum(collect(ResolveScope::cases())->pluck('value')->all())->required()->description('What to resolve.'),
            'message_id' => $schema->string()->description('The inbox message ID. Required when scope is message or thread.'),
            'conversation_id' => $schema->string()->description('The conversation ID. Required when scope is conversation.'),
            'channels' => $schema->array()->items($schema->string())->description('With scope all or older, only the open messages of these channels (social account UUIDs).'),
            'tab' => $schema->string()->enum(collect(InboxTab::cases())->pluck('value')->all())->description('comments (comments and reviews, the default), mentions (posts by other accounts that mention a channel) or messages (direct messages, one conversation per person).'),
        ];
    }
}
