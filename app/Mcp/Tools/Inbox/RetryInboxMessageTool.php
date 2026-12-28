<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Inbox;

use App\Actions\Inbox\RetryOutboundInboxMessage;
use App\Features\Inbox;
use App\Http\Resources\Api\InboxMessageResource;
use App\Mcp\Attributes\RequiresFeature;
use App\Mcp\Concerns\AuthorizesMcpTool;
use App\Mcp\Concerns\RegistersWithRequiredFeature;
use App\Models\InboxMessage;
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
#[Description('Send again a reply or direct message the channel sent that failed (delivery_status failed and can_retry true), by its message_id. It goes back to delivery_status sending and is published on the channel\'s network again; the returned message shows it. Refused when it did not fail; when it may already have gone out (delivery_error_code delivery_unconfirmed: check on the network and send a new one if it is missing); when the channel\'s connection expired; and, for a direct message on Instagram or Messenger, once the conversation\'s reply_window_ends_at has passed. On TryPost Cloud an X reply or direct message is paid from the account\'s balance when it is sent, and it is refused while the account owner has not turned on the X channel\'s Inbox in the TryPost app or the balance does not cover it. The account sends at most 60 replies, direct messages and retries a minute across every member, token and app (the web, the API and MCP); past that it is refused until the minute passes, with the seconds to wait. Needs a member who publishes directly (not one whose posts need approval; get-workspace-tool tells which applies). A refusal comes back as a tool error whose message says why.')]
class RetryInboxMessageTool extends Tool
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
        ]);

        $message = InboxMessage::query()
            ->with('parent')
            ->visibleIn($workspace)
            ->find(data_get($validated, 'message_id'));

        if (! $message) {
            return Response::error('Inbox message not found.');
        }

        if ($denied = $this->denyUnlessCan($request, 'reply', $message->parent ?? $message, 'Inbox message not found.')) {
            return $denied;
        }

        try {
            $retried = RetryOutboundInboxMessage::execute($message, $request->user());
        } catch (ValidationException $exception) {
            return Response::error((string) collect($exception->errors())->flatten()->first());
        }

        return Response::structured((new InboxMessageResource($retried))->resolve());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'message_id' => $schema->string()->format('uuid')->required()->description('The id (UUID) of the failed reply or direct message to send again.'),
        ];
    }
}
