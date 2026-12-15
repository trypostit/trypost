<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\Operation;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Models\Account;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\SocialAccount;
use Carbon\CarbonImmutable;

class QueueXFollowerReads
{
    public function __construct(private ResolveAnalyticsAccountKey $accountKeys) {}

    public function forChannel(SocialAccount $channel): void
    {
        if (! $this->isDue($channel)) {
            return;
        }

        CollectAccountDailySnapshot::dispatch($channel->id, $this->today());
    }

    public function forAccount(Account $account): void
    {
        SocialAccount::query()
            ->whereIn('workspace_id', $account->workspaces()->select('id'))
            ->where('platform', Platform::X)
            ->collectingAnalytics()
            ->with('workspace.account.wallet')
            ->each(fn (SocialAccount $channel) => $this->forChannel($channel));
    }

    private function isDue(SocialAccount $channel): bool
    {
        if (! $channel->billsXReads()) {
            return false;
        }

        if (! $channel->workspace->account->wallet->covers(Operation::XUserRead)) {
            return false;
        }

        return ! AnalyticsAccountDailySnapshot::query()
            ->observedOn($channel->workspace_id, $this->accountKeys->for($channel), $this->today())
            ->exists();
    }

    private function today(): string
    {
        return CarbonImmutable::now('UTC')->toDateString();
    }
}
