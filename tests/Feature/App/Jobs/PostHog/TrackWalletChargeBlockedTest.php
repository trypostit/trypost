<?php

declare(strict_types=1);

use App\Enums\PostHog\WalletEvent;
use App\Enums\Wallet\Operation;
use App\Jobs\PostHog\SendEvent;
use App\Jobs\PostHog\TrackWalletChargeBlocked;
use App\Models\User;
use App\Services\PostHogService;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    enablePostHog();
    Queue::fake([SendEvent::class]);
});

test('handle captures wallet.charge_blocked for the owner with the operation and the account group', function (): void {
    $owner = User::factory()->create();

    (new TrackWalletChargeBlocked((string) $owner->account_id, Operation::XPostCreateWithLink))->handle(app(PostHogService::class));

    Queue::assertPushed(SendEvent::class, fn (SendEvent $job): bool => $job->method === 'capture'
        && $job->payload['event'] === WalletEvent::ChargeBlocked->value
        && $job->payload['distinctId'] === (string) $owner->id
        && $job->payload['properties']['operation'] === Operation::XPostCreateWithLink->value
        && $job->payload['properties']['$groups']['account'] === (string) $owner->account_id);
});
