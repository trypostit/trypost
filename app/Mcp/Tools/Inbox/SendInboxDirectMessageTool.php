<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Inbox;

use App\Actions\Inbox\SendInboxDirectMessage;
use App\Enums\Inbox\ConversationKind;
use App\Features\Inbox;
use App\Http\Resources\Api\InboxMessageResource;
use App\Mcp\Attributes\RequiresFeature;
use App\Mcp\Concerns\AuthorizesMcpTool;
use App\Mcp\Concerns\RegistersWithRequiredFeature;
use App\Models\InboxConversation;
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
#[Description('Send a direct message as the channel to the person of a direct message conversation (kind direct_message, from list-inbox-conversations-tool with tab messages): Instagram, Facebook Messenger, Bluesky, Mastodon (as a private mention) or X. It is delivered to the person on the network and cannot be taken back. It is queued: the returned message has delivery_status sending, then sent or failed (a failed one with can_retry true can be sent again with retry-inbox-message-tool). Text only, no media; the text is trimmed and must fit the network: Instagram 1000 bytes, Messenger 2000 characters, Bluesky 1000 characters, X 10000 characters, Mastodon the channel\'s max_content_length from list-social-accounts-tool, counting the person\'s @handle, which is added in front when the text does not mention them. Instagram and Messenger accept a message only within 24 hours of the person\'s last message (reply_window_ends_at); a conversation the person never wrote in accepts none there. can_send_message on the conversation says whether the caller can send now. Refused when the channel\'s connection expired or it was connected without permission to send messages (a workspace admin reconnects it). On TryPost Cloud an X direct message is paid from the account\'s balance when it is sent, and it is refused while the account owner has not turned on the X channel\'s Inbox in the TryPost app or the balance does not cover it. The account sends at most 60 replies, direct messages and retries a minute across every member, token and app (the web, the API and MCP); past that it is refused until the minute passes, with the seconds to wait. Needs a member who publishes directly (not one whose posts need approval; get-workspace-tool tells which applies). A refusal comes back as a tool error whose message says why.')]
class SendInboxDirectMessageTool extends Tool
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
            'text' => ['required', 'string', 'max:'.Post::CONTENT_MAX_LENGTH],
        ]);

        $conversation = InboxConversation::query()
            ->visibleIn($workspace)
            ->where('kind', ConversationKind::DirectMessage->value)
            ->find(data_get($validated, 'conversation_id'));

        if (! $conversation) {
            return Response::error('Inbox conversation not found.');
        }

        if ($denied = $this->denyUnlessCan($request, 'sendDirectMessage', $conversation, 'Inbox conversation not found.')) {
            return $denied;
        }

        try {
            $message = SendInboxDirectMessage::execute($conversation, $request->user(), (string) data_get($validated, 'text'));
        } catch (ValidationException $exception) {
            return Response::error((string) collect($exception->errors())->flatten()->first());
        }

        return Response::structured((new InboxMessageResource($message))->resolve());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'conversation_id' => $schema->string()->format('uuid')->required()->description('The id (UUID) of a direct message conversation (kind direct_message), from list-inbox-conversations-tool with tab messages.'),
            'text' => $schema->string()->max(Post::CONTENT_MAX_LENGTH)->required()->description('The message text, plain text. Must fit the network\'s limit (see the tool description).'),
        ];
    }
}
