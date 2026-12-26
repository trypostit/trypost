<?php

declare(strict_types=1);

use App\Actions\Inbox\UpdateChannelXInbox;
use App\Enums\Inbox\ConversationKind;
use App\Enums\PostHog\XChannelSwitchEvent;
use App\Enums\SocialAccount\Platform;
use App\Jobs\PostHog\TrackChannelSwitchToggled;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\InboxDrivers;
use App\Services\PostHogService;
use Illuminate\Support\Facades\Bus;

beforeEach(function (): void {
    config()->set('trypost.wallet.enabled', true);
    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->workspace->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    subscribeAccount($this->workspace->account);
    $this->channel = SocialAccount::factory()->x()->create([
        'workspace_id' => $this->workspace->id,
        'scopes' => ['tweet.read', 'users.read', 'dm.read', 'dm.write'],
    ]);
});

function fakeXInboxDriver(): void
{
    enableInboxOnlyFor(Platform::X);
    $driver = Mockery::mock(InboxDriver::class);
    $driver->shouldReceive('conversationKinds')->andReturn([ConversationKind::Comment, ConversationKind::Mention, ConversationKind::DirectMessage]);
    test()->partialMock(InboxDrivers::class)->shouldReceive('forPlatform')->andReturn($driver);
}

test('the owner turns the X inbox on and off', function (): void {
    enablePostHog();
    Bus::fake([TrackChannelSwitchToggled::class]);

    $this->actingAs($this->owner)
        ->put(route('app.channels.x-inbox.update', $this->channel), ['enabled' => true])
        ->assertNoContent();

    expect($this->channel->fresh()->x_inbox_enabled_at)->not->toBeNull();
    Bus::assertDispatched(TrackChannelSwitchToggled::class, fn (TrackChannelSwitchToggled $job): bool => $job->event === XChannelSwitchEvent::InboxEnabled
        && $job->socialAccountId === $this->channel->id
        && $job->userId === $this->owner->id);

    $this->actingAs($this->owner)
        ->put(route('app.channels.x-inbox.update', $this->channel), ['enabled' => false])
        ->assertNoContent();

    expect($this->channel->fresh()->x_inbox_enabled_at)->toBeNull();
    Bus::assertDispatched(TrackChannelSwitchToggled::class, fn (TrackChannelSwitchToggled $job): bool => $job->event === XChannelSwitchEvent::InboxDisabled);
});

test('turning the inbox on or off is captured as its own event with the channel and the workspace', function (XChannelSwitchEvent $event, string $name): void {
    enablePostHog();
    $postHog = $this->mock(PostHogService::class);
    $postHog->shouldReceive('capture')->once()->withArgs(fn (string $userId, string $captured, array $properties): bool => $userId === $this->owner->id
        && $captured === $name
        && $properties === ['social_account_id' => $this->channel->id, 'workspace_id' => $this->workspace->id]);

    (new TrackChannelSwitchToggled($this->owner->id, $this->channel->id, $event))->handle($postHog);
})->with([
    'on' => [XChannelSwitchEvent::InboxEnabled, 'x_inbox.enabled'],
    'off' => [XChannelSwitchEvent::InboxDisabled, 'x_inbox.disabled'],
]);

test('a workspace admin who is not the owner cannot turn the X inbox on', function (): void {
    $admin = workspaceMember($this->workspace, 'admin');

    $this->actingAs($admin)
        ->put(route('app.channels.x-inbox.update', $this->channel), ['enabled' => true])
        ->assertForbidden();

    expect($this->channel->fresh()->x_inbox_enabled_at)->toBeNull();
});

test('a channel that is not X or of another workspace is not found', function (): void {
    $linkedin = SocialAccount::factory()->linkedin()->create(['workspace_id' => $this->workspace->id]);
    $other = SocialAccount::factory()->x()->create();

    $this->actingAs($this->owner)->put(route('app.channels.x-inbox.update', $linkedin), ['enabled' => true])->assertNotFound();
    $this->actingAs($this->owner)->put(route('app.channels.x-inbox.update', $other), ['enabled' => true])->assertNotFound();
});

test('the value must be a boolean', function (): void {
    $this->actingAs($this->owner)
        ->putJson(route('app.channels.x-inbox.update', $this->channel), ['enabled' => 'maybe'])
        ->assertJsonValidationErrors('enabled');
});

test('the route is not found with the wallet off', function (): void {
    config()->set('trypost.wallet.enabled', false);

    $this->actingAs($this->owner)
        ->put(route('app.channels.x-inbox.update', $this->channel), ['enabled' => true])
        ->assertNotFound();
});

