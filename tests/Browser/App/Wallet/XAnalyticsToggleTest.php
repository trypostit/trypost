<?php

declare(strict_types=1);

use App\Enums\Analytics\SyncCollector;
use App\Enums\Analytics\SyncStatus;
use App\Enums\SocialAccount\Platform;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsSyncState;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Queue;

function xChannelSnapshot(SocialAccount $channel): AnalyticsAccountDailySnapshot
{
    return AnalyticsAccountDailySnapshot::factory()->create([
        ...AnalyticsAccountDailySnapshot::providerIdentityFor($channel),
        'social_account_id' => $channel->id,
        'social_account_key' => $channel->id,
        'platform' => $channel->platform,
    ]);
}

beforeEach(function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);

    $this->owner = workspaceOwner();
    $this->workspace = $this->owner->currentWorkspace;
    subscribeAccount($this->workspace->account);
    $this->channel = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    connectAiTo($this->owner->fresh());
});

test('the owner turns X analytics on from the channel settings', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-analytics-toggle');

    $page->assertSeeIn('@x-analytics-description', '$0.03')
        ->assertSeeIn('@x-analytics-description', '$0.30')
        ->assertSeeIn('@x-analytics-description', '$0.25');

    $page->click('@x-analytics-toggle');
    waitForState($page, '@x-analytics-toggle', "element.getAttribute('aria-checked') === 'true'");
    waitForDatabase($page, fn (): bool => filled($this->channel->fresh()->x_analytics_enabled_at));

    $page->assertNoJavaScriptErrors();
});

test('a workspace admin who is not the owner is told who can turn it on', function (): void {
    $admin = workspaceMember($this->workspace, 'admin');
    connectAiTo($admin);
    $this->actingAs($admin);

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-analytics-owner-only');

    $page->assertMissing('@x-analytics-toggle')->assertNoJavaScriptErrors();
});

test('insights of an X channel that never had a read offers to turn analytics on', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.insights', $this->channel));
    waitFor($page, '@x-analytics-empty');
    $page->assertSeeIn('@x-analytics-empty', '$0.25');

    $page->click('@x-analytics-enable');
    waitForGone($page, '@x-analytics-empty');
    waitForDatabase($page, fn (): bool => filled($this->channel->fresh()->x_analytics_enabled_at));

    $page->assertNoJavaScriptErrors();
});

test('insights of an X channel with stored numbers keeps them and offers to turn analytics on', function (): void {
    xChannelSnapshot($this->channel);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.insights', $this->channel));
    waitFor($page, '@x-analytics-notice');

    $page->assertMissing('@x-analytics-empty')
        ->assertSeeIn('@x-analytics-notice', '$0.25')
        ->assertNoJavaScriptErrors();
});

test('a workspace admin sees who can turn analytics on in insights', function (): void {
    $admin = workspaceMember($this->workspace, 'admin');
    connectAiTo($admin);
    $this->actingAs($admin);

    $page = visit(route('app.channels.insights', $this->channel));
    waitFor($page, '@x-analytics-owner-only');

    $page->assertMissing('@x-analytics-enable')->assertNoJavaScriptErrors();
});

test('a save the server refuses puts the toggle back and says so', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-analytics-toggle');
    $this->channel->forceFill(['platform' => Platform::LinkedIn])->save();

    $page->click('@x-analytics-toggle');
    waitForText($page, '[data-sonner-toast]', trans('channels.x_analytics.save_failed'));
    waitForState($page, '@x-analytics-toggle', "element.getAttribute('aria-checked') === 'false' && !element.disabled");

    expect($this->channel->fresh()->x_analytics_enabled_at)->toBeNull();
    $page->assertNoJavaScriptErrors();
});

test('a save that never reaches the server puts the toggle back and says so', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-analytics-toggle');
    failPutRequests($page);

    $page->click('@x-analytics-toggle');
    waitForText($page, '[data-sonner-toast]', trans('channels.x_analytics.save_failed'));
    waitForState($page, '@x-analytics-toggle', "element.getAttribute('aria-checked') === 'false' && !element.disabled");

    expect($this->channel->fresh()->x_analytics_enabled_at)->toBeNull();
    $page->assertNoJavaScriptErrors();
});

test('the toggle is disabled while a save is in flight', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));

    holdRequests($page, 'PUT');

    $page->click('@x-analytics-toggle');
    waitForState($page, '@x-analytics-toggle', 'element.disabled');
    releaseHeldRequests($page);
    waitForState($page, '@x-analytics-toggle', '!element.disabled');
    $page->assertNoJavaScriptErrors();
});

test('the owner turns X analytics off from the channel settings', function (): void {
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitForState($page, '@x-analytics-toggle', "element.getAttribute('aria-checked') === 'true'");

    $page->click('@x-analytics-toggle');
    waitForState($page, '@x-analytics-toggle', "element.getAttribute('aria-checked') === 'false'");
    waitForDatabase($page, fn (): bool => blank($this->channel->fresh()->x_analytics_enabled_at));

    $page->assertNoJavaScriptErrors();
});

