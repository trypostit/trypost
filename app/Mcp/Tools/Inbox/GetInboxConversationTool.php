<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Inbox;

use App\Actions\Inbox\ListConversationThreads;
use App\Actions\Inbox\ShowInboxConversation;
use App\Features\Inbox;
use App\Http\Resources\Api\InboxConversationResource;
use App\Http\Resources\Api\InboxMessageResource;
use App\Mcp\Attributes\RequiresFeature;
use App\Mcp\Concerns\AuthorizesMcpTool;
use App\Mcp\Concerns\RegistersWithRequiredFeature;
use App\Models\InboxConversation;
use App\Models\Workspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[RequiresFeature(Inbox::class)]
#[IsReadOnly(true)]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
#[Description('Get one inbox conversation of any tab, by the conversation_id from list-inbox-conversations-tool (or from a message of list-inbox-messages-tool), with the fields of the list plus answered_count, and one page of its messages in messages: the top-level messages newest first, each with the replies under it in thread, oldest first. Messages the network removed are left out. A direct message conversation has no threads: each message is its own row. Each message has id (the message_id the reply, resolve, unresolve and retry tools take), conversation_id, parent_id, root_id, direction (inbound from people, outbound from the channel), author, body, media, platform_url, platform_created_at, is_open (inbound and not answered, resolved or removed yet), answered_at, resolved_at, accepts_replies and, on what the channel sent, delivery_status (sending, sent or failed), delivery_error and delivery_error_code (why it failed), can_retry and sent_by (the member who sent it); a direct message adds content and reactions, a Google Business review reply adds review_reply_state (pending, approved or rejected) and rejection_reason. A conversation of another workspace, or of a tab or network turned off, is not found. Any member of the workspace can read it. Paginated with the app page size: pass page; the response carries total, per_page, current_page and last_page.')]
class GetInboxConversationTool extends Tool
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
            'conversation_id' => ['required', 'string', 'uuid'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $conversationId = data_get($validated, 'conversation_id');

        $conversation = InboxConversation::query()->visibleIn($workspace)->find($conversationId);

        if (! $conversation) {
            return Response::error('Inbox conversation not found.');
        }

        if ($denied = $this->denyUnlessCan($request, 'view', $conversation, 'Inbox conversation not found.')) {
            return $denied;
        }

        $threads = ListConversationThreads::execute($conversation)
            ->paginate((int) config('app.pagination.default'), page: (int) data_get($validated, 'page', 1));

        return Response::structured([
            ...(new InboxConversationResource(ShowInboxConversation::execute($conversation)))->resolve(),
            'messages' => InboxMessageResource::collection($threads->items())->resolve(),
            'total' => $threads->total(),
            'per_page' => $threads->perPage(),
            'current_page' => $threads->currentPage(),
            'last_page' => $threads->lastPage(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'conversation_id' => $schema->string()->format('uuid')->required()->description('The inbox conversation id (UUID), from list-inbox-conversations-tool.'),
            'page' => $schema->integer()->min(1)->default(1)->description('Page number of the top-level messages, from 1.'),
        ];
    }
}
