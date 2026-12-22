<?php

declare(strict_types=1);

namespace App\Support\Analytics;

use App\Enums\SocialAccount\Platform;
use App\Jobs\Analytics\VerifyYouTubeChannel;
use App\Models\AnalyticsPublication;
use App\Models\SocialAccount;

/**
 * YouTube's API policy allows stored YouTube data for 30 days without a
 * verified read; a daily expiry at 28 stays inside it even when one run is missed.
 */
class YouTubeDataLifetime
{
    public const int DAYS = 28;

    /**
     * A reconnect proves access, not that the stored videos still exist, so a
     * channel that still holds videos keeps its deadline and is verified at once.
     */
    public static function connected(SocialAccount $account): void
    {
        if ($account->platform !== Platform::YouTube) {
            return;
        }

        $holdsVideos = AnalyticsPublication::query()->forProviderIdentity($account)->exists();

        if (! $holdsVideos) {
            self::renew($account);

            return;
        }

        VerifyYouTubeChannel::dispatch($account->id)->afterCommit();
    }

    public static function renew(SocialAccount $account): void
    {
        if ($account->platform !== Platform::YouTube) {
            return;
        }

        SocialAccount::query()->whereKey($account->id)->toBase()->update([
            'stored_data_expires_at' => now()->addDays(self::DAYS),
        ]);
    }
}
