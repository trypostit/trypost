<?php

declare(strict_types=1);

use App\Enums\PostHog\WalletEvent;
use App\Jobs\PostHog\SendEvent;
use App\Jobs\PostHog\TrackWalletAutoTopUpFailed;
use App\Models\User;
use App\Models\Wallet;
use App\Services\PostHogService;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    enablePostHog();
    Queue::fake([SendEvent::class]);
});

test('handle captures wallet.auto_top_up_failed for the owner with the amount in whole dollars', function (): void {
    $owner = User::factory()->create();
    Wallet::factory()->autoTopUp(5_000_000, 25_000_000)->create(['account_id' => $owner->account_id]);

    (new TrackWalletAutoTopUpFailed((string) $owner->account_id))->handle(app(PostHogService::class));

    Queue::assertPushed(SendEvent::class, fn (SendEvent $job): bool => $job->method === 'capture'
        && $job->payload['event'] === WalletEvent::AutoTopUpFailed->value
        && $job->payload['distinctId'] === (string) $owner->id
        && $job->payload['properties']['amount_usd'] === 25
        && $job->payload['properties']['$groups']['account'] === (string) $owner->account_id);
});
