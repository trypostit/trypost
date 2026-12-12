<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsSyncState;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    config()->set('trypost.self_hosted', false);
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);

    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->workspace->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    subscribeAccount($this->workspace->account);
    $this->channel = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    connectAiTo($this->owner->fresh());
});

test('the owner turns X analytics on from the channel settings', function () {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-analytics-toggle');

    $page->assertSeeIn('@x-analytics-description', '$0.03')
        ->assertSeeIn('@x-analytics-description', '$0.30');

    $page->click('@x-analytics-toggle');
    waitForState($page, '@x-analytics-toggle', "element.getAttribute('aria-checked') === 'true'");
    waitForDatabase($page, fn (): bool => $this->channel->fresh()->x_analytics_enabled_at !== null);

    $page->assertNoJavaScriptErrors();
});

test('a workspace admin who is not the owner is told who can turn it on', function () {
    $admin = workspaceMember($this->workspace, 'admin');
    connectAiTo($admin);
    $this->actingAs($admin);

    $page = visit(route('app.channels.settings', $this->channel));
    waitFor($page, '@x-analytics-owner-only');

    $page->assertMissing('@x-analytics-toggle')->assertNoJavaScriptErrors();
});

test('insights of an X channel that never had a read offers to turn analytics on', function () {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.insights', $this->channel));
    waitFor($page, '@x-analytics-empty');

    $page->click('@x-analytics-enable');
    waitForGone($page, '@x-analytics-empty');
    waitForDatabase($page, fn (): bool => $this->channel->fresh()->x_analytics_enabled_at !== null);

    $page->assertNoJavaScriptErrors();
});

test('insights of an X channel with stored numbers keeps them and offers to turn analytics on', function () {
    AnalyticsAccountDailySnapshot::factory()->create([
        ...AnalyticsSyncState::providerIdentityFor($this->channel),
        'social_account_id' => $this->channel->id,
        'social_account_key' => $this->channel->id,
        'platform' => $this->channel->platform,
    ]);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.insights', $this->channel));
    waitFor($page, '@x-analytics-notice');

    $page->assertMissing('@x-analytics-empty')->assertNoJavaScriptErrors();
});

test('a workspace admin sees who can turn analytics on in insights', function () {
    $admin = workspaceMember($this->workspace, 'admin');
    connectAiTo($admin);
    $this->actingAs($admin);

    $page = visit(route('app.channels.insights', $this->channel));
    waitFor($page, '@x-analytics-owner-only');

    $page->assertMissing('@x-analytics-enable')->assertNoJavaScriptErrors();
});

test('a save the server refuses puts the toggle back and says so', function () {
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

test('the toggle is disabled while a save is in flight', function () {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    rememberElement($page, '@x-analytics-toggle', 'toggle');
    $page->script("window.__remembered.toggle.addEventListener('click', () => { window.__disabledAfterClick = null; setTimeout(() => { window.__disabledAfterClick = window.__remembered.toggle.disabled; }, 0); })");

    $page->click('@x-analytics-toggle');
    waitForCondition($page, 'window.__disabledAfterClick === true || window.__disabledAfterClick === false');

    $page->assertScript('window.__disabledAfterClick', true)
        ->assertNoJavaScriptErrors();
});

test('the owner turns X analytics off from the channel settings', function () {
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.settings', $this->channel));
    waitForState($page, '@x-analytics-toggle', "element.getAttribute('aria-checked') === 'true'");

    $page->click('@x-analytics-toggle');
    waitForState($page, '@x-analytics-toggle', "element.getAttribute('aria-checked') === 'false'");
    waitForDatabase($page, fn (): bool => $this->channel->fresh()->x_analytics_enabled_at === null);

    $page->assertNoJavaScriptErrors();
});

test('the insights notice turns X analytics on and goes away', function () {
    AnalyticsAccountDailySnapshot::factory()->create([
        ...AnalyticsSyncState::providerIdentityFor($this->channel),
        'social_account_id' => $this->channel->id,
        'social_account_key' => $this->channel->id,
        'platform' => $this->channel->platform,
    ]);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.insights', $this->channel));
    waitFor($page, '@x-analytics-notice');

    $page->click('@x-analytics-notice @x-analytics-enable');
    waitForGone($page, '@x-analytics-notice');
    waitForDatabase($page, fn (): bool => $this->channel->fresh()->x_analytics_enabled_at !== null);

    $page->assertMissing('@x-analytics-empty')->assertNoJavaScriptErrors();
});

test('insights of an X channel with analytics on shows neither the empty state nor the notice', function () {
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.insights', $this->channel));
    waitFor($page, '@insights-page-header');

    $page->assertMissing('@x-analytics-empty')
        ->assertMissing('@x-analytics-notice')
        ->assertNoJavaScriptErrors();
});

test('a self-hosted install shows no X analytics empty state or setting', function () {
    config()->set('trypost.self_hosted', true);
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

test('an enable the server refuses from the empty state says so and keeps it', function () {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.channels.insights', $this->channel));
    waitFor($page, '@x-analytics-empty');
    $this->channel->forceFill(['platform' => Platform::LinkedIn])->save();

    $page->click('@x-analytics-empty @x-analytics-enable');
    waitForText($page, '[data-sonner-toast]', trans('channels.x_analytics.save_failed'));

    expect($this->channel->fresh()->x_analytics_enabled_at)->toBeNull();
    $page->assertVisible('@x-analytics-empty')->assertNoJavaScriptErrors();
});
