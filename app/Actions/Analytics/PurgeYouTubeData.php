<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Actions\Inbox\DeleteChannelInbox;
use App\Enums\SocialAccount\Platform;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsSyncState;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Publications\YouTubePublicationCollector;
use App\Support\Analytics\ChannelAvatarFiles;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;

class PurgeYouTubeData
{
    public static function forChannel(SocialAccount $account): void
    {
        if ($account->platform !== Platform::YouTube) {
            return;
        }

        self::storedData($account);
        self::deleteAvatar($account);
    }

    public static function storedData(SocialAccount $account): void
    {
        if ($account->platform !== Platform::YouTube) {
            return;
        }

        AnalyticsPublication::query()->forProviderIdentity($account)->delete();
        AnalyticsAccountDailySnapshot::query()->forProviderIdentity($account)->delete();
        AnalyticsSyncState::query()->forProviderIdentity($account)->delete();
        DeleteChannelInbox::forAccount($account);

        Cache::forget(YouTubePublicationCollector::uploadsPlaylistCacheKey($account));
    }

    public static function leftOver(): void
    {
        foreach ([AnalyticsPublication::class, AnalyticsAccountDailySnapshot::class, AnalyticsSyncState::class] as $model) {
            $table = (new $model)->getTable();

            $model::query()
                ->where('network', Platform::YouTube->network())
                ->whereNull('social_account_id')
                ->whereNotExists(fn (Builder $channels) => $channels->from('social_accounts')
                    ->whereColumn('social_accounts.workspace_id', "{$table}.workspace_id")
                    ->whereColumn('social_accounts.platform_user_id', "{$table}.platform_user_id")
                    ->where('social_accounts.platform', Platform::YouTube))
                ->delete();
        }
    }

    private static function deleteAvatar(SocialAccount $account): void
    {
        $paths = ChannelAvatarFiles::forChannel($account);

        if ($paths->isEmpty()) {
            return;
        }

        Post::query()->onChannels([$account->id])->toBase()->update(['platform_avatar' => null]);
        SocialAccount::query()->whereKey($account->id)->toBase()->update(['avatar_url' => null]);

        ChannelAvatarFiles::deleteUnused($account, $paths);
    }
}
