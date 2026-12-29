<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Inbox;

use App\Actions\Inbox\ReplyToInboxMessage;
use App\Features\Inbox;
use App\Http\Resources\Api\InboxMessageResource;
use App\Mcp\Attributes\RequiresFeature;
use App\Mcp\Concerns\AuthorizesMcpTool;
use App\Mcp\Concerns\RegistersWithRequiredFeature;
use App\Models\InboxMessage;
use App\Models\Post;
use App\Models\Workspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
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
#[IsOpenWorld(true)]
#[Description('Reply as the channel to an inbound comment, review or mention, by its message_id from get-inbox-conversation-tool or list-inbox-messages-tool (a message inside a thread can be answered too). The reply is published on the channel\'s network and cannot be taken back from here. It is queued: the returned message has delivery_status sending, then sent or failed (read it again with get-inbox-conversation-tool; a failed one with can_retry true can be sent again with retry-inbox-message-tool). Text only, no media; the text is trimmed and must fit the network: the channel\'s max_content_length from list-social-accounts-tool, 10000 characters on YouTube, 4096 bytes on a Google Business review. A Google Business review keeps one reply, so a new one replaces the previous. Refused for a direct message (use send-inbox-direct-message-tool), a message the channel sent, a message removed on the network, an Instagram post the channel was only tagged in (accepts_replies false) and a channel whose connection expired (a workspace admin reconnects it). On TryPost Cloud an X reply is paid from the account\'s balance when it is sent, and it is refused while the account owner has not turned on the X channel\'s Inbox in the TryPost app or the balance does not cover it. The account sends at most 60 replies, direct messages and retries a minute across every member, token and app (the web, the API and MCP); past that it is refused until the minute passes, with the seconds to wait. Needs a member who publishes directly (not one whose posts need approval; get-workspace-tool tells which applies). A refusal comes back as a tool error whose message says why.')]
class ReplyToInboxMessageTool extends Tool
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
            'message_id' => ['required', 'string', 'uuid'],
            'text' => ['required', 'string', 'max:'.Post::CONTENT_MAX_LENGTH],
        ]);

        $message = InboxMessage::query()
            ->visibleIn($workspace)
            ->find(data_get($validated, 'message_id'));

        if (! $message) {
            return Response::error('Inbox message not found.');
        }

        if ($denied = $this->denyUnlessCan($request, 'reply', $message, 'Inbox message not found.')) {
            return $denied;
        }

        try {
            $reply = ReplyToInboxMessage::execute($message, $request->user(), (string) data_get($validated, 'text'));
        } catch (ValidationException $exception) {
            return Response::error((string) collect($exception->errors())->flatten()->first());
        }

        return Response::structured((new InboxMessageResource($reply))->resolve());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'message_id' => $schema->string()->format('uuid')->required()->description('The id (UUID) of the inbound comment, review or mention to reply to.'),
            'text' => $schema->string()->max(Post::CONTENT_MAX_LENGTH)->required()->description('The reply text, plain text. Must fit the network\'s limit (see the tool description); canned responses from list-inbox-canned-responses-tool can be used, with their {name}, {first_name} and {username} replaced by you first.'),
        ];
    }
}
