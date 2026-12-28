<?php

declare(strict_types=1);

namespace App\Mcp\Tools\SavedReply;

use App\Actions\SavedReply\ListSavedReplies;
use App\Features\Inbox;
use App\Http\Resources\Api\SavedReplyResource;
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
#[Description('List the saved replies of the current workspace, newest first: reusable answers for the inbox, shared by every member. Each saved reply has id, name, content, created_at and updated_at (UTC, Y-m-d H:i:s). The content may use {name}, {first_name} and {username}, which the TryPost inbox fills in with the person being answered when a member inserts the reply; the reply and direct message tools send text as it is, so replace them yourself before sending. Optional search matches the name or the content. Paginated with the app page size: pass page; the response carries total, per_page, current_page and last_page. Needs a member who publishes directly (not one whose posts need approval; get-workspace-tool tells which applies).')]
class ListSavedRepliesTool extends Tool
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

        $savedReplies = ListSavedReplies::execute($workspace, Str::trim((string) data_get($validated, 'search')))
            ->paginate((int) config('app.pagination.default'), page: (int) data_get($validated, 'page', 1));

        return Response::structured([
            'saved_replies' => SavedReplyResource::collection($savedReplies->items())->resolve(),
            'total' => $savedReplies->total(),
            'per_page' => $savedReplies->perPage(),
            'current_page' => $savedReplies->currentPage(),
            'last_page' => $savedReplies->lastPage(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->max(255)->description('Only saved replies whose name or content contains this text, up to 255 characters.'),
            'page' => $schema->integer()->min(1)->default(1)->description('Page number, from 1.'),
        ];
    }
}
