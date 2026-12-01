<?php

declare(strict_types=1);

namespace App\Actions\Admin\User\Profile;

use App\Actions\AccessToken\ListConnectedMcpClients;
use App\Models\AccessToken;
use App\Models\MediaSourceConnection;
use App\Models\User;
use App\Models\Webhook;
use App\Models\Workspace;
use Illuminate\Support\Uri;

class BuildIntegrations
{
    /** @return array<string, mixed> */
    public static function execute(User $user): array
    {
        return [
            'api_keys' => AccessToken::query()
                ->where('user_id', $user->id)
                ->personalAccessApiKey()
                ->with('workspace')
                ->latest()
                ->get()
                ->map(fn (AccessToken $token): array => [
                    'id' => $token->id,
                    'name' => $token->name,
                    'workspace_name' => $token->workspace?->name,
                    'revoked' => $token->revoked,
                    'created_at' => $token->created_at?->toIso8601String(),
                    'last_used_at' => $token->last_used_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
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
            'webhooks' => Webhook::query()
                ->whereIn('workspace_id', $user->workspaces()->select('workspaces.id'))
                ->with('workspace')
                ->latest()
                ->get()
                ->map(fn (Webhook $webhook): array => [
                    'id' => $webhook->id,
                    'host' => Uri::of($webhook->endpoint)->host(),
                    'events' => collect($webhook->events)->values()->all(),
                    'status' => $webhook->status->value,
                    'workspace_name' => $webhook->workspace?->name,
                    'consecutive_failures' => (int) $webhook->consecutive_failures,
                ])
                ->values()
                ->all(),
            'media_sources' => $user->mediaSourceConnections()
                ->latest()
                ->get()
                ->map(fn (MediaSourceConnection $connection): array => [
                    'id' => $connection->id,
                    'source' => $connection->source->value,
                    'label' => $connection->source->label(),
                    'connected_at' => $connection->created_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
        ];
    }
}
