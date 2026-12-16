<?php

declare(strict_types=1);

namespace App\Enums\Integration;

use App\Enums\AccessToken\McpClient;

enum Integration: string
{
    case ChatGpt = 'chatgpt';
    case Claude = 'claude';
    case N8n = 'n8n';
    case Zapier = 'zapier';
    case Mcp = 'mcp';

    /**
     * @return list<self>
     */
    public static function available(): array
    {
        return collect(self::cases())
            ->filter(fn (self $integration): bool => $integration->isAvailable())
            ->values()
            ->all();
    }

    /**
     * The published Zapier app only talks to TryPost Cloud.
     */
    public function isAvailable(): bool
    {
        if ($this === self::Zapier) {
            return ! config('trypost.self_hosted');
        }

        return true;
    }

    public function mcpClient(): ?McpClient
    {
        return match ($this) {
            self::ChatGpt => McpClient::ChatGpt,
            self::Claude => McpClient::Claude,
            self::Mcp => McpClient::Other,
            self::N8n, self::Zapier => null,
        };
    }
}
