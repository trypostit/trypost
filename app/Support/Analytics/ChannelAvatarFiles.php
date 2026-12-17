<?php

declare(strict_types=1);

namespace App\Support\Analytics;

use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ChannelAvatarFiles
{
    /** @return Collection<int, string> */
    public static function of(SocialAccount $account): Collection
    {
        return Post::query()
            ->where('social_account_id', $account->id)
            ->whereNotNull('platform_avatar')
            ->distinct()
            ->pluck('platform_avatar')
            ->push(SocialAccount::query()->whereKey($account->id)->toBase()->value('avatar_url'))
            ->filter()
            ->unique()
            ->values();
    }

    /** @param  Collection<int, string>  $paths */
    public static function deleteUnused(SocialAccount $account, Collection $paths): void
    {
        $unused = $paths->reject(fn (string $path): bool => self::stillUsed($account, $path))->values()->all();

        DB::afterCommit(fn () => Storage::delete($unused));
    }

    private static function stillUsed(SocialAccount $account, string $path): bool
    {
        $ownAvatar = SocialAccount::query()->where('avatar_url', $path)->exists();

        if ($ownAvatar) {
            return true;
        }

        return Post::query()->where('platform_avatar', $path)->exists();
    }
}
