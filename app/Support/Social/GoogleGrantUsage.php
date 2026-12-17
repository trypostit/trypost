<?php

declare(strict_types=1);

namespace App\Support\Social;

use App\Enums\SocialAccount\GoogleService;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Cache;

/**
 * Revoking any Google token drops the user's whole grant to TryPost's Google Cloud project,
 * so a grant is in use while a channel holds a token for that Google user or one is being connected.
 * A token-expired channel counts: it may still come back on the next connection check.
 */
class GoogleGrantUsage
{
    /** @var list<Platform> */
    public const array PLATFORMS = [Platform::YouTube, Platform::GoogleBusiness];

    public const int PENDING_MINUTES = PendingConnection::TTL_MINUTES + 5;

    private const array HOLDING_STATUSES = [Status::Connected, Status::TokenExpired];

    public static function markPending(string $googleUserId): void
    {
        Cache::put(self::pendingKey($googleUserId), true, now()->addMinutes(self::PENDING_MINUTES));
    }

    public static function isPending(string $googleUserId): bool
    {
        return Cache::has(self::pendingKey($googleUserId));
    }

    public static function isUsed(string $googleUserId): bool
    {
        return filled(self::servicesUsing($googleUserId));
    }

    /** @return list<GoogleService> */
    public static function servicesUsing(string $googleUserId): array
    {
        $channels = SocialAccount::query()
            ->whereIn('platform', self::PLATFORMS)
            ->whereIn('status', self::HOLDING_STATUSES)
            ->whereNotNull('refresh_token')
            ->where('meta->google_user_id', $googleUserId)
            ->get(['id', 'platform', 'refresh_token'])
            ->filter(fn (SocialAccount $channel): bool => filled($channel->refresh_token))
            ->map(fn (SocialAccount $channel): GoogleService => GoogleService::fromPlatform($channel->platform))
            ->unique()
            ->values();

        if (self::isPending($googleUserId)) {
            $channels->prepend(GoogleService::PendingConnection);
        }

        return $channels->all();
    }

    private static function pendingKey(string $googleUserId): string
    {
        return "google-grant-pending:{$googleUserId}";
    }
}
