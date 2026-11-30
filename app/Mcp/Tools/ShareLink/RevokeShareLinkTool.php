<?php

declare(strict_types=1);

namespace App\Mcp\Tools\ShareLink;

use App\Actions\ShareLink\RevokeShareLink;
use App\Http\Resources\Api\ShareLinkResource;
use App\Mcp\Concerns\AuthorizesMcpTool;
use App\Models\ShareLink;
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

#[IsReadOnly(false)]
#[IsDestructive(true)]
#[IsOpenWorld(false)]
#[Description('Revoke a share link so it stops working at once. Channels already connected through it stay connected.')]
class RevokeShareLinkTool extends Tool
{
    use AuthorizesMcpTool;

    public function handle(Request $request): Response|ResponseFactory
    {
        $workspace = $this->authorizeCurrentWorkspace($request, 'manageAccounts');

        if (! $workspace instanceof Workspace) {
            return $workspace;
        }

        $validated = $request->validate(['share_link_id' => ['required', 'string', 'uuid']]);

        $link = ShareLink::query()->where('workspace_id', $workspace->id)->find(data_get($validated, 'share_link_id'));

        if (blank($link)) {
            return Response::error('Share link not found.');
        }

        return Response::structured(ShareLinkResource::make(RevokeShareLink::execute($link)->load('socialAccounts'))->resolve());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'share_link_id' => $schema->string()->required()->description('The share link ID to revoke.'),
        ];
    }
}
