<?php

declare(strict_types=1);

namespace App\Jobs\PostHog;

use App\Enums\PostHog\XChannelSwitchEvent;
use App\Services\PostHogService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class TrackXAnalyticsToggled implements ShouldQueue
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

    public function handle(PostHogService $postHog): void
    {
        (new TrackChannelSwitchToggled($this->userId, $this->socialAccountId, XChannelSwitchEvent::forAnalytics($this->enabled)))->handle($postHog);
    }
}
