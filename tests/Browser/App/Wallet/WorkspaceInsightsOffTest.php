<?php

declare(strict_types=1);

use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);

    $this->owner = workspaceOwner();
    $this->workspace = $this->owner->currentWorkspace;
    subscribeAccount($this->workspace->account);
    $this->xChannel = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    connectAiTo($this->owner->fresh());
});

test('with only an X channel whose insights are off the owner is sent to turn them on', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-empty-turn-on-insights');

    $page->assertSeeIn('@analytics-empty-title', trans_choice('analytics.dashboard.insights_off_title', 1))
        ->click('@analytics-empty-turn-on-insights');
    waitForPath($page, route('app.channels.insights', $this->xChannel, absolute: false));

    $page->assertNoJavaScriptErrors();
});

test('a workspace admin is told who can turn the insights on', function (): void {
    $admin = workspaceMember($this->workspace, 'admin');
    connectAiTo($admin);
    $this->actingAs($admin);

    $page = visit(route('app.insights'));
    waitForText($page, '@analytics-empty-body', trans_choice('analytics.dashboard.insights_off_member_body', 1));

    $page->assertMissing('@analytics-empty-turn-on-insights')
        ->assertNoJavaScriptErrors();
});

test('the channel filter shows an X channel whose insights are off as a disabled row that sends the owner to its settings', function (): void {
    $instagram = SocialAccount::factory()->instagram()->create(['workspace_id' => $this->workspace->id]);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-channel-filter');
    $page->click('@analytics-channel-filter');
    waitForState($page, "@analytics-channel-option-{$this->xChannel->id}", "element.getAttribute('aria-disabled') === 'true' && element.tagName === 'DIV' && !element.querySelector('a')");
    waitForState($page, "@analytics-channel-checkbox-{$this->xChannel->id}", 'element.disabled === true');

    $page->assertVisible("@analytics-channel-checkbox-{$instagram->id}")
        ->click('@analytics-channel-toggle-all');
    waitForState($page, "@analytics-channel-checkbox-{$instagram->id}", "element.getAttribute('data-state') === 'checked'");
    waitForText($page, '@analytics-channel-count', '1');

    $page->hover("@analytics-channel-option-{$this->xChannel->id}");
    waitFor($page, "@analytics-channel-insights-off-{$this->xChannel->id}-card");
    waitForState($page, "@analytics-channel-checkbox-{$this->xChannel->id}", "element.getAttribute('data-state') !== 'checked'");
    waitForText($page, '@analytics-channel-count', '1');
    $page->assertVisible("@analytics-channel-option-{$instagram->id}")
        ->assertSeeIn("@analytics-channel-insights-off-{$this->xChannel->id}-card", __('analytics.dashboard.channel_insights_off_body'))
        ->assertMissing("@analytics-channel-insights-off-{$this->xChannel->id}-owner-only")
        ->click("@analytics-channel-insights-off-{$this->xChannel->id}-turn-on");
    waitForPath($page, route('app.channels.settings', $this->xChannel, absolute: false));

    $page->assertNoJavaScriptErrors();
});

test('a workspace admin sees in the channel filter that only the account owner can turn the insights on', function (): void {
    SocialAccount::factory()->instagram()->create(['workspace_id' => $this->workspace->id]);
    $admin = workspaceMember($this->workspace, 'admin');
    connectAiTo($admin);
    $this->actingAs($admin);

    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-channel-filter');
    $page->click('@analytics-channel-filter');
    waitFor($page, "@analytics-channel-option-{$this->xChannel->id}");
    $page->hover("@analytics-channel-option-{$this->xChannel->id}");
    waitForText($page, "@analytics-channel-insights-off-{$this->xChannel->id}-owner-only", __('analytics.dashboard.channel_insights_off_owner_only'));

    $page->assertMissing("@analytics-channel-insights-off-{$this->xChannel->id}-turn-on")
        ->assertDontSeeIn("@analytics-channel-insights-off-{$this->xChannel->id}-card", __('analytics.dashboard.channel_insights_off_body'))
        ->assertNoJavaScriptErrors();
});
