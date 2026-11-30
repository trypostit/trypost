<?php

declare(strict_types=1);

namespace App\Mcp\Tools\ShareLink;

use App\Actions\ShareLink\CreateShareLink;
use App\Enums\ShareLink\Source;
use App\Enums\ShareLink\Type;
use App\Enums\SocialAccount\Platform;
use App\Http\Resources\Api\ShareLinkResource;
use App\Mcp\Concerns\AuthorizesMcpTool;
use App\Models\ShareLink;
use App\Models\Workspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
#[Description('Create a link someone without a TryPost account opens in a browser to connect their own social channels to the current workspace (for example an agency client). The link works for as many channels as they want until it expires (expires_in seconds: 3600, 86400 or 604800; default 3600) or is revoked. Pass platforms to limit it to some networks; with one network the link goes straight to that network. Returns the url to send. Poll get-share-link-tool to see which channels were connected.')]
class CreateShareLinkTool extends Tool
{
    use AuthorizesMcpTool;

    public function handle(Request $request): Response|ResponseFactory
    {
        $workspace = $this->authorizeCurrentWorkspace($request, 'manageAccounts');

        if (! $workspace instanceof Workspace) {
            return $workspace;
        }

        $validated = $request->validate([
            'type' => ['required', Rule::enum(Type::class)],
            'label' => ['nullable', 'string', 'max:255'],
            'expires_in' => ['nullable', 'integer', Rule::in(ShareLink::EXPIRY_OPTIONS_SECONDS)],
            'platforms' => ['nullable', 'array'],
            'platforms.*' => ['string', 'distinct', Rule::in(array_column(Platform::connectableOptions(), 'value'))],
        ]);

        $link = CreateShareLink::execute($workspace, $request->user(), Source::Mcp, $validated);

        return Response::structured(ShareLinkResource::make($link->load('socialAccounts'))->resolve());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->enum(array_column(Type::cases(), 'value'))->required()->description('What the link shares. channel_connection lets the recipient connect their channels.'),
            'label' => $schema->string()->description('A name only the workspace team sees, such as the client name.'),
            'expires_in' => $schema->integer()->enum(ShareLink::EXPIRY_OPTIONS_SECONDS)->description('Seconds the link works for. Defaults to 3600.'),
            'platforms' => $schema->array()->items($schema->string()->enum(array_column(Platform::connectableOptions(), 'value')))->description('Networks the recipient may connect. Leave empty for every network.'),
        ];
    }
}
