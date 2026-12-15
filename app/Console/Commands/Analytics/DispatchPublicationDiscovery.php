<?php

declare(strict_types=1);

namespace App\Console\Commands\Analytics;

use App\Actions\Analytics\AdvanceAnalyticsSyncState;
use App\Enums\Analytics\SyncCollector;
use App\Enums\Analytics\SyncStatus;
use App\Enums\SocialAccount\GatedFeature;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\DiscoverAccountPublications;
use App\Models\AnalyticsSyncState;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Publications\MastodonPublicationCollector;
use App\Support\ChannelPermissions;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('analytics:dispatch-publication-discovery {--platform=* : Only these platforms} {--except-platform=* : Skip these platforms}')]
#[Description('Dispatch incremental publication discovery and recover stale account backfills')]
class DispatchPublicationDiscovery extends Command
{
    public function handle(AdvanceAnalyticsSyncState $sync): int
    {
        $staleBefore = CarbonImmutable::now('UTC')->subHours(2);

        $only = (array) $this->option('platform');
        $except = (array) $this->option('except-platform');

        SocialAccount::query()
            ->collectingAnalytics()
            ->includedInAnalytics()
            ->when($only !== [], fn (Builder $query): Builder => $query->whereIn('platform', $only))
            ->when($except !== [], fn (Builder $query): Builder => $query->whereNotIn('platform', $except))
            ->with(['analyticsSyncStates', 'workspace.account.subscriptions'])
            ->lazyById(100)
            ->each(function (SocialAccount $channel) use ($staleBefore, $sync): void {
                if (! $channel->workspace->account->hasAppAccess()) {
                    return;
                }

                $backfill = $channel->analyticsSyncStates
                    ->first(fn ($state): bool => $state->collector === SyncCollector::PublicationBackfill);

                if (! ChannelPermissions::permits($channel, GatedFeature::PostHistory)) {
                    if ($backfill?->status === SyncStatus::Pending || $backfill?->status === SyncStatus::Running) {
                        $sync->pause($backfill->id, $channel->id);
                    }

                    return;
                }

                if (! $backfill) {
                    BootstrapAccountAnalytics::dispatch($channel->id);

                    return;
                }

                if ($backfill->status === SyncStatus::Failed) {
                    if ($channel->billsXReads() || $backfill->last_error_category === 'queue_failed') {
                        BootstrapAccountAnalytics::dispatch($channel->id);
                    }

                    return;
                }

                if ($backfill->status === SyncStatus::Paused
                    || $this->shouldResumeStaleBackfill($backfill, $staleBefore)
                    || $this->shouldRestartMastodonBackfill($backfill, $channel)) {
                    BootstrapAccountAnalytics::dispatch($channel->id);

                    return;
                }

                $discovery = $channel->analyticsSyncStates
                    ->first(fn ($state): bool => $state->collector === SyncCollector::PublicationDiscovery);

                if ($backfill->isTerminal() && $discovery) {
                    DiscoverAccountPublications::dispatch($channel->id, $discovery->id);
                }
            });

        return self::SUCCESS;
    }

    private function shouldResumeStaleBackfill(AnalyticsSyncState $backfill, CarbonImmutable $staleBefore): bool
    {
        if (! $backfill->updated_at?->lessThan($staleBefore)) {
            return false;
        }

        if ($backfill->status === SyncStatus::Pending) {
            return true;
        }

        return $backfill->status === SyncStatus::Running
            && in_array($backfill->last_error_category, [null, MastodonPublicationCollector::PRIVATE_HISTORY_PARTIAL], true);
    }

    private function shouldRestartMastodonBackfill(AnalyticsSyncState $backfill, SocialAccount $channel): bool
    {
        return $backfill->status === SyncStatus::Partial
            && $backfill->last_error_category === MastodonPublicationCollector::PRIVATE_HISTORY_PARTIAL
            && $channel->canReadMastodonStatuses();
    }
}
