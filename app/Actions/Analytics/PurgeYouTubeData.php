<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Enums\SocialAccount\Platform;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsSyncState;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Publications\YouTubePublicationCollector;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PurgeYouTubeData
{
    public static function forChannel(SocialAccount $account): void
    {
        if ($account->platform !== Platform::YouTube) {
            return;
        }

        $identity = [
            'workspace_id' => $account->workspace_id,
            'network' => Platform::YouTube->network(),
            'platform_user_id' => $account->platform_user_id,
        ];

        AnalyticsPublication::query()->where($identity)->delete();
        AnalyticsAccountDailySnapshot::query()->where($identity)->delete();
        AnalyticsSyncState::query()->where($identity)->delete();

        Cache::forget(YouTubePublicationCollector::uploadsPlaylistCacheKey($account));

        self::deleteAvatar($account);
    }

    private static function deleteAvatar(SocialAccount $account): void
    {
        $path = $account->getRawOriginal('avatar_url');

        if (blank($path)) {
            return;
        }

        Post::query()->where('social_account_id', $account->id)->toBase()->update(['platform_avatar' => null]);
        SocialAccount::query()->whereKey($account->id)->toBase()->update(['avatar_url' => null]);

        if (self::avatarStillUsed($account, $path)) {
            return;
        }

        DB::afterCommit(fn () => Storage::delete($path));
    }

    private static function avatarStillUsed(SocialAccount $account, string $path): bool
    {
        $otherChannel = SocialAccount::query()->whereKeyNot($account->id)->where('avatar_url', $path)->exists();

        if ($otherChannel) {
            return true;
        }

        return Post::query()->where('platform_avatar', $path)->whereNot('social_account_id', $account->id)->exists();
    }
}
