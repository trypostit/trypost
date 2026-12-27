<?php

declare(strict_types=1);

namespace App\Observers;

use App\Actions\Analytics\AdvanceAnalyticsSyncState;
use App\Actions\Analytics\DispatchAccountAnalytics;
use App\Actions\Inbox\DispatchInboxBackfill;
use App\Actions\SocialAccount\ListPinterestBoards;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Jobs\PostHog\IdentifyConnectedPlatforms;
use App\Jobs\PostHog\SyncAccountUsage;
use App\Jobs\PostHog\TrackSocialAccountConnectionLost;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use App\Services\PostHogService;
use App\Services\Repurpose\RepurposeAccountSync;
use Illuminate\Support\Facades\DB;

class SocialAccountObserver
{
    public function creating(SocialAccount $socialAccount): void
    {
        if ($socialAccount->position !== null) {
            return;
        }

        $last = SocialAccount::withoutGlobalScopes()
            ->where('workspace_id', $socialAccount->workspace_id)
            ->max('position');

        $socialAccount->position = $last === null ? 0 : ((int) $last) + 1;
    }

    public function created(SocialAccount $socialAccount): void
    {
        $this->syncUsageAndIdentify($socialAccount);
        app(DispatchAccountAnalytics::class)->handle($socialAccount);
        app(DispatchInboxBackfill::class)->handle($socialAccount);
    }

    public function deleted(SocialAccount $socialAccount): void
    {
        $this->syncUsageAndIdentify($socialAccount);
        $this->forgetPinterestBoards($socialAccount);
    }

    public function deleting(SocialAccount $socialAccount): void
    {
        app(AdvanceAnalyticsSyncState::class)->rememberDisconnectedHistoryGrant($socialAccount);
        app(RepurposeAccountSync::class)->accountRemoved($socialAccount);
    }

    public function updated(SocialAccount $socialAccount): void
    {
        app(RepurposeAccountSync::class)->accountChanged($socialAccount);

        if ($socialAccount->wasChanged('scopes')) {
            app(AdvanceAnalyticsSyncState::class)->historyGrantChanged($socialAccount, $socialAccount->getOriginal('scopes') ?? []);
        }

        if ($socialAccount->wasChanged('access_token')) {
            $this->forgetPinterestBoards($socialAccount);
        }

        $wasConnected = $socialAccount->getRawOriginal('status') === Status::Connected->value;
        $isConnected = $socialAccount->status === Status::Connected;
        $connectionChanged = $socialAccount->wasChanged('status') && $wasConnected !== $isConnected;

        if ($connectionChanged) {
            $this->identifyConnectedPlatforms($socialAccount);
        }

        if ($connectionChanged && $isConnected) {
            app(DispatchAccountAnalytics::class)->handle($socialAccount);
            app(DispatchInboxBackfill::class)->handle($socialAccount);
        } elseif ($socialAccount->wasChanged('scopes')) {
            InboxSyncState::clearWaits($socialAccount->id);
        }

        if ($connectionChanged && $wasConnected) {
            $status = $socialAccount->status;

            DB::afterCommit(function () use ($socialAccount, $status): void {
                rescue(function () use ($socialAccount, $status): void {
                    TrackSocialAccountConnectionLost::dispatchIf(PostHogService::isEnabled(), (string) $socialAccount->id, $status);
                });
            });
        }
    }

    private function forgetPinterestBoards(SocialAccount $socialAccount): void
    {
        if ($socialAccount->platform === Platform::Pinterest) {
            ListPinterestBoards::forget($socialAccount->id);
        }
    }

    private function syncUsageAndIdentify(SocialAccount $socialAccount): void
    {
        $this->syncUsage($socialAccount);
        $this->identifyConnectedPlatforms($socialAccount);
    }

    private function identifyConnectedPlatforms(SocialAccount $socialAccount): void
    {
        if (! PostHogService::isEnabled()) {
            return;
        }

        IdentifyConnectedPlatforms::dispatch((string) $socialAccount->workspace_id);
    }

    private function syncUsage(SocialAccount $socialAccount): void
    {
        if (PostHogService::isEnabled()) {
            SyncAccountUsage::dispatch(
                (string) $socialAccount->workspace->account_id,
                (string) $socialAccount->workspace_id,
            );
        }
    }
}
