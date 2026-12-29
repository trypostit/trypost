<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Inbox;

use App\Actions\Inbox\DeleteInboxCannedResponse;
use App\Features\Inbox;
use App\Mcp\Attributes\RequiresFeature;
use App\Mcp\Concerns\AuthorizesMcpTool;
use App\Mcp\Concerns\RegistersWithRequiredFeature;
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
#[IsReadOnly(false)]
#[IsDestructive(true)]
#[IsOpenWorld(false)]
#[Description('Delete a canned response, by its canned_response_id from list-inbox-canned-responses-tool, for every member of the workspace; no tool brings it back. Replies already sent with it are not affected. Returns deleted true. Needs a member who publishes directly (not one whose posts need approval; get-workspace-tool tells which applies). A refusal comes back as a tool error whose message says why.')]
class DeleteInboxCannedResponseTool extends Tool
{
    use AuthorizesMcpTool;
    use RegistersWithRequiredFeature;

    public function handle(Request $request): Response|ResponseFactory
    {
        $workspace = $this->authorizeCurrentWorkspace($request, 'publishDirectly');

        if (! $workspace instanceof Workspace) {
            return $workspace;
        }

        $validated = $request->validate(['canned_response_id' => ['required', 'string', 'uuid']]);

        $cannedResponse = $workspace->inboxCannedResponses()->find(data_get($validated, 'canned_response_id'));

        if (! $cannedResponse) {
            return Response::error('Canned response not found.');
        }

        DeleteInboxCannedResponse::execute($cannedResponse);

        return Response::structured(['deleted' => true]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'canned_response_id' => $schema->string()->format('uuid')->required()->description('The canned response id (UUID) to delete, from list-inbox-canned-responses-tool.'),
        ];
    }
}
