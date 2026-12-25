<?php

declare(strict_types=1);

use App\Console\Commands\Billing\SyncChannelQuantity;
use App\Enums\Plan\Slug;
use App\Jobs\Billing\ShrinkChannelQuantity;
use App\Models\Plan;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

function channelAccount(Slug $slug, int $quantity, int $channels): User
{
    $owner = workspaceOwner();
    $owner->account->update(['plan_id' => Plan::where('slug', $slug)->value('id')]);
    subscribeAccount($owner->account, ['quantity' => $quantity]);
    SocialAccount::factory()->count($channels)->create(['workspace_id' => $owner->current_workspace_id]);

    return $owner;
}

beforeEach(function () {
    config(['trypost.self_hosted' => false]);
    Queue::fake();
});

test('a per-channel subscription billing more channels than are connected is lowered', function () {
    $owner = channelAccount(Slug::Channels, 9, 6);

    $this->artisan(SyncChannelQuantity::class)->assertSuccessful();

    Queue::assertPushed(ShrinkChannelQuantity::class, fn (ShrinkChannelQuantity $job): bool => $job->accountId === $owner->account_id);
});

test('a subscription that bills what is connected, or a legacy plan, is left alone', function () {
    channelAccount(Slug::Channels, 6, 6);
    channelAccount(Slug::Channels, 1, 0);
    channelAccount(Slug::Socials, 1, 12);

    $this->artisan(SyncChannelQuantity::class)->assertSuccessful();

    Queue::assertNotPushed(ShrinkChannelQuantity::class);
});

test('a per-channel subscription billing fewer channels than are connected is reported and never raised', function () {
    Log::spy();
    $owner = channelAccount(Slug::Channels, 6, 8);

    $this->artisan(SyncChannelQuantity::class)->assertSuccessful();

    Queue::assertNotPushed(ShrinkChannelQuantity::class);
    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => $context === ['account_id' => $owner->account_id, 'billed' => 6, 'connected' => 8]);
});

test('a per-channel subscription billing fewer channels than are connected, all within the included ones, is not reported', function () {
    Log::spy();
    channelAccount(Slug::Channels, 2, 3);

    $this->artisan(SyncChannelQuantity::class)->assertSuccessful();

    Queue::assertNotPushed(ShrinkChannelQuantity::class);
    Log::shouldNotHaveReceived('error');
});

test('the quantities are checked against the channels every day at 05:00 UTC', function () {
    $sync = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'billing:sync-channel-quantity'));

    expect($sync?->expression)->toBe('0 5 * * *')
        ->and($sync->timezone)->toBe('UTC');
});
