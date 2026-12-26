<?php

declare(strict_types=1);

use App\Enums\PostHog\XAnalyticsEvent;
use App\Enums\PostHog\XInboxEvent;
use App\Jobs\PostHog\SendEvent;
use App\Jobs\PostHog\TrackChannelSwitchToggled;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\PostHogService;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    enablePostHog();
    Queue::fake([SendEvent::class]);
});

test('handle captures the toggle for the user with the channel and the account group', function (BackedEnum $event) {
    $user = User::factory()->create();
    $channel = SocialAccount::factory()->x()->create();

    (new TrackChannelSwitchToggled((string) $user->id, (string) $channel->id, $event))->handle(app(PostHogService::class));

    Queue::assertPushed(SendEvent::class, fn (SendEvent $job): bool => $job->method === 'capture'
        && $job->payload['event'] === $event->value
        && $job->payload['distinctId'] === (string) $user->id
        && $job->payload['properties']['social_account_id'] === $channel->id
        && $job->payload['properties']['workspace_id'] === $channel->workspace_id
        && $job->payload['properties']['$groups']['account'] === (string) $channel->workspace->account_id);
})->with([
    'x analytics on' => [XAnalyticsEvent::Enabled],
    'x analytics off' => [XAnalyticsEvent::Disabled],
    'x inbox on' => [XInboxEvent::Enabled],
    'x inbox off' => [XInboxEvent::Disabled],
]);
