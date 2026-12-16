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
use Illuminate\Support\Facades\Queue;

const YOUTUBE_NAMES_TOP_POSTS = '[data-testid="analytics-section"]:has([data-testid="analytics-top-post"])';
const YOUTUBE_NAMES_PERFORMANCE = '[data-testid="analytics-section"]:has([data-testid="analytics-performance-caption"])';
const YOUTUBE_NAMES_FOLLOWERS = '[data-testid="analytics-section"]:has([data-testid="analytics-followers-subtitle"])';

function youtubeNamesBrowserChannel(User $user, Platform $platform): SocialAccount
{
    $account = SocialAccount::factory()->create([
        'workspace_id' => $user->current_workspace_id,
        'platform' => $platform,
    ]);

    AnalyticsAccountDailySnapshot::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
        'platform' => $platform,
        'network' => $platform->network(),
        'platform_user_id' => $account->platform_user_id,
        'date' => now()->subDay()->toDateString(),
        'followers_count' => 500,
    ]);

    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
        'platform' => $platform,
        'network' => $platform->network(),
        'platform_user_id' => $account->platform_user_id,
        'provider_published_at' => now()->subDays(3)->setTime(10, 0),
    ]);
    AnalyticsPublicationDailySnapshot::factory()->create([
        'publication_id' => $publication->id,
        'date' => now()->subDays(3)->toDateString(),
        'reactions_count' => 40,
        'comments_count' => 2,
        'views_count' => 300,
    ]);

    return $account;
}

beforeEach(function () {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    $this->user = $user->fresh();
});

test('workspace insights of a youtube channel call followers subscribers and reactions likes, with the like icon', function () {
    youtubeNamesBrowserChannel($this->user, Platform::YouTube);

    $this->actingAs($this->user);
    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-top-post');

    foreach (['@analytics-summary', YOUTUBE_NAMES_TOP_POSTS, YOUTUBE_NAMES_PERFORMANCE, YOUTUBE_NAMES_FOLLOWERS] as $section) {
        $page->assertDontSeeIn($section, 'Followers')
            ->assertDontSeeIn($section, 'Reactions');
    }

    $page->assertSeeIn('@analytics-summary', 'Total Subscribers')
        ->assertSeeIn('@analytics-summary', 'Likes')
        ->assertPresent('[data-testid="analytics-summary"] [data-testid="like-icon"]')
        ->assertSeeIn('@top-reactions', 'Likes')
        ->assertPresent('[data-testid="top-reactions"] [data-testid="like-icon"]')
        ->assertSeeIn('@analytics-top-post', 'Likes')
        ->assertSeeIn(YOUTUBE_NAMES_PERFORMANCE, 'Likes')
        ->assertPresent(YOUTUBE_NAMES_PERFORMANCE.' [data-testid="like-icon"]')
        ->assertSeeIn(YOUTUBE_NAMES_FOLLOWERS.' [data-testid="analytics-section-title"]', 'Subscribers')
        ->assertSeeIn(YOUTUBE_NAMES_FOLLOWERS, 'Total Subscribers')
        ->hover('@analytics-top-posts-about');
    waitForText($page, '[role="tooltip"]', 'Your five videos from this period with the most likes or comments.');

    $page->assertNoJavaScriptErrors();
});

test('workspace insights of other networks keep followers and reactions', function () {
    youtubeNamesBrowserChannel($this->user, Platform::Instagram);

    $this->actingAs($this->user);
    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-top-post');

    $page->assertSeeIn('@analytics-summary', 'Total Followers')
        ->assertSeeIn('@analytics-summary', 'Reactions')
        ->assertMissing('[data-testid="analytics-summary"] [data-testid="like-icon"]')
        ->assertSeeIn('@top-reactions', 'Reactions')
        ->assertSeeIn(YOUTUBE_NAMES_FOLLOWERS, 'Total Followers')
        ->assertNoJavaScriptErrors();
});

