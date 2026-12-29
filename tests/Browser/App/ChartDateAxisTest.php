<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsPublicationDailySnapshot;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    $channel = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::Instagram]);
    $this->today = CarbonImmutable::today('UTC');
    $identity = [
        'workspace_id' => $workspace->id,
        'social_account_id' => $channel->id,
        'social_account_key' => $channel->id,
        'platform' => $channel->platform,
        'network' => $channel->platform->network(),
        'platform_user_id' => $channel->platform_user_id,
    ];

    foreach ([...range(0, 30), 299] as $daysAgo) {
        AnalyticsAccountDailySnapshot::factory()->create([...$identity, 'date' => $this->today->subDays($daysAgo)->toDateString(), 'followers_count' => 1234567 - $daysAgo * 50]);
    }

    $publication = AnalyticsPublication::factory()->create([...$identity, 'provider_published_at' => $this->today->subDays(3)->setTime(10, 0)]);
    AnalyticsPublicationDailySnapshot::factory()->create(['publication_id' => $publication->id]);

    $this->actingAs($user);
});

test('the followers and posts charts keep their dates readable', function (string $button, string $chart, int $days, int $width, string $format) {
    $start = $this->today->subDays($days - 1);
    $page = visit(route('app.insights', ['start' => $start->toDateString(), 'end' => $this->today->toDateString()]))->resize($width, 844);
    waitFor($page, $button);
    $page->click($button);
    $dates = expectReadableDates($page, $chart);

    expect($dates->count())->toBeGreaterThanOrEqual(3)
        ->and($dates->first())->toBe($start->format($format));

    $page->assertNoJavaScriptErrors();
})->with([
    'followers' => ['@followers-line', '@followers-unovis-chart'],
    'posts' => ['@posts-stacked', '@posts-unovis-chart'],
])->with(['a week' => 7, 'a month' => 30])->with(['phone' => [390, 'm/d'], 'desktop' => [1280, 'j M']]);

test('the posts chart names the months of a long range', function (int $width) {
    $start = $this->today->subDays(299);
    $page = visit(route('app.insights', ['start' => $start->toDateString(), 'end' => $this->today->toDateString()]))->resize($width, 844);
    waitFor($page, '@posts-stacked');
    $page->click('@posts-stacked');
    $dates = expectReadableDates($page, '@posts-unovis-chart');

    expect($dates->count())->toBeGreaterThanOrEqual(3)
        ->and($dates->first())->toBe($start->format('M Y'));
})->with(['phone' => 390, 'desktop' => 1280]);

test('the posts chart names the whole week in its tooltip', function () {
    $page = visit(route('app.insights', ['start' => $this->today->subDays(29)->toDateString(), 'end' => $this->today->toDateString()]));
    waitFor($page, '@posts-stacked');
    $page->click('@posts-stacked');
    waitFor($page, '@analytics-post-bar');
    $page->hover('[data-testid="analytics-post-bar"] >> nth=0');
    waitFor($page, '@analytics-chart-tooltip');

    expect($page->text('@analytics-chart-tooltip'))->toMatch('/\d+ [A-Z][a-z]{2} – \d+ [A-Z][a-z]{2}/');
});
