<?php

declare(strict_types=1);

namespace App\Jobs\PostHog;

use App\Enums\PostHog\XInboxEvent;
use App\Models\SocialAccount;
use App\Services\PostHogService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class TrackXInboxToggled implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public string $userId,
        public string $socialAccountId,
        public bool $enabled,
    ) {
        $this->onQueue('posthog');
    }

    public function event(): XInboxEvent
    {
        if ($this->enabled) {
            return XInboxEvent::Enabled;
        }

        return XInboxEvent::Disabled;
    }

    public function handle(PostHogService $postHog): void
    {
        if (! PostHogService::isEnabled()) {
            return;
        }

        $channel = SocialAccount::query()->with('workspace.account.plan')->find($this->socialAccountId);

        if (blank($channel)) {
            return;
        }

        $postHog->capture(
            $this->userId,
            $this->event()->value,
            [
                'social_account_id' => $channel->id,
                'workspace_id' => $channel->workspace_id,
            ],
            $channel->workspace->account,
        );
    }
}
