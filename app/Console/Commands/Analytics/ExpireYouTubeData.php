<?php

declare(strict_types=1);

namespace App\Console\Commands\Analytics;

use App\Actions\Analytics\PurgeYouTubeData;
use App\Actions\Post\DeleteChannelPosts;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Jobs\RevokeGoogleGrant;
use App\Models\SocialAccount;
use App\Support\Analytics\YouTubeDataLifetime;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

#[Signature('analytics:expire-youtube-data')]
#[Description('Delete the stored YouTube data of channels past their stored data expiry')]
class ExpireYouTubeData extends Command
{
    public function handle(): int
    {
        SocialAccount::query()
            ->where('platform', Platform::YouTube)
            ->where('stored_data_expires_at', '<=', now())
            ->with('workspace.account.subscriptions')
            ->lazyById(100)
            ->each(fn (SocialAccount $channel) => rescue(fn () => DB::transaction(fn () => $this->expire($channel))));

        PurgeYouTubeData::leftOver();

        return self::SUCCESS;
    }

    private function expire(SocialAccount $channel): void
    {
        PurgeYouTubeData::forChannel($channel);
        DeleteChannelPosts::importedFrom($channel);

        if ($channel->workspace->account->hasAppAccess()) {
            YouTubeDataLifetime::renew($channel);

            return;
        }

        RevokeGoogleGrant::queueFor($channel);

        $channel->forceFill([
            'stored_data_expires_at' => null,
            'access_token' => '',
            'refresh_token' => null,
            'meta' => Arr::except(Arr::wrap($channel->meta), 'google_user_id'),
            'status' => Status::TokenExpired,
            'error_message' => 'YouTube data expired without app access',
            'disconnected_at' => $channel->disconnected_at ?? now(),
        ])->save();
    }
}
