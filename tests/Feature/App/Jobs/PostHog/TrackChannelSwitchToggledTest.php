<?php

declare(strict_types=1);

use App\Enums\PostHog\XChannelSwitchEvent;
use App\Jobs\PostHog\SendEvent;
use App\Jobs\PostHog\TrackChannelSwitchToggled;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\PostHogService;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    enablePostHog();
    Queue::fake([SendEvent::class]);
});

test('handle captures the toggle for the user with the channel and the account group', function (XChannelSwitchEvent $event, string $name): void {
    $user = User::factory()->create();
    $channel = SocialAccount::factory()->x()->create();

    (new TrackChannelSwitchToggled((string) $user->id, (string) $channel->id, $event))->handle(app(PostHogService::class));

    Queue::assertPushed(SendEvent::class, fn (SendEvent $job): bool => $job->method === 'capture'
        && $job->payload['event'] === $name
        && $job->payload['distinctId'] === (string) $user->id
        && $job->payload['properties']['social_account_id'] === $channel->id
        && $job->payload['properties']['workspace_id'] === $channel->workspace_id
        && $job->payload['properties']['$groups']['account'] === (string) $channel->workspace->account_id);
})->with([
    'x analytics on' => [XChannelSwitchEvent::AnalyticsEnabled, 'x_analytics.enabled'],
    'x analytics off' => [XChannelSwitchEvent::AnalyticsDisabled, 'x_analytics.disabled'],
    'x inbox on' => [XChannelSwitchEvent::InboxEnabled, 'x_inbox.enabled'],
    'x inbox off' => [XChannelSwitchEvent::InboxDisabled, 'x_inbox.disabled'],
]);