test('the insights notice turns X analytics on and goes away', function (): void {
    xChannelSnapshot($this->channel);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.insights', $this->channel));
    waitFor($page, '@x-analytics-notice');

    $page->click('@x-analytics-notice-enable');
    waitForGone($page, '@x-analytics-notice');
    waitForDatabase($page, fn (): bool => filled($this->channel->fresh()->x_analytics_enabled_at));

    $page->assertMissing('@x-analytics-empty')->assertNoJavaScriptErrors();
});

test('insights of an X channel with analytics on shows neither the empty state nor the notice', function (): void {
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.insights', $this->channel));
    waitFor($page, '@insights-page-header');

    $page->assertMissing('@x-analytics-empty')
        ->assertMissing('@x-analytics-notice')
        ->assertNoJavaScriptErrors();
});

test('with the wallet off there is no X analytics empty state or setting', function (): void {
    config()->set('trypost.wallet.enabled', false);
    $this->actingAs($this->owner->fresh());

    $insights = visit(route('app.channels.insights', $this->channel));
    waitFor($insights, '@insights-page-header');
    $insights->assertMissing('@x-analytics-empty')
        ->assertMissing('@x-analytics-notice')
        ->assertNoJavaScriptErrors();

    $settings = visit(route('app.channels.settings', $this->channel));
    waitFor($settings, '@channel-settings-page');
    $settings->assertMissing('@x-analytics-setting')->assertNoJavaScriptErrors();
});

test('an enable the server refuses from the empty state says so and keeps it', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.insights', $this->channel));
    waitFor($page, '@x-analytics-empty');
    $this->channel->forceFill(['platform' => Platform::LinkedIn])->save();

    $page->click('@x-analytics-enable');
    waitForText($page, '[data-sonner-toast]', trans('channels.x_analytics.save_failed'));

    expect($this->channel->fresh()->x_analytics_enabled_at)->toBeNull();
    $page->assertVisible('@x-analytics-empty')->assertNoJavaScriptErrors();
});

test('insights of an X channel with Insights on and an empty balance asks the owner to add funds', function (): void {
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.insights', $this->channel));
    waitFor($page, '@x-analytics-unfunded');

    $page->assertVisible('@x-analytics-unfunded-top-up')
        ->assertMissing('@x-analytics-notice')
        ->assertNoJavaScriptErrors();
});

test('turning Insights on with an empty balance tells the owner the reads need funds', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-analytics-toggle');
    $page->assertMissing('@x-analytics-unfunded');

    $page->click('@x-analytics-toggle');
    waitFor($page, '@x-analytics-unfunded');

    $page->assertVisible('@x-analytics-unfunded-top-up')->assertNoJavaScriptErrors();
});

test('the description names no import once the history is imported', function (): void {
    AnalyticsSyncState::factory()->forAccount($this->channel)->create([
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::Complete,
    ]);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-analytics-description');

    $page->assertSeeIn('@x-analytics-description', '$0.30')
        ->assertDontSeeIn('@x-analytics-description', '$0.25')
        ->assertNoJavaScriptErrors();
});

test('the balance notice goes away once funds land and the owner comes back', function (): void {
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.insights', $this->channel));
    waitFor($page, '@x-analytics-unfunded');
    $page->assertMissing('@analytics-import-coverage');

    setSignedInWalletBalance(5_000_000);
    $page->script("window.dispatchEvent(new Event('focus'))");

    waitForGone($page, '@x-analytics-unfunded');
    $page->assertNoJavaScriptErrors();
});

test('a workspace admin reads who can add the funds, with no link', function (): void {
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();
    $admin = workspaceMember($this->workspace, 'admin');
    connectAiTo($admin);
    $this->actingAs($admin);

    $page = visit(route('app.channels.insights', $this->channel));
    waitForText($page, '@x-analytics-unfunded', $this->owner->name);

    $page->assertMissing('@x-analytics-unfunded-top-up')
        ->assertMissing('@x-analytics-unfunded-subscribe')
        ->assertNoJavaScriptErrors();
});

test('an owner without a subscription is asked to subscribe for the Insights', function (): void {
    putOnGenericTrial($this->workspace->account);
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.insights', $this->channel));
    waitFor($page, '@x-analytics-unfunded-subscribe');

    $page->assertMissing('@x-analytics-unfunded-top-up')->assertNoJavaScriptErrors();
});

test('insights of an X channel with Insights off says nothing about the balance', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.insights', $this->channel));
    waitFor($page, '@x-analytics-empty');

    $page->assertMissing('@x-analytics-unfunded')->assertNoJavaScriptErrors();
});
