<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Enums\Analytics\SyncCollector;
use App\Enums\Analytics\SyncStatus;
use App\Jobs\PostHog\TrackXAnalyticsToggled;
use App\Models\AnalyticsSyncState;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\PostHogService;
use Illuminate\Support\Facades\DB;

class UpdateChannelXAnalytics
{
    public function __construct(private QueueXFollowerReads $queueXFollowerReads) {}

    public function execute(SocialAccount $account, bool $enabled, User $actor): void
    {
        $changed = DB::transaction(function () use ($account, $enabled): bool {
            SocialAccount::query()->whereKey($account->id)->lockForUpdate()->first();
            $account->refresh();

            if (filled($account->x_analytics_enabled_at) === $enabled) {
                return false;
            }

            $account->forceFill(['x_analytics_enabled_at' => $enabled ? now() : null])->save();

            if ($enabled) {
                $this->skipHistory($account);
            }

            return true;
        });

        if (! $changed) {
            return;
        }

        if ($enabled) {
            $this->queueXFollowerReads->forChannel($account);
        }

        rescue(function () use ($account, $enabled, $actor): void {
            TrackXAnalyticsToggled::dispatchIf(PostHogService::isEnabled(), $actor->id, $account->id, $enabled);
        });
    }

    private function skipHistory(SocialAccount $account): void
    {
        $now = now('UTC');
        $collectors = [SyncCollector::PublicationBackfill, SyncCollector::PublicationDiscovery];
        $states = AnalyticsSyncState::query()
            ->forIdentity($account)
            ->whereIn('collector', $collectors)
            ->get()
            ->keyBy(fn (AnalyticsSyncState $state): string => $state->collector->value);

        foreach ($collectors as $collector) {
            $state = $states->get($collector->value);

            if (blank($state)) {
                AnalyticsSyncState::query()->create([
                    ...AnalyticsSyncState::identityFor($account),
                    'social_account_id' => $account->id,
                    'collector' => $collector,
                    'status' => SyncStatus::Complete,
                    'checkpoint' => ['cursor' => null, 'revision' => 0],
                    'target_since' => $now->subDays(365),
                    'high_watermark_at' => $now,
                    'last_success_at' => $now,
                ]);

                continue;
            }

            $state->update([
                'status' => $state->isTerminal() ? $state->status : SyncStatus::Complete,
                'high_watermark_at' => $collector === SyncCollector::PublicationDiscovery ? $now : $state->high_watermark_at,
            ]);
        }
    }
}
