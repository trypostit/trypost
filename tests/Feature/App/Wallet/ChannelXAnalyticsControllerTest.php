<?php

declare(strict_types=1);

use App\Actions\Analytics\UpdateChannelXAnalytics;
use App\Enums\Analytics\SyncCollector;
use App\Enums\Analytics\SyncStatus;
use App\Enums\PostHog\XChannelSwitchEvent;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Jobs\PostHog\TrackChannelSwitchToggled;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsPublicationDailySnapshot;
use App\Models\AnalyticsSyncState;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake([BootstrapAccountAnalytics::class]);

    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->workspace->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    subscribeAccount($this->workspace->account);
    $this->channel = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
});

test('the owner turns X analytics on and the import of its history starts', function (): void {
    enablePostHog();
    Bus::fake([TrackChannelSwitchToggled::class]);

    $this->actingAs($this->owner)
        ->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => true])
        ->assertNoContent();

    expect($this->channel->fresh()->x_analytics_enabled_at)->not->toBeNull();

    Queue::assertPushedTimes(BootstrapAccountAnalytics::class, 1);
    Queue::assertPushed(BootstrapAccountAnalytics::class, fn (BootstrapAccountAnalytics $job): bool => $job->socialAccountId === $this->channel->id);
    Bus::assertDispatched(TrackChannelSwitchToggled::class, fn (TrackChannelSwitchToggled $job): bool => $job->event === XChannelSwitchEvent::AnalyticsEnabled
        && $job->socialAccountId === $this->channel->id
        && $job->userId === $this->owner->id);
});

test('a second request to turn it on that started before the first one ended changes nothing', function (): void {
    enablePostHog();
    Bus::fake([TrackChannelSwitchToggled::class]);
    $first = $this->channel->fresh();
    $second = $this->channel->fresh();
    $channelLocks = lockingSelectsOn('social_accounts');

    app(UpdateChannelXAnalytics::class)->execute($first, true, $this->owner);
    $enabledAt = $first->fresh()->x_analytics_enabled_at;
    $this->travel(5)->minutes();
    app(UpdateChannelXAnalytics::class)->execute($second, true, $this->owner);

    expect($this->channel->fresh()->x_analytics_enabled_at->equalTo($enabledAt))->toBeTrue()
        ->and($channelLocks)->toHaveCount(2);
    Queue::assertPushedTimes(BootstrapAccountAnalytics::class, 1);
    Bus::assertDispatchedTimes(TrackChannelSwitchToggled::class, 1);
});

test('turning it on again runs no second import for a channel that finished one before the wallet', function (): void {
    Http::fake();
    Queue::fake([CollectAccountDailySnapshot::class]);
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();
    $state = AnalyticsSyncState::factory()->create([
        ...AnalyticsSyncState::identityFor($this->channel),
        'social_account_id' => $this->channel->id,
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::Complete,
    ]);

    $this->actingAs($this->owner)->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => false])->assertNoContent();
    $this->actingAs($this->owner)->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => true])->assertNoContent();

    (new BootstrapAccountAnalytics($this->channel->id))->handle();

    expect($state->fresh()->status)->toBe(SyncStatus::Complete);
    Http::assertNothingSent();
});

test('turning it on moves discovery past the time it was off and keeps the import unfinished', function (): void {
    $this->freezeSecond();
    $backfill = AnalyticsSyncState::factory()->create([
        ...AnalyticsSyncState::identityFor($this->channel),
        'social_account_id' => $this->channel->id,
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::Pending,
    ]);
    $discovery = AnalyticsSyncState::factory()->create([
        ...AnalyticsSyncState::identityFor($this->channel),
        'social_account_id' => $this->channel->id,
        'collector' => SyncCollector::PublicationDiscovery,
        'high_watermark_at' => now()->subDays(30),
    ]);

    $this->actingAs($this->owner)
        ->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => true])
        ->assertNoContent();

    expect($backfill->fresh()->status)->toBe(SyncStatus::Pending)
        ->and($discovery->fresh()->high_watermark_at->equalTo(now()))->toBeTrue();
});

