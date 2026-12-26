<?php

declare(strict_types=1);

use App\Enums\Analytics\DateRangePreset;
use App\Enums\SocialAccount\Platform;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
});

function analyticsPresetUserWithSnapshot(string $date): User
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $user->update(['current_workspace_id' => $workspace->id]);
    $account = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::Instagram]);
    AnalyticsAccountDailySnapshot::factory()->create([
        'workspace_id' => $workspace->id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
        'platform' => Platform::Instagram,
        'network' => Platform::Instagram->network(),
        'platform_user_id' => $account->platform_user_id,
        'date' => $date,
        'followers_count' => 10,
    ]);

    return $user;
}

test('month presets follow the user calendar day rather than the UTC day', function (): void {
    $firstOfNextMonth = now('UTC')->addMonthNoOverflow()->startOfMonth();
    $this->travelTo($firstOfNextMonth->setTime(2, 30));
    $saoPauloToday = $firstOfNextMonth->subDay();

    expect(DateRangePreset::MonthToDate->dates('America/Sao_Paulo'))
        ->toBe(['start' => $saoPauloToday->startOfMonth()->toDateString(), 'end' => $saoPauloToday->toDateString()]);
});

test('a viewer stored with an alias missing from PHP\'s list still opens insights', function (): void {
    $user = analyticsPresetUserWithSnapshot(now('UTC')->subDay()->toDateString());
    $user->update(['timezone' => 'Canada/East-Saskatchewan']);

    $this->actingAs($user)
        ->get(route('app.insights', ['range' => '7d']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('app/insights/Index'));
});

test('an unknown preset is rejected', function (): void {
    $user = analyticsPresetUserWithSnapshot('2026-09-20');

    $this->actingAs($user)
        ->get(route('app.insights', ['range' => 'forever']))
        ->assertSessionHasErrors('range');
});

test('custom requires both dates', function (): void {
    $user = analyticsPresetUserWithSnapshot('2026-09-20');

    $this->actingAs($user)
        ->get(route('app.insights', ['range' => 'custom']))
        ->assertSessionHasErrors(['start', 'end']);
});

test('a preset resolves in the user time zone and is not clamped to the available data', function (): void {
    $this->travelTo('2026-09-30 12:00 UTC');
    $user = analyticsPresetUserWithSnapshot('2026-09-28');

    $this->actingAs($user)
        ->get(route('app.insights', ['range' => '7d']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('report.filters.range', '7d')
            ->where('report.range.start', '2026-09-24')
            ->where('report.range.end', '2026-09-30')
            ->where('report.filters.start', '2026-09-24')
            ->where('report.filters.end', '2026-09-30')
            ->where('report.bounds.max', '2026-09-28')
            ->etc());
});

test('a custom range is still clamped to the available data', function (): void {
    $user = analyticsPresetUserWithSnapshot('2026-09-20');

    $this->actingAs($user)
        ->get(route('app.insights', ['range' => 'custom', 'start' => '2026-09-01', 'end' => '2026-09-30']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('report.filters.range', 'custom')
            ->where('report.range.start', '2026-09-20')
            ->where('report.range.end', '2026-09-20')
            ->etc());
});

test('no range resolves through the default preset in the user time zone', function (): void {
    $this->travelTo('2026-10-01 02:00 UTC');
    $user = analyticsPresetUserWithSnapshot('2026-09-20');
    $user->update(['timezone' => 'America/Sao_Paulo']);

    $this->actingAs($user)
        ->get(route('app.insights'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('report.filters.range', DateRangePreset::DEFAULT->value)
            ->where('report.range.start', '2026-09-01')
            ->where('report.range.end', '2026-09-30')
            ->etc());
});

test('empty dates with a preset range are ignored instead of rejected', function (): void {
    $this->travelTo('2026-09-30 12:00 UTC');
    $user = analyticsPresetUserWithSnapshot('2026-09-20');

    $this->actingAs($user)
        ->get(route('app.insights', ['range' => '7d', 'start' => '', 'end' => '']))
        ->assertOk()
        ->assertSessionHasNoErrors()
        ->assertInertia(fn (Assert $page) => $page
            ->where('report.filters.range', '7d')
            ->where('report.range.start', '2026-09-24')
            ->where('report.range.end', '2026-09-30')
            ->etc());
});
