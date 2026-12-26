<?php

declare(strict_types=1);

use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsPublicationDailySnapshot;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Arr;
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

function youtubeNamesPreviousPeriod(SocialAccount $account): void
{
    AnalyticsAccountDailySnapshot::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
        'platform' => $account->platform,
        'network' => $account->platform->network(),
        'platform_user_id' => $account->platform_user_id,
        'date' => now()->subDays(40)->toDateString(),
        'followers_count' => 450,
    ]);

    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
        'platform' => $account->platform,
        'network' => $account->platform->network(),
        'platform_user_id' => $account->platform_user_id,
        'provider_published_at' => now()->subDays(40)->setTime(10, 0),
    ]);
    AnalyticsPublicationDailySnapshot::factory()->create([
        'publication_id' => $publication->id,
        'date' => now()->subDays(40)->toDateString(),
        'reactions_count' => 10,
        'comments_count' => 1,
        'views_count' => 100,
    ]);
}

beforeEach(function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    $this->user = $user->fresh();
});

test('workspace insights of a youtube channel call followers subscribers and reactions likes, with the like icon', function (): void {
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

test('workspace insights of other networks keep followers and reactions', function (): void {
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

test('a youtube channel insights page calls followers subscribers and reactions likes', function (): void {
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

test('workspace insights filtered to a youtube channel call followers subscribers', function (): void {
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

test('workspace insights of youtube and another network keep followers and reactions', function (): void {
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

test('a youtube channel insights page turns export off and says why', function (): void {
    $channel = youtubeNamesBrowserChannel($this->user, Platform::YouTube);

    $this->actingAs($this->user);
    $page = visit(route('app.channels.insights', $channel));
    waitFor($page, '@insights-export');

    $page->assertAttribute('@insights-export', 'disabled', '')
        ->hover('@insights-export-unavailable');
    waitForText($page, '[role="tooltip"]', 'YouTube data export is unavailable.');

    $page->assertNoJavaScriptErrors();
});

test('another network channel insights page keeps export on', function (): void {
    $channel = youtubeNamesBrowserChannel($this->user, Platform::Instagram);

    $this->actingAs($this->user);
    $page = visit(route('app.channels.insights', $channel));
    waitFor($page, '@insights-export');

    $page->assertAttributeMissing('@insights-export', 'disabled')
        ->assertMissing('@insights-export-unavailable')
        ->assertNoJavaScriptErrors();
});

test('workspace insights filtered to youtube channels only turn export off', function (): void {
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

test('workspace insights with youtube and another network keep export on and say youtube is left out of it', function (): void {
    youtubeNamesBrowserChannel($this->user, Platform::YouTube);
    youtubeNamesBrowserChannel($this->user, Platform::Instagram);

    $this->actingAs($this->user);
    $page = visit(route('app.insights'));
    waitFor($page, '@insights-export');

    $page->assertAttributeMissing('@insights-export', 'disabled')
        ->click('@insights-export');
    waitFor($page, '@insights-export-youtube-left-out');

    $page->assertSeeIn('@insights-export-youtube-left-out', "YouTube data isn't included in the export.")
        ->assertNoJavaScriptErrors();
});

test('a youtube channel insights page shows no engagement rate, change or rank', function (): void {
    $channel = youtubeNamesBrowserChannel($this->user, Platform::YouTube);
    youtubeNamesPreviousPeriod($channel);

    $this->actingAs($this->user);
    $page = visit(route('app.channels.insights', $channel));
    waitFor($page, '@insights-card-reactions');

    waitFor($page, '[data-testid^="insights-posts-link-"]');
    waitFor($page, '@insights-metrics-legend-posts');

    $page->assertMissing('@insights-card-engagement_rate')
        ->assertMissing('[data-testid="analytics-summary"] [data-testid$="-change"]')
        ->assertMissing('@insights-sort-engagement_rate')
        ->assertMissing('[data-testid^="insights-posts-rank-"]')
        ->assertMissing('[data-testid^="insights-metrics-legend-"][data-testid$="-change"]')
        ->assertMissing('@insights-preset-follower_growth_rate')
        ->assertNoJavaScriptErrors();
});

test('a youtube channel insights page has no previous period, even when asked for one, and calls its metrics subscribers', function (): void {
    $channel = youtubeNamesBrowserChannel($this->user, Platform::YouTube);
    youtubeNamesPreviousPeriod($channel);

    foreach (range(2, 6) as $daysAgo) {
        AnalyticsAccountDailySnapshot::factory()->create([
            'workspace_id' => $channel->workspace_id,
            'social_account_id' => $channel->id,
            'social_account_key' => $channel->id,
            'platform' => $channel->platform,
            'network' => $channel->platform->network(),
            'platform_user_id' => $channel->platform_user_id,
            'date' => now()->subDays($daysAgo)->toDateString(),
            'followers_count' => 500 - ($daysAgo * 10),
        ]);
    }

    $this->actingAs($this->user);
    $page = visit(route('app.channels.insights', [$channel, 'period' => 'previous']));
    waitFor($page, '[data-testid^="insights-posts-link-"]');
    waitFor($page, '@insights-metrics-legend-posts');

    $page->assertMissing('@analytics-range-previous')
        ->assertMissing('@insights-metrics-modes')
        ->assertMissing('@insights-period-previous')
        ->assertMissing('@insights-metrics-insight')
        ->click('@insights-preset-audience_growth');
    waitFor($page, '@insights-metrics-legend-followers');

    $page->assertSeeIn('@insights-metrics-legend-followers', 'Subscribers')
        ->assertSeeIn('@insights-metrics-legend-net_followers', 'Net New Subscribers')
        ->assertDontSeeIn('@insights-metrics', 'Followers')
        ->assertMissing('@insights-metrics-insight')
        ->assertNoJavaScriptErrors();
});

test('another network channel insights page keeps its previous period and followers', function (): void {
    $channel = youtubeNamesBrowserChannel($this->user, Platform::Instagram);
    youtubeNamesPreviousPeriod($channel);

    $this->actingAs($this->user);
    $page = visit(route('app.channels.insights', $channel));
    waitFor($page, '@insights-metrics-legend-posts');

    $page->assertPresent('@analytics-range-previous')
        ->assertPresent('@insights-metrics-modes')
        ->assertPresent('@insights-period-previous')
        ->click('@insights-preset-audience_growth');
    waitFor($page, '@insights-metrics-legend-followers');

    $page->assertSeeIn('@insights-metrics-legend-followers', 'Followers')
        ->assertNoJavaScriptErrors();
});

test('workspace insights of youtube alone compare with no previous period, while a mix with another network still does', function (): void {
    $youtube = youtubeNamesBrowserChannel($this->user, Platform::YouTube);
    youtubeNamesPreviousPeriod($youtube);
    youtubeNamesBrowserChannel($this->user, Platform::Instagram);

    $this->actingAs($this->user);
    $page = visit(route('app.insights', ['channels' => [$youtube->id]]));
    waitFor($page, '@analytics-top-post');
    $page->assertMissing('@analytics-range-previous')->assertNoJavaScriptErrors();

    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-top-post');
    $page->assertPresent('@analytics-range-previous')->assertNoJavaScriptErrors();
});

test('workspace insights filtered to youtube show no engagement rate, change or rank', function (): void {
    $youtube = youtubeNamesBrowserChannel($this->user, Platform::YouTube);
    youtubeNamesPreviousPeriod($youtube);
    youtubeNamesBrowserChannel($this->user, Platform::Instagram);

    $this->actingAs($this->user);
    $page = visit(route('app.insights', ['channels' => [$youtube->id]]));
    waitFor($page, '@analytics-top-post');

    $page->assertMissing('@insights-card-engagement_rate')
        ->assertMissing('[data-testid="analytics-summary"] [data-testid$="-change"]')
        ->assertMissing('[data-testid^="analytics-top-post-rank-"]')
        ->assertMissing('@analytics-followers-change')
        ->assertMissing('@analytics-performance-header-engagement_rate')
        ->assertMissing(YOUTUBE_NAMES_PERFORMANCE.' [data-testid="metric-change"]')
        ->assertNoJavaScriptErrors();
});

test('workspace insights of youtube and another network keep engagement rate, changes and ranks for the other network only', function (): void {
    $youtube = youtubeNamesBrowserChannel($this->user, Platform::YouTube);
    youtubeNamesPreviousPeriod($youtube);
    $instagram = youtubeNamesBrowserChannel($this->user, Platform::Instagram);
    youtubeNamesPreviousPeriod($instagram);
    $youtubePost = AnalyticsPublication::query()->whereBelongsTo($youtube, 'socialAccount')->latest('provider_published_at')->first();
    $instagramPost = AnalyticsPublication::query()->whereBelongsTo($instagram, 'socialAccount')->latest('provider_published_at')->first();

    $this->actingAs($this->user);
    $page = visit(route('app.insights'));
    waitFor($page, '@analytics-top-post');

    $page->assertPresent('@analytics-summary-engagement_rate')
        ->assertPresent('[data-testid="analytics-summary"] [data-testid$="-change"]')
        ->assertPresent("@analytics-top-post-rank-{$instagramPost->id}")
        ->assertMissing("@analytics-top-post-rank-{$youtubePost->id}")
        ->assertPresent('@analytics-performance-header-engagement_rate')
        ->assertNoJavaScriptErrors();
});

test('a youtube sent card shows likes but no engagement rate', function (): void {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->user->current_workspace_id]);
    $post = Post::factory()->forAccount($account, ContentType::YouTubeShort)->published()->create([
        'user_id' => $this->user->id,
        'scheduled_at' => now()->subHour(),
        'published_at' => now()->subHour(),
    ]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
        'post_id' => $post->id,
        'platform' => Platform::YouTube,
        'network' => Platform::YouTube->network(),
        'remote_id' => $post->platform_post_id,
    ]);
    $metric = fn (float $value, string $unit = 'count'): array => ['value' => $value, 'unit' => $unit, 'availability' => 'available'];
    AnalyticsPublicationDailySnapshot::factory()->create([
        'publication_id' => $publication->id,
        'metrics' => [
            'reactions' => $metric(40),
            'engagement_rate' => $metric(5.5, 'percent'),
            'comments' => $metric(7),
            'views' => $metric(900),
        ],
    ]);

    $this->actingAs($this->user);
    $page = visit(route('app.posts.index', ['tab' => 'sent']));
    waitFor($page, "@post-metrics-{$post->id}");

    expect(elementsMap($page, "@post-metrics-{$post->id} dd", 'element.textContent.trim()'))->not->toContain('5.5%');
    $page->assertSeeIn("@post-metrics-{$post->id}", 'Likes')->assertNoJavaScriptErrors();
});

test('a youtube sent card says published via youtube with the official logo, red and at least 12px high', function (): void {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->user->current_workspace_id]);
    $post = Post::factory()->forAccount($account, ContentType::YouTubeShort)->imported()->create([
        'scheduled_at' => now()->subHour(),
        'published_at' => now()->subHour(),
    ]);

    $this->actingAs($this->user);
    $page = visit(route('app.posts.index', ['tab' => 'sent']));
    waitFor($page, "@post-published-via-icon-{$post->id}");

    waitForState($page, "@post-published-via-icon-{$post->id} @platform-logo", "element.getAttribute('src').endsWith('/images/accounts/youtube.svg') && element.getBoundingClientRect().height >= 12");
    $page->assertNoJavaScriptErrors();
});

test('a youtube channel shows the official youtube logo in place of its photo, while other channels keep theirs', function (): void {
    $youtube = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->user->current_workspace_id]);
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->user->current_workspace_id]);

    $this->actingAs($this->user);
    $page = visit(route('app.channels.publish', $youtube));
    waitFor($page, "@sidebar-channel-{$youtube->id}");

    $look = fn (SocialAccount $channel): array => [
        'photo' => filled(elementsMap($page, "@sidebar-channel-{$channel->id} [data-slot=\"avatar\"]", 'true')),
        'logo' => Arr::first(elementsMap($page, "@sidebar-channel-{$channel->id} @platform-logo", "element.getAttribute('alt')")),
        'logoHeight' => Arr::first(elementsMap($page, "@sidebar-channel-{$channel->id} @platform-logo", 'element.getBoundingClientRect().height >= 12')),
    ];

    expect($look($youtube))->toBe(['photo' => false, 'logo' => 'YouTube', 'logoHeight' => true])
        ->and(Arr::only($look($x), ['photo', 'logo']))->toBe(['photo' => true, 'logo' => 'X']);
    $page->assertNoJavaScriptErrors();
});

test('insights of youtube alone show watch time but not the average watch time insights works out across videos', function (string $page): void {
    $youtube = youtubeNamesBrowserChannel($this->user, Platform::YouTube);
    AnalyticsPublicationDailySnapshot::query()->update(['watch_time_milliseconds' => 600000, 'average_watch_time_milliseconds' => 25000]);

    $this->actingAs($this->user);
    $url = $page === 'channel' ? route('app.channels.insights', $youtube) : route('app.insights', ['channels' => [$youtube->id]]);
    $browser = visit($url);
    waitFor($browser, '@insights-card-watch_time_minutes');

    $browser->assertMissing('@insights-card-average_watch_time_seconds')
        ->assertNoJavaScriptErrors();
})->with(['channel', 'workspace']);

test('insights of another network keep the average watch time', function (): void {
    $instagram = youtubeNamesBrowserChannel($this->user, Platform::Instagram);
    AnalyticsPublicationDailySnapshot::query()->update(['watch_time_milliseconds' => 600000, 'average_watch_time_milliseconds' => 25000]);

    $this->actingAs($this->user);
    $page = visit(route('app.channels.insights', $instagram));
    waitFor($page, '@insights-card-watch_time_minutes');

    $page->assertPresent('@insights-card-average_watch_time_seconds')
        ->assertNoJavaScriptErrors();
});
