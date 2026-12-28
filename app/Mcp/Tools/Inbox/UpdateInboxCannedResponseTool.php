<?php

declare(strict_types=1);

namespace App\Mcp\Tools\SavedReply;

use App\Actions\SavedReply\UpdateSavedReply;
use App\Features\Inbox;
use App\Http\Resources\Api\SavedReplyResource;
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
#[Description('Replace the name and the text of a saved reply, by its saved_reply_id from list-saved-replies-tool; both are required, so send the current value of the one that does not change. The change applies for every member. Returns the saved reply. Needs a member who publishes directly (not one whose posts need approval; get-workspace-tool tells which applies). A refusal comes back as a tool error whose message says why.')]
class UpdateSavedReplyTool extends Tool
{
    use AuthorizesMcpTool;
    use RegistersWithRequiredFeature;

    public function handle(Request $request): Response|ResponseFactory
    {
        $workspace = $this->authorizeCurrentWorkspace($request, 'publishDirectly');

        if (! $workspace instanceof Workspace) {
            return $workspace;
        }

        $savedReply = $workspace->savedReplies()->find(data_get($request->validate(['saved_reply_id' => ['required', 'string', 'uuid']]), 'saved_reply_id'));

        if (! $savedReply) {
            return Response::error('Saved reply not found.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'content' => ['required', 'string', 'max:1000'],
        ]);

        return Response::structured((new SavedReplyResource(UpdateSavedReply::execute($savedReply, $validated)))->resolve());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'saved_reply_id' => $schema->string()->format('uuid')->required()->description('The saved reply id (UUID), from list-saved-replies-tool.'),
            'name' => $schema->string()->max(100)->required()->description('The new name, up to 100 characters.'),
            'content' => $schema->string()->max(1000)->required()->description('The new reply text, plain text up to 1000 characters. May use {name}, {first_name} and {username}.'),
        ];
    }
}
