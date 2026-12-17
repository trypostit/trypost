<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Analytics\ChannelAvatarFiles;
use Illuminate\Support\Facades\DB;

class RefreshYouTubeChannelIdentity
{
    /** @param  array<string, mixed>  $row */
    public static function from(SocialAccount $channel, array $row): void
    {
        $thumbnail = data_get($row, 'snippet.thumbnails.default.url');
        $avatar = uploadFromUrl($thumbnail);

        if (filled($thumbnail) && blank($avatar)) {
            throw new AnalyticsCollectionException('transient', 'YouTube channel avatar could not be downloaded');
        }

        $previousAvatars = ChannelAvatarFiles::of($channel);

        try {
            DB::transaction(function () use ($channel, $row, $avatar, $previousAvatars): void {
                SocialAccount::query()->whereKey($channel->id)->toBase()->update([
                    'display_name' => data_get($row, 'snippet.title'),
                    'username' => ltrim((string) data_get($row, 'snippet.customUrl', data_get($row, 'id')), '@'),
                    'avatar_url' => $avatar,
                ]);

                Post::query()
                    ->where('social_account_id', $channel->id)
                    ->toBase()
                    ->update($channel->refresh()->channelSnapshot());

                ChannelAvatarFiles::deleteUnused($channel, $previousAvatars);
            });
        } finally {
            ChannelAvatarFiles::deleteUnused($channel, collect([$avatar])->filter());
        }
    }
}