test('a youtube channel insights page calls followers subscribers and reactions likes', function () {
    $channel = youtubeNamesBrowserChannel($this->user, Platform::YouTube);

    $this->actingAs($this->user);
    $page = visit(route('app.channels.insights', $channel));
    waitFor($page, '@insights-card-reactions');

    $page->assertDontSeeIn('@analytics-summary', 'Followers')
        ->assertDontSeeIn('@analytics-summary', 'Reactions')
        ->assertSeeIn('@insights-card-reactions', 'Likes')
        ->assertPresent('[data-testid="insights-card-reactions"] [data-testid="like-icon"]')
        ->assertNoJavaScriptErrors();
});

test('workspace insights filtered to a youtube channel call followers subscribers', function () {
    $youtube = youtubeNamesBrowserChannel($this->user, Platform::YouTube);
    youtubeNamesBrowserChannel($this->user, Platform::Instagram);

    $this->actingAs($this->user);
    $page = visit(route('app.insights', ['channels' => [$youtube->id]]));
    waitFor($page, '@analytics-top-post');

    $page->assertDontSeeIn('@analytics-summary', 'Followers')
        ->assertSeeIn('@analytics-summary', 'Likes')
        ->assertSeeIn(YOUTUBE_NAMES_FOLLOWERS, 'Total Subscribers')
        ->assertNoJavaScriptErrors();
});

test('workspace insights of youtube and another network keep followers and reactions', function () {
    youtubeNamesBrowserChannel($this->user, Platform::YouTube);
    youtubeNamesBrowserChannel($this->user, Platform::Instagram);

    $this->actingAs($this->user);
    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-top-post');

    $page->assertSeeIn('@analytics-summary', 'Total Followers')
        ->assertSeeIn('@analytics-summary', 'Reactions')
        ->assertSeeIn(YOUTUBE_NAMES_FOLLOWERS, 'Total Followers')
        ->assertNoJavaScriptErrors();
});

test('a youtube channel insights page turns export off and says why', function () {
    $channel = youtubeNamesBrowserChannel($this->user, Platform::YouTube);

    $this->actingAs($this->user);
    $page = visit(route('app.channels.insights', $channel));
    waitFor($page, '@insights-export');

    $page->assertAttribute('@insights-export', 'disabled', '')
        ->hover('@insights-export-unavailable');
    waitForText($page, '[role="tooltip"]', 'YouTube data export is unavailable.');

    $page->assertNoJavaScriptErrors();
});

test('another network channel insights page keeps export on', function () {
    $channel = youtubeNamesBrowserChannel($this->user, Platform::Instagram);

    $this->actingAs($this->user);
    $page = visit(route('app.channels.insights', $channel));
    waitFor($page, '@insights-export');

    $page->assertAttributeMissing('@insights-export', 'disabled')
        ->assertMissing('@insights-export-unavailable')
        ->assertNoJavaScriptErrors();
});

test('workspace insights filtered to youtube channels only turn export off', function () {
    $first = youtubeNamesBrowserChannel($this->user, Platform::YouTube);
    $second = youtubeNamesBrowserChannel($this->user, Platform::YouTube);
    youtubeNamesBrowserChannel($this->user, Platform::Instagram);

    $this->actingAs($this->user);
    $page = visit(route('app.insights', ['channels' => [$first->id, $second->id]]));
    waitFor($page, '@insights-export');

    $page->assertAttribute('@insights-export', 'disabled', '')
        ->hover('@insights-export-unavailable');
    waitForText($page, '[role="tooltip"]', 'YouTube data export is unavailable.');

    $page->assertNoJavaScriptErrors();
});

test('workspace insights with youtube and another network keep export on', function () {
    youtubeNamesBrowserChannel($this->user, Platform::YouTube);
    youtubeNamesBrowserChannel($this->user, Platform::Instagram);

    $this->actingAs($this->user);
    $page = visit(route('app.insights'));
    waitFor($page, '@insights-export');

    $page->assertAttributeMissing('@insights-export', 'disabled')
        ->assertNoJavaScriptErrors();
});