test('the owner turns it off', function (): void {
    enablePostHog();
    Bus::fake([TrackChannelSwitchToggled::class]);
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();

    $this->actingAs($this->owner)
        ->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => false])
        ->assertNoContent();

    expect($this->channel->fresh()->x_analytics_enabled_at)->toBeNull();
    Bus::assertDispatched(TrackChannelSwitchToggled::class, fn (TrackChannelSwitchToggled $job): bool => $job->event === XChannelSwitchEvent::AnalyticsDisabled);
});

test('tracking is skipped when PostHog is off', function (): void {
    config(['services.posthog.enabled' => false]);
    Bus::fake([TrackChannelSwitchToggled::class]);

    $this->actingAs($this->owner)->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => true])->assertNoContent();

    Bus::assertNotDispatched(TrackChannelSwitchToggled::class);
});

test('a workspace admin who is not the owner cannot change it', function (): void {
    $admin = workspaceMember($this->workspace, 'admin');

    $this->actingAs($admin)
        ->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => true])
        ->assertForbidden();

    expect($this->channel->fresh()->x_analytics_enabled_at)->toBeNull();
});

test('a channel that is not X is not found', function (): void {
    $linkedin = SocialAccount::factory()->linkedin()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->owner)
        ->putJson(route('app.channels.x-analytics.update', $linkedin), ['enabled' => true])
        ->assertNotFound();
});

test('a channel of another workspace is not found', function (): void {
    $other = SocialAccount::factory()->x()->create();

    $this->actingAs($this->owner)
        ->putJson(route('app.channels.x-analytics.update', $other), ['enabled' => true])
        ->assertNotFound();
});

test('the value must be a boolean', function (): void {
    $this->actingAs($this->owner)
        ->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => 'maybe'])
        ->assertJsonValidationErrors('enabled');
});

test('the route is not found with the wallet off', function (): void {
    config()->set('trypost.wallet.enabled', false);

    $this->actingAs($this->owner)
        ->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => true])
        ->assertNotFound();
});

test('the channel settings page tells the owner the toggle and the estimate', function (): void {
    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page
            ->where('channel.analytics_enabled', false)
            ->where('channel.can_toggle_x_analytics', true)
            ->where('xAnalyticsEstimate.per_post', '$0.03')
            ->where('xAnalyticsEstimate.followers_per_month', '$0.30'));
});

test('the estimate names the cost of importing the history', function (): void {
    config()->set('trypost.analytics.x_backfill_limit', 80);

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page
            ->where('xAnalyticsEstimate.history.count', 80)
            ->where('xAnalyticsEstimate.history.cost', '$0.40'));
});

test('the estimate names no import once it is done', function (SyncStatus $status, ?string $reason): void {
    AnalyticsSyncState::factory()->forAccount($this->channel)->create([
        'collector' => SyncCollector::PublicationBackfill,
        'status' => $status,
        'last_error_category' => $reason,
    ]);

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page->where('xAnalyticsEstimate.history', null));
})->with([
    'complete' => [SyncStatus::Complete, null],
    'provider limit' => [SyncStatus::ProviderLimited, 'provider_limited'],
    'our limit' => [SyncStatus::Partial, AnalyticsSyncState::X_BACKFILL_LIMIT_REACHED],
]);

test('the estimate still names the import while it would run again', function (SyncStatus $status, ?string $reason): void {
    AnalyticsSyncState::factory()->forAccount($this->channel)->create([
        'collector' => SyncCollector::PublicationBackfill,
        'status' => $status,
        'last_error_category' => $reason,
    ]);

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page->where('xAnalyticsEstimate.history.count', 50));
})->with([
    'pending' => [SyncStatus::Pending, null],
    'running' => [SyncStatus::Running, null],
    'refused' => [SyncStatus::Failed, 'permission'],
    'queue failed' => [SyncStatus::Failed, 'queue_failed'],
    'expired cursor' => [SyncStatus::Partial, 'reconnect_cursor_expired'],
]);

test('the estimate names no import when the limit is too small to run one', function (int $limit): void {
    config()->set('trypost.analytics.x_backfill_limit', $limit);

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page->where('xAnalyticsEstimate.history', null));
})->with([0, 3]);

test('the channel settings page does not offer the toggle to a workspace admin', function (): void {
    $admin = workspaceMember($this->workspace, 'admin');

    $this->actingAs($admin)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page->where('channel.can_toggle_x_analytics', false));
});

