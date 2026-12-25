<?php

declare(strict_types=1);

use App\Enums\Inbox\InboxTab;
use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\Operation;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\SocialAccount;
use App\Services\Inbox\Drivers\XInboxDriver;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake([CheckWalletBalance::class]);
    switchInboxOnlyOn(Platform::X);

    $this->owner = workspaceOwner();
    $this->workspace = $this->owner->currentWorkspace;
    $this->account = $this->workspace->account;
    subscribeAccount($this->account);
    $this->channel = SocialAccount::factory()->x()->create([
        'workspace_id' => $this->workspace->id,
        'x_inbox_enabled_at' => now(),
    ]);
});

test('the settings tell the owner when the balance does not cover one inbox read', function () {
    $neededMicros = Operation::XPostRead->costMicros(XInboxDriver::PAGE_SIZE);
    setWalletBalanceThroughLedger($this->account->wallet, $neededMicros - 1);

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page
            ->where('xInboxReadsUnfunded', true)
            ->where('walletStatus.can_top_up', true));

    setWalletBalanceThroughLedger($this->account->wallet->refresh(), $neededMicros);

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page->where('xInboxReadsUnfunded', false));

    expect(walletLedgerFailedChecks($this->account->wallet))->toBe([]);
});

test('the settings warn when the balance covers a mentions read but not a direct message read', function () {
    $this->channel->forceFill(['scopes' => SocialAccount::factory()->x()->withDirectMessageScopes()->make()->scopes])->save();
    $neededMicros = Operation::XDmEventRead->costMicros(XInboxDriver::PAGE_SIZE);
    setWalletBalanceThroughLedger($this->account->wallet, $neededMicros - 1);

    expect($this->account->wallet->refresh()->covers(Operation::XPostRead, XInboxDriver::PAGE_SIZE))->toBeTrue();

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page->where('xInboxReadsUnfunded', true));

    setWalletBalanceThroughLedger($this->account->wallet->refresh(), $neededMicros);

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page->where('xInboxReadsUnfunded', false));

    expect(walletLedgerFailedChecks($this->account->wallet))->toBe([]);
});

test('with only direct messages on, the notice follows the direct message read', function () {
    switchInboxOnlyOn(Platform::X, InboxTab::Messages);
    $this->channel->forceFill(['scopes' => SocialAccount::factory()->x()->withDirectMessageScopes()->make()->scopes])->save();
    setWalletBalanceThroughLedger($this->account->wallet, Operation::XDmEventRead->costMicros(XInboxDriver::PAGE_SIZE) - 1);

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page->where('xInboxReadsUnfunded', true));

    expect(walletLedgerFailedChecks($this->account->wallet))->toBe([]);
});

test('the inbox balance notice stays off while the inbox switch is off', function () {
    $this->channel->forceFill(['x_inbox_enabled_at' => null])->save();

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page->where('xInboxReadsUnfunded', false));
});

test('the inbox balance notice stays off with the wallet off', function () {
    config()->set('trypost.wallet.enabled', false);

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page->where('xInboxReadsUnfunded', false));
});

test('a channel of another network is never short of inbox reads', function () {
    $bluesky = SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $bluesky))
        ->assertInertia(fn ($page) => $page->where('xInboxReadsUnfunded', false));
});
