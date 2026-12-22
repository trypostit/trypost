<?php

declare(strict_types=1);

namespace App\Console\Commands\Analytics;

use App\Actions\Analytics\PurgeYouTubeData;
use App\Actions\Post\DeleteChannelPosts;
use App\Enums\SocialAccount\Status;
use App\Jobs\RevokeGoogleGrant;
use App\Models\SocialAccount;
use App\Support\Analytics\YouTubeDataLifetime;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

#[Signature('analytics:expire-youtube-data')]
#[Description('Delete the stored YouTube data of channels past their stored data expiry')]
class ExpireYouTubeData extends Command
{
    public function handle(): int
    {
        SocialAccount::query()
            ->youTubeDataExpiredAt(now())
            ->lazyById(100)
            ->each(fn (SocialAccount $channel) => rescue(fn () => DB::transaction(fn () => $this->expire($channel))));

        PurgeYouTubeData::leftOver();

        $this->reportOverdue();

        return self::SUCCESS;
    }

    private function reportOverdue(): void
    {
        $overdue = SocialAccount::query()
            ->youTubeDataExpiredAt(now()->subDay())
            ->pluck('id');

        if ($overdue->isEmpty()) {
            return;
        }

        Log::error('YouTube data past its deadline', ['social_account_ids' => $overdue->all()]);
    }

    /**
     * Read again under the row lock, so a reconnect that renewed the deadline after
     * the list was read is neither purged nor stripped of its new tokens.
     */
    private function expire(SocialAccount $listed): void
    {
        $channel = SocialAccount::query()
            ->whereKey($listed->id)
            ->youTubeDataExpiredAt(now())
            ->lockForUpdate()
            ->first();

        if (blank($channel)) {
            return;
        }

        $channel->load('workspace.account.subscriptions');

        PurgeYouTubeData::storedData($channel);
        DeleteChannelPosts::importedFrom($channel);

        if ($channel->workspace->account->hasAppAccess()) {
            YouTubeDataLifetime::renew($channel);

            return;
        }

        if (blank($channel->refresh_token) && blank($channel->access_token)) {
            YouTubeDataLifetime::renew($channel);

            return;
        }

        RevokeGoogleGrant::queueFor($channel);

        $channel->forceFill([
            'stored_data_expires_at' => now()->addDays(YouTubeDataLifetime::DAYS),
            'access_token' => '',
            'refresh_token' => null,
            'meta' => Arr::except(Arr::wrap($channel->meta), 'google_user_id'),
            'disconnected_at' => $channel->disconnected_at ?? now(),
            ...$this->expiredState($channel),
        ])->save();
    }

    /** @return array{status?: Status, error_message?: string} */
    private function expiredState(SocialAccount $channel): array
    {
        if ($channel->status === Status::Disconnected) {
            return [];
        }

        return ['status' => Status::TokenExpired, 'error_message' => 'YouTube data expired without app access'];
    }
}
