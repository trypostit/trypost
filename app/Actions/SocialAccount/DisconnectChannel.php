<?php

declare(strict_types=1);

namespace App\Actions\SocialAccount;

use App\Actions\Analytics\PurgeYouTubeData;
use App\Actions\Inbox\DeleteChannelInbox;
use App\Actions\Post\DeleteChannelPosts;
use App\Actions\Post\Queue\ReflowChannelQueue;
use App\Jobs\Billing\ShrinkChannelQuantity;
use App\Jobs\RevokeGoogleGrant;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\DB;

class DisconnectChannel
{
    public function execute(SocialAccount $account): void
    {
        ReflowChannelQueue::withLock([$account->id], fn () => DB::transaction(function () use ($account): void {
            PurgeYouTubeData::forChannel($account);
            DeleteChannelPosts::forAccount($account);
            DeleteChannelInbox::forAccount($account);
            RevokeGoogleGrant::queueFor($account);

            $account->delete();

            ShrinkChannelQuantity::queueFor($account->workspace?->account_id);
        }));
    }
}
