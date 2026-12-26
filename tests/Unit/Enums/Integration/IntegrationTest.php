<?php

declare(strict_types=1);

use App\Enums\AccessToken\McpClient;
use App\Enums\Integration\Integration;

test('each AI follows its own MCP client, other apps follow any, and API key ones follow none', function (Integration $integration, array $followed): void {
    expect(collect(McpClient::cases())->filter(fn (McpClient $client): bool => $integration->follows($client))->values()->all())
        ->toBe($followed);
})->with([
    'ChatGPT' => [Integration::ChatGpt, [McpClient::ChatGpt]],
    'Claude' => [Integration::Claude, [McpClient::Claude]],
    'n8n' => [Integration::N8n, []],
    'Zapier' => [Integration::Zapier, []],
    'other MCP apps' => [Integration::Mcp, McpClient::cases()],
]);
