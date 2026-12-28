<?php

declare(strict_types=1);

namespace App\Mcp\Tools\SavedReply;

use App\Actions\SavedReply\DeleteSavedReply;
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
#[Description('Delete a saved reply, by its saved_reply_id from list-saved-replies-tool, for every member of the workspace; no tool brings it back. Replies already sent with it are not affected. Returns deleted true. Needs a member who publishes directly (not one whose posts need approval; get-workspace-tool tells which applies). A refusal comes back as a tool error whose message says why.')]
class DeleteSavedReplyTool extends Tool
{
    use AuthorizesMcpTool;
    use RegistersWithRequiredFeature;

    public function handle(Request $request): Response|ResponseFactory
    {
        $workspace = $this->authorizeCurrentWorkspace($request, 'publishDirectly');

        if (! $workspace instanceof Workspace) {
            return $workspace;
        }

        $validated = $request->validate(['saved_reply_id' => ['required', 'string', 'uuid']]);

        $savedReply = $workspace->savedReplies()->find(data_get($validated, 'saved_reply_id'));

        if (! $savedReply) {
            return Response::error('Saved reply not found.');
        }

        DeleteSavedReply::execute($savedReply);

        return Response::structured(['deleted' => true]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'saved_reply_id' => $schema->string()->format('uuid')->required()->description('The saved reply id (UUID) to delete, from list-saved-replies-tool.'),
        ];
    }
}
