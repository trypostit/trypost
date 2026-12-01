<?php

declare(strict_types=1);

namespace App\Actions\Admin\User\Profile;

use App\Actions\AccessToken\ListConnectedMcpClients;
use App\Http\Resources\Admin\ApiKeyResource;
use App\Http\Resources\Admin\MediaSourceConnectionResource;
use App\Http\Resources\Admin\WebhookResource;
use App\Models\AccessToken;
use App\Models\User;
use App\Models\Webhook;
use App\Models\Workspace;

class BuildIntegrations
{
    /** @return array<string, mixed> */
    public static function execute(User $user): array
    {
        $apiKeys = AccessToken::query()
            ->where('user_id', $user->id)
            ->personalAccessApiKey()
            ->with('workspace')
            ->latest()
            ->get();

        $webhooks = Webhook::query()
            ->whereIn('workspace_id', $user->workspaces()->select('workspaces.id'))
            ->with('workspace')
            ->latest()
            ->get();

        return [
            'api_keys' => ApiKeyResource::collection($apiKeys)->resolve(),
            'mcp_apps' => $user->workspaces()
                ->get()
                ->flatMap(fn (Workspace $workspace): array => collect(ListConnectedMcpClients::forUser($user, $workspace))
                    ->map(fn (array $client): array => [
                        'id' => "{$workspace->id}:{$client['client_id']}",
                        'client' => $client['name'],
                        'workspace_name' => $workspace->name,
                        'last_used_at' => $client['last_used_at']?->toIso8601String(),
                    ])
                    ->all())
                ->sortByDesc('last_used_at')
                ->values()
                ->all(),
            'webhooks' => WebhookResource::collection($webhooks)->resolve(),
            'media_sources' => MediaSourceConnectionResource::collection($user->mediaSourceConnections()->latest()->get())->resolve(),
        ];
    }
}
