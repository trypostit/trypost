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

test('with only an X channel whose insights are off the owner is sent to turn them on', function () {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-empty-turn-on-insights');

    $page->assertSeeIn('@analytics-empty-title', trans_choice('analytics.dashboard.insights_off_title', 1))
        ->click('@analytics-empty-turn-on-insights');
    waitForPath($page, route('app.channels.insights', $this->xChannel, absolute: false));

    $page->assertNoJavaScriptErrors();
});

test('a workspace admin is told who can turn the insights on', function () {
    $admin = workspaceMember($this->workspace, 'admin');
    connectAiTo($admin);
    $this->actingAs($admin);

    $page = visit(route('app.insights'));
    waitForText($page, '@analytics-empty-body', trans_choice('analytics.dashboard.insights_off_member_body', 1));

    $page->assertMissing('@analytics-empty-turn-on-insights')
        ->assertNoJavaScriptErrors();
});

test('the channel filter shows an X channel whose insights are off as a link to its insights', function () {
    $instagram = SocialAccount::factory()->instagram()->create(['workspace_id' => $this->workspace->id]);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-channel-filter');
    $page->click('@analytics-channel-filter');
    waitFor($page, "@analytics-channel-insights-off-{$this->xChannel->id}");

    $page->assertMissing("@analytics-channel-checkbox-{$this->xChannel->id}")
        ->assertVisible("@analytics-channel-checkbox-{$instagram->id}")
        ->click('@analytics-channel-toggle-all');
    waitForState($page, "@analytics-channel-checkbox-{$instagram->id}", "element.getAttribute('data-state') === 'checked'");
    waitForText($page, '@analytics-channel-count', '1');

    $page->click("@analytics-channel-option-{$this->xChannel->id}");
    waitForPath($page, route('app.channels.insights', $this->xChannel, absolute: false));

    $page->assertNoJavaScriptErrors();
});
