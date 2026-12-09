<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Analytics\SyncCollector;
use App\Enums\Analytics\SyncStatus;
use App\Jobs\PostHog\TrackXAnalyticsToggled;
use App\Models\AnalyticsSyncState;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\PostHogService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class SetXAnalytics
{
    public function execute(SocialAccount $account, bool $enabled, User $actor): void
    {
        if (filled($account->x_analytics_enabled_at) === $enabled) {
            return;
        }

        DB::transaction(function () use ($account, $enabled): void {
            if ($enabled) {
                $account->forceFill(['x_analytics_enabled_at' => now()])->save();
                $this->skipHistory($account);

                return;
            }

            $account->forceFill(['x_analytics_enabled_at' => null])->save();
        });

        rescue(function () use ($account, $enabled, $actor): void {
            TrackXAnalyticsToggled::dispatchIf(PostHogService::isEnabled(), $actor->id, $account->id, $enabled);
        });
    }

    private function skipHistory(SocialAccount $account): void
    {
        $now = CarbonImmutable::now('UTC');

        foreach ([SyncCollector::PublicationBackfill, SyncCollector::PublicationDiscovery] as $collector) {
            $state = AnalyticsSyncState::query()
                ->forIdentity($account)
                ->forCollector($collector)
                ->first();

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
