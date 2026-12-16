<?php

declare(strict_types=1);

use App\Enums\AccessToken\McpClient;
use App\Enums\Integration\Integration;

test('each integration follows its own MCP client, and API key ones follow none', function (Integration $integration, ?McpClient $client) {
    expect($integration->mcpClient())->toBe($client);
})->with([
    'ChatGPT' => [Integration::ChatGpt, McpClient::ChatGpt],
    'Claude' => [Integration::Claude, McpClient::Claude],
    'n8n' => [Integration::N8n, null],
    'Zapier' => [Integration::Zapier, null],
    'other MCP apps' => [Integration::Mcp, McpClient::Other],
]);
