<?php

declare(strict_types=1);

namespace App\Jobs\Analytics;

use App\Actions\Analytics\QueueXReads;
use App\Enums\Inbox\SyncError;
use App\Enums\SocialAccount\Platform;
use App\Models\Account;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class QueueXReadsAfterCredit implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function __construct(public string $accountId)
    {
        $this->onQueue('analytics');
    }

    public function uniqueId(): string
    {
        $today = CarbonImmutable::now('UTC')->toDateString();

        return "{$this->accountId}:{$today}";
    }

    public function handle(QueueXReads $queueXReads): void
    {
        $account = Account::query()->find($this->accountId);

        if (blank($account)) {
            return;
        }

        $queueXReads->forAccount($account);
        $this->bringForwardInboxSync($account);
    }

    private function bringForwardInboxSync(Account $account): void
    {
        $channelsWithInboxEnabled = SocialAccount::query()
            ->where('platform', Platform::X)
            ->whereNotNull('x_inbox_enabled_at')
            ->whereIn('workspace_id', $account->workspaces()->select('id'))
            ->select('id');

        InboxSyncState::query()
            ->whereIn('social_account_id', $channelsWithInboxEnabled)
            ->where('sync_error', SyncError::Unfunded)
            ->update(['next_sync_at' => now()]);
    }
}
