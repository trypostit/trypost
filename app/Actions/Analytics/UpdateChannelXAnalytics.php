<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Enums\Analytics\SyncCollector;
use App\Enums\PostHog\XChannelSwitchEvent;
use App\Jobs\PostHog\TrackChannelSwitchToggled;
use App\Models\AnalyticsSyncState;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\PostHogService;
use Illuminate\Support\Facades\DB;

class UpdateChannelXAnalytics
{
    public function __construct(private QueueXReads $queueXReads) {}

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
                $this->skipTimeOff($account);
            }

            return true;
        });

        if (! $changed) {
            return;
        }

        if ($enabled) {
            $this->queueXReads->forChannel($account);
        }

        rescue(function () use ($account, $enabled, $actor): void {
            TrackChannelSwitchToggled::dispatchIf(PostHogService::isEnabled(), $actor->id, $account->id, XChannelSwitchEvent::forAnalytics($enabled));
        });
    }

    /**
     * Discovery goes on from now, never through the posts published while it was
     * off; the one-time history import keeps its own state.
     */
    private function skipTimeOff(SocialAccount $account): void
    {
        AnalyticsSyncState::query()
            ->forIdentity($account)
            ->forCollector(SyncCollector::PublicationDiscovery)
            ->update(['high_watermark_at' => now('UTC')]);
    }
}
