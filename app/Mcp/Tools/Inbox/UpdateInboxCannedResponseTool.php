<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Inbox;

use App\Actions\Inbox\UpdateInboxCannedResponse;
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
#[IsDestructive(true)]
#[IsOpenWorld(false)]
#[Description('Replace the name and the text of a canned response, by its canned_response_id from list-inbox-canned-responses-tool; both are required, so send the current value of the one that does not change. The change applies for every member. Returns the canned response. Needs a member who publishes directly (not one whose posts need approval; get-workspace-tool tells which applies). A refusal comes back as a tool error whose message says why.')]
class UpdateInboxCannedResponseTool extends Tool
{
    use AuthorizesMcpTool;
    use RegistersWithRequiredFeature;

    public function handle(Request $request): Response|ResponseFactory
    {
        $workspace = $this->authorizeCurrentWorkspace($request, 'publishDirectly');

        if (! $workspace instanceof Workspace) {
            return $workspace;
        }

        $cannedResponse = $workspace->inboxCannedResponses()->find(data_get($request->validate(['canned_response_id' => ['required', 'string', 'uuid']]), 'canned_response_id'));

        if (! $cannedResponse) {
            return Response::error('Canned response not found.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'content' => ['required', 'string', 'max:1000'],
        ]);

        return Response::structured((new InboxCannedResponseResource(UpdateInboxCannedResponse::execute($cannedResponse, $validated)))->resolve());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'canned_response_id' => $schema->string()->format('uuid')->required()->description('The canned response id (UUID), from list-inbox-canned-responses-tool.'),
            'name' => $schema->string()->max(100)->required()->description('The new name, up to 100 characters.'),
            'content' => $schema->string()->max(1000)->required()->description('The new reply text, plain text up to 1000 characters. May use {name}, {first_name} and {username}.'),
        ];
    }
}
