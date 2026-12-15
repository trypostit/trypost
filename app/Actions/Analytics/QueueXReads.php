<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\Operation;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Models\Account;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\SocialAccount;
use Carbon\CarbonImmutable;

class QueueXReads
{
    public function __construct(
        private ResolveAnalyticsAccountKey $accountKeys,
        private QueuePublicationMetricsForPage $publicationMetrics,
    ) {}

    public function forChannel(SocialAccount $channel): void
    {
        if (! $channel->billsXReads()) {
            return;
        }

        if ($this->isFollowerReadDue($channel)) {
            CollectAccountDailySnapshot::dispatch($channel->id, $this->today());
        }

        BootstrapAccountAnalytics::dispatch($channel->id);
        $this->publicationMetrics->unmeasured($channel);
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

    private function isFollowerReadDue(SocialAccount $channel): bool
    {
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