test('the channel settings page offers no X analytics toggle or cost with the wallet off', function (): void {
    config()->set('trypost.wallet.enabled', false);

    $this->actingAs($this->owner)
        ->get(route('app.channels.settings', $this->channel))
        ->assertInertia(fn ($page) => $page
            ->where('channel.analytics_enabled', true)
            ->where('channel.can_toggle_x_analytics', false)
            ->where('xAnalyticsEstimate', null));
});

test('insights says whether an X channel with analytics off ever had a read', function (): void {
    $this->actingAs($this->owner)
        ->get(route('app.channels.insights', $this->channel))
        ->assertInertia(fn ($page) => $page
            ->where('channel.analytics_enabled', false)
            ->where('hasStoredXReads', false));

    AnalyticsAccountDailySnapshot::factory()->create([
        ...AnalyticsAccountDailySnapshot::providerIdentityFor($this->channel),
        'social_account_id' => $this->channel->id,
        'social_account_key' => $this->channel->id,
        'platform' => $this->channel->platform,
    ]);

    $this->actingAs($this->owner)
        ->get(route('app.channels.insights', $this->channel))
        ->assertInertia(fn ($page) => $page->where('hasStoredXReads', true));
});

test('insights finds a past read of an X channel in its publication snapshots too', function (): void {
    $publication = analyticsPublicationFor($this->channel, ['remote_id' => '2117330256323379666']);
    AnalyticsPublicationDailySnapshot::factory()->create(['publication_id' => $publication->id]);

    $this->actingAs($this->owner)
        ->get(route('app.channels.insights', $this->channel))
        ->assertInertia(fn ($page) => $page->where('hasStoredXReads', true));
});

test('insights gives the X analytics estimate to an X channel only', function (): void {
    $bluesky = SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->owner)
        ->get(route('app.channels.insights', $this->channel))
        ->assertInertia(fn ($page) => $page->where('xAnalyticsEstimate.per_post', '$0.03'));

    $this->actingAs($this->owner)
        ->get(route('app.channels.insights', $bluesky))
        ->assertInertia(fn ($page) => $page->where('xAnalyticsEstimate', null)->where('hasStoredXReads', false));
});

test('setting the state it already has changes nothing and tracks nothing', function (): void {
    enablePostHog();
    AnalyticsSyncState::factory()->forAccount($this->channel)->create([
        'collector' => SyncCollector::PublicationDiscovery,
        'high_watermark_at' => now()->subDays(30),
    ]);
    Bus::fake([TrackChannelSwitchToggled::class]);

    $this->actingAs($this->owner)->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => true])->assertNoContent();
    $enabledAt = $this->channel->fresh()->x_analytics_enabled_at;
    $watermark = AnalyticsSyncState::query()->where('social_account_id', $this->channel->id)->forCollector(SyncCollector::PublicationDiscovery)->value('high_watermark_at');

    $this->travel(5)->minutes();
    $this->actingAs($this->owner)->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => true])->assertNoContent();

    expect($this->channel->fresh()->x_analytics_enabled_at->equalTo($enabledAt))->toBeTrue()
        ->and(AnalyticsSyncState::query()->where('social_account_id', $this->channel->id)->forCollector(SyncCollector::PublicationDiscovery)->value('high_watermark_at'))->toEqual($watermark);
    Bus::assertDispatchedTimes(TrackChannelSwitchToggled::class, 1);

    $this->actingAs($this->owner)->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => false])->assertNoContent();
    $this->actingAs($this->owner)->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => false])->assertNoContent();

    Bus::assertDispatchedTimes(TrackChannelSwitchToggled::class, 2);
});

test('listing channels runs no extra query per X channel', function (): void {
    $queriesFor = function (): int {
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->owner)->get(route('app.posts.index'))->assertOk();
        DB::disableQueryLog();

        return collect(DB::getQueryLog())->count();
    };

    $queriesFor();
    $withOneChannel = $queriesFor();

    SocialAccount::factory()->x()->count(2)->create(['workspace_id' => $this->workspace->id]);

    expect($queriesFor())->toBe($withOneChannel);
});
