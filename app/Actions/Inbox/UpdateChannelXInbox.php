<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Enums\PostHog\XChannelSwitchEvent;
use App\Jobs\PostHog\TrackChannelSwitchToggled;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\PostHogService;
use Illuminate\Support\Facades\DB;

class UpdateChannelXInbox
{
    public function execute(SocialAccount $account, bool $enabled, User $actor): void
    {
        $changed = DB::transaction(function () use ($account, $enabled): bool {
            SocialAccount::query()->whereKey($account->id)->lockForUpdate()->first();
            $account->refresh();

            if (filled($account->x_inbox_enabled_at) === $enabled) {
                return false;
            }

            $account->forceFill([
                'x_inbox_enabled_at' => $enabled ? now() : null,
                'x_inbox_switch_version' => $account->x_inbox_switch_version + 1,
            ])->save();

            if ($enabled) {
                $account->inboxSyncStates()->update(['cursor' => null, 'next_sync_at' => null]);
            }

            return true;
        });

        if (! $changed) {
            return;
        }

        rescue(function () use ($account, $enabled, $actor): void {
            TrackChannelSwitchToggled::dispatchIf(PostHogService::isEnabled(), $actor->id, $account->id, XChannelSwitchEvent::forInbox($enabled));
        });
    }
}
