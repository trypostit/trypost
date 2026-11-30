<?php

declare(strict_types=1);

namespace App\Services\Social\Telegram;

use Illuminate\Support\Facades\Cache;

/**
 * How a `/connect` code started from a share link ended, kept for the client's
 * page to poll: a guest cannot listen on the workspace's private channel.
 */
class TelegramConnectResult
{
    private const int TTL_MINUTES = 15;

    public static function connected(string $nonce, string $accountId): void
    {
        Cache::put(self::key($nonce), ['status' => 'connected', 'account_id' => $accountId], now()->addMinutes(self::TTL_MINUTES));
    }

    public static function failed(string $nonce, string $reason): void
    {
        Cache::put(self::key($nonce), ['status' => 'failed', 'reason' => $reason], now()->addMinutes(self::TTL_MINUTES));
    }

    /**
     * @return array{status: string, account_id?: string, reason?: string}
     */
    public static function for(string $nonce): array
    {
        return Cache::get(self::key($nonce), ['status' => 'pending']);
    }

    private static function key(string $nonce): string
    {
        return "telegram:connect:result:{$nonce}";
    }
}
