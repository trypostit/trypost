<?php

declare(strict_types=1);

namespace App\Actions\SocialAccount;

use App\Actions\Analytics\MoveAnalyticsIdentity;
use App\Models\SocialAccount;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class AdoptPinterestAccountId
{
    /**
     * Pinterest's Socialite provider reported the username as the user id
     * before 5.0, and a username can change hands. A channel connected before
     * then moves to the stable account id the next time Pinterest names it,
     * with its analytics. A channel of the workspace already holding that id
     * keeps it, and this one stays as it is.
     */
    public static function execute(SocialAccount $account, string $accountId): void
    {
        $previousPlatformUserId = (string) $account->platform_user_id;

        if (blank($accountId) || $previousPlatformUserId === $accountId) {
            return;
        }

        try {
            DB::transaction(function () use ($account, $accountId, $previousPlatformUserId): void {
                $stored = SocialAccount::query()->lockForUpdate()->findOrFail($account->getKey());

                if ((string) $stored->platform_user_id !== $previousPlatformUserId) {
                    return;
                }

                $stored->platform_user_id = $accountId;
                SocialAccount::withoutTimestamps(fn () => $stored->saveQuietly());

                app(MoveAnalyticsIdentity::class)->handle($stored, $previousPlatformUserId);
            });
        } catch (UniqueConstraintViolationException) {
            return;
        }

        $account->refresh();
    }
}
