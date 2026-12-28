<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Inbox;

use App\Actions\Inbox\CreateInboxCannedResponse;
use App\Features\Inbox;
use App\Http\Resources\Api\InboxCannedResponseResource;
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
#[IsDestructive(false)]
#[IsOpenWorld(false)]
#[Description('Create a canned response for the current workspace\'s inbox, shared by every member: a name (up to 100 characters) and the reply text (up to 1000 characters). The content may use {name}, {first_name} and {username}, which the TryPost inbox fills in with the person being answered when a member inserts the reply; the reply and direct message tools send text as it is, so replace them yourself before sending. Returns the canned response (id, name, content, created_at, updated_at). Needs a member who publishes directly (not one whose posts need approval; get-workspace-tool tells which applies). A refusal comes back as a tool error whose message says why.')]
class CreateInboxCannedResponseTool extends Tool
{
    use AuthorizesMcpTool;
    use RegistersWithRequiredFeature;

    public function handle(Request $request): Response|ResponseFactory
    {
        $workspace = $this->authorizeCurrentWorkspace($request, 'publishDirectly');

        if (! $workspace instanceof Workspace) {
            return $workspace;
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'content' => ['required', 'string', 'max:1000'],
        ]);

        $cannedResponse = CreateInboxCannedResponse::execute($workspace, $validated);

        return Response::structured((new InboxCannedResponseResource($cannedResponse))->resolve());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->max(100)->required()->description('The canned response name, up to 100 characters.'),
            'content' => $schema->string()->max(1000)->required()->description('The reply text, plain text up to 1000 characters. May use {name}, {first_name} and {username}.'),
        ];
    }
}
