<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Inbox;

use App\Actions\Inbox\ListInboxCannedResponses;
use App\Features\Inbox;
use App\Http\Resources\Api\InboxCannedResponseResource;
use App\Mcp\Attributes\RequiresFeature;
use App\Mcp\Concerns\AuthorizesMcpTool;
use App\Mcp\Concerns\RegistersWithRequiredFeature;
use App\Models\Workspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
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
#[Description('List the canned responses of the current workspace, newest first: reusable answers for the inbox, shared by every member. Each canned response has id, name, content, created_at and updated_at (UTC, Y-m-d H:i:s). The content may use {name}, {first_name} and {username}, which the TryPost inbox fills in with the person being answered when a member inserts the reply; the reply and direct message tools send text as it is, so replace them yourself before sending. Optional search matches the name or the content. Paginated with the app page size: pass page; the response carries total, per_page, current_page and last_page. Needs a member who publishes directly (not one whose posts need approval; get-workspace-tool tells which applies).')]
class ListInboxCannedResponsesTool extends Tool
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
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $cannedResponses = ListInboxCannedResponses::execute($workspace, Str::trim((string) data_get($validated, 'search')))
            ->paginate((int) config('app.pagination.default'), page: (int) data_get($validated, 'page', 1));

        return Response::structured([
            'canned_responses' => InboxCannedResponseResource::collection($cannedResponses->items())->resolve(),
            'total' => $cannedResponses->total(),
            'per_page' => $cannedResponses->perPage(),
            'current_page' => $cannedResponses->currentPage(),
            'last_page' => $cannedResponses->lastPage(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->max(255)->description('Only canned responses whose name or content contains this text, up to 255 characters.'),
            'page' => $schema->integer()->min(1)->default(1)->description('Page number, from 1.'),
        ];
    }
}
