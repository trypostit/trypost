<?php

declare(strict_types=1);

namespace App\Support\Analytics;

use App\Enums\SocialAccount\Platform;
use App\Jobs\Analytics\VerifyYouTubeChannel;
use App\Models\SocialAccount;

/**
 * YouTube's API policy allows stored YouTube data for 30 days without a
 * verified read; a daily expiry at 29 never passes it.
 */
class YouTubeDataLifetime
{
    public const int DAYS = 29;

    /**
     * A reconnect proves access, not that the stored videos still exist, so a
     * channel that still holds data keeps its deadline and is verified at once.
     */
    public static function connected(SocialAccount $account): void
    {
        if ($account->platform !== Platform::YouTube) {
            return;
        }

        $expiresAt = SocialAccount::query()->whereKey($account->id)->value('stored_data_expires_at');

        if (blank($expiresAt)) {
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
