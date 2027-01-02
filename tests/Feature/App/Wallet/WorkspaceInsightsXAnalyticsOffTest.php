<?php

declare(strict_types=1);

use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);

    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->workspace->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    subscribeAccount($this->workspace->account);
});

function insightsOffOf(array $channels, SocialAccount $channel): bool
{
    return data_get(collect($channels)->firstWhere('id', $channel->id), 'insights_off');
}

test('each channel option says whether its insights are off', function (): void {
    $xOff = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    $xOn = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id, 'x_analytics_enabled_at' => now()]);
    $instagram = SocialAccount::factory()->instagram()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->owner)
        ->get(route('app.insights'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('channelOptions', 3)
            ->where('channelOptions', fn ($channels): bool => insightsOffOf($channels->all(), $xOff)
                && ! insightsOffOf($channels->all(), $xOn)
                && ! insightsOffOf($channels->all(), $instagram))
            ->where('canTurnOnInsights', true));
});

test('an X channel has insights on while the wallet is off', function (): void {
    config()->set('trypost.wallet.enabled', false);
    SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->owner)
        ->get(route('app.insights'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('channelOptions.0.insights_off', false)
            ->where('canTurnOnInsights', false));
});

test('a workspace admin who is not the owner cannot turn insights on', function (): void {
    SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    $admin = workspaceMember($this->workspace, 'admin');

    $this->actingAs($admin)
        ->get(route('app.insights'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('channelOptions.0.insights_off', true)
            ->where('canTurnOnInsights', false));
});

test('without a channel whose insights are off there is nothing to turn on', function (): void {
    SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id, 'x_analytics_enabled_at' => now()]);

    $this->actingAs($this->owner)
        ->get(route('app.insights'))
        ->assertInertia(fn (Assert $page) => $page->where('canTurnOnInsights', false));
});