test('enabledKinds is empty for an X channel with the switch off and full with it on', function (): void {
    fakeXInboxDriver();

    expect(app(InboxDrivers::class)->enabledKinds($this->channel))->toBe([]);

    $this->channel->forceFill(['x_inbox_enabled_at' => now()])->save();

    expect(app(InboxDrivers::class)->enabledKinds($this->channel))
        ->toBe([ConversationKind::Comment, ConversationKind::Mention, ConversationKind::DirectMessage]);
});

test('with the wallet off an X channel inbox is on without the switch', function (): void {
    config()->set('trypost.wallet.enabled', false);
    fakeXInboxDriver();

    expect($this->channel->isInboxEnabled())->toBeTrue()
        ->and(app(InboxDrivers::class)->enabledKinds($this->channel))->toHaveCount(3);
});

test('turning it on twice keeps the first timestamp', function (): void {
    $this->freezeSecond();
    app(UpdateChannelXInbox::class)->execute($this->channel, true, $this->owner);
    $enabledAt = $this->channel->fresh()->x_inbox_enabled_at;
    $state = InboxSyncState::factory()->create(['social_account_id' => $this->channel->id, 'kind' => ConversationKind::Comment, 'cursor' => 'kept']);

    $this->travel(5)->minutes();
    app(UpdateChannelXInbox::class)->execute($this->channel->fresh(), true, $this->owner);

    expect($this->channel->fresh()->x_inbox_enabled_at->equalTo($enabledAt))->toBeTrue()
        ->and($state->fresh()->cursor)->toBe('kept');
});

test('every change of the switch moves its version and turning it on again does not', function (): void {
    app(UpdateChannelXInbox::class)->execute($this->channel, true, $this->owner);
    app(UpdateChannelXInbox::class)->execute($this->channel->fresh(), true, $this->owner);

    expect($this->channel->fresh()->x_inbox_switch_version)->toBe(1);

    app(UpdateChannelXInbox::class)->execute($this->channel->fresh(), false, $this->owner);
    app(UpdateChannelXInbox::class)->execute($this->channel->fresh(), false, $this->owner);

    expect($this->channel->fresh()->x_inbox_switch_version)->toBe(2);

    app(UpdateChannelXInbox::class)->execute($this->channel->fresh(), true, $this->owner);

    expect($this->channel->fresh()->x_inbox_switch_version)->toBe(3);
});

test('turning it on clears the cursors of that channel only', function (): void {
    $state = InboxSyncState::factory()->create(['social_account_id' => $this->channel->id, 'kind' => ConversationKind::Comment, 'cursor' => 'old', 'next_sync_at' => now()->addDay()]);
    $other = InboxSyncState::factory()->create([
        'social_account_id' => SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id])->id,
        'kind' => ConversationKind::Comment,
        'cursor' => 'other',
    ]);

    app(UpdateChannelXInbox::class)->execute($this->channel, true, $this->owner);

    expect($state->fresh()->cursor)->toBeNull()
        ->and($state->fresh()->next_sync_at)->toBeNull()
        ->and($other->fresh()->cursor)->toBe('other');
});

test('the channel settings page tells the owner the switch', function (): void {
    enableInboxOnlyFor(Platform::X);

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page
            ->where('channel.x_inbox_enabled', false)
            ->where('channel.can_toggle_x_inbox', true)
            ->where('channel.is_x_inbox_available', true));
});

test('the channel settings page does not offer the switch to a workspace admin', function (): void {
    $admin = workspaceMember($this->workspace, 'admin');

    $this->actingAs($admin)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page->where('channel.can_toggle_x_inbox', false));
});

test('the X inbox is not available with every X switch off', function (): void {
    setInboxNetworksEnabled(false);

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page->where('channel.is_x_inbox_available', false));
});

test('the X inbox is not available on a channel that is not X', function (): void {
    setInboxNetworksEnabled(true);
    $linkedin = SocialAccount::factory()->linkedin()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $linkedin))
        ->assertInertia(fn ($page) => $page->where('channel.is_x_inbox_available', false));
});

test('the channel settings page offers no X inbox switch with the wallet off', function (): void {
    config()->set('trypost.wallet.enabled', false);
    enableInboxOnlyFor(Platform::X);

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page
            ->where('channel.x_inbox_enabled', true)
            ->where('channel.can_toggle_x_inbox', false)
            ->where('channel.is_x_inbox_available', false));
});
