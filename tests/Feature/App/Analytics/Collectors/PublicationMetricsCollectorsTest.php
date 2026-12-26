<?php

declare(strict_types=1);

use App\Actions\Analytics\UpsertAnalyticsPublication;
use App\Enums\Analytics\MetricKey;
use App\Enums\Analytics\MetricTimeBasis;
use App\Enums\Analytics\PublicationContentType;
use App\Enums\Analytics\PublicationOrigin;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Models\AnalyticsPublication;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Metrics\BlueskyPublicationMetricsCollector;
use App\Services\Analytics\Collectors\Metrics\FacebookPublicationMetricsCollector;
use App\Services\Analytics\Collectors\Metrics\InstagramPublicationMetricsCollector;
use App\Services\Analytics\Collectors\Metrics\MastodonPublicationMetricsCollector;
use App\Services\Analytics\Collectors\Metrics\PinterestPublicationMetricsCollector;
use App\Services\Analytics\Collectors\Metrics\PublicationMetricsCollectorFactory;
use App\Services\Analytics\Collectors\Metrics\ThreadsPublicationMetricsCollector;
use App\Services\Analytics\Collectors\Metrics\TikTokPublicationMetricsCollector;
use App\Services\Analytics\Collectors\Metrics\XPublicationMetricsCollector;
use App\Services\Analytics\Collectors\Metrics\YouTubePublicationMetricsCollector;
use App\Services\Analytics\Collectors\Publications\FacebookPublicationCollector;
use App\Services\Social\BlueskyLexicon;
use App\Support\Social\ThreadsPoll;
use App\Support\Social\XPoll;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Uri;
use Pest\Expectation;

test('the metric factory includes every v1 platform and excludes v2 and messaging platforms', function (Platform $platform, string $collector): void {
    expect(app(PublicationMetricsCollectorFactory::class)->for($platform))->toBeInstanceOf($collector);
})->with([
    [Platform::Instagram, InstagramPublicationMetricsCollector::class],
    [Platform::InstagramFacebook, InstagramPublicationMetricsCollector::class],
    [Platform::Facebook, FacebookPublicationMetricsCollector::class],
    [Platform::Threads, ThreadsPublicationMetricsCollector::class],
    [Platform::X, XPublicationMetricsCollector::class],
    [Platform::Pinterest, PinterestPublicationMetricsCollector::class],
    [Platform::YouTube, YouTubePublicationMetricsCollector::class],
    [Platform::TikTok, TikTokPublicationMetricsCollector::class],
    [Platform::Bluesky, BlueskyPublicationMetricsCollector::class],
    [Platform::Mastodon, MastodonPublicationMetricsCollector::class],
]);

test('bluesky normalizes measured zero and does not fabricate omitted counts', function (): void {
    Http::fake(['*' => Http::response(['posts' => [[
        'likeCount' => 0,
        'replyCount' => 3,
        'repostCount' => 2,
    ]]])]);
    $account = SocialAccount::factory()->bluesky()->create();
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::Bluesky,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => 'record-key',
    ]);

    $observation = app(BlueskyPublicationMetricsCollector::class)->collect(
        $publication,
        CarbonImmutable::parse('2026-09-23', 'UTC'),
    );
    $metrics = collect($observation->metrics)->keyBy(fn ($metric) => $metric->key->value);

    expect($metrics[MetricKey::Reactions->value]->value)->toBe(0)
        ->and($metrics[MetricKey::Comments->value]->value)->toBe(3)
        ->and($metrics[MetricKey::Shares->value]->value)->toBe(2)
        ->and($metrics->has(MetricKey::Quotes->value))->toBeFalse();
});

test('provider metric responses normalize measured values without inventing omitted metrics', function (
    Platform $platform,
    array $response,
    array $expected,
    PublicationContentType $contentType = PublicationContentType::Image,
): void {
    Http::fake(['*' => Http::response($response)]);
    $account = SocialAccount::factory()->create(['platform' => $platform]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => $platform,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => $platform === Platform::Facebook ? 'page_123456789' : '123456789',
        'content_type' => $contentType,
    ]);

    $observation = app(PublicationMetricsCollectorFactory::class)
        ->for($platform)
        ->collect($publication, CarbonImmutable::parse('2026-09-23', 'UTC'));
    $actual = collect($observation->metrics)->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value])->all();

    expect($actual)->toBe($expected);
})->with([
    'instagram' => [Platform::Instagram, ['data' => [
        ['name' => 'reach', 'values' => [['value' => 100]]],
        ['name' => 'likes', 'total_value' => ['value' => 0]],
        ['name' => 'comments', 'values' => [['value' => 2]]],
        ['name' => 'saved', 'values' => [['value' => 1]]],
    ]], ['reach' => 100, 'reactions' => 0, 'comments' => 2, 'saves' => 1, 'engagements' => 3]],
    'facebook feed' => [Platform::Facebook, ['data' => [
        ['name' => 'post_media_view', 'values' => [['value' => 120]]],
        ['name' => 'post_reactions_like_total', 'values' => [['value' => 0]]],
    ]], ['impressions' => 120, 'reactions' => 0, 'engagements' => 0]],
    'threads' => [Platform::Threads, ['data' => [
        ['name' => 'views', 'total_value' => ['value' => 40]],
        ['name' => 'likes', 'values' => [['value' => 0]]],
        ['name' => 'reposts', 'values' => [['value' => 3]]],
    ]], ['views' => 40, 'reactions' => 0, 'shares' => 3, 'engagements' => 3]],
    'x' => [Platform::X, ['data' => ['public_metrics' => [
        'impression_count' => 200, 'like_count' => 0, 'retweet_count' => 3,
        'bookmark_count' => 4,
    ]]], ['impressions' => 200, 'reactions' => 0, 'shares' => 3, 'bookmarks' => 4, 'engagements' => 7]],
    'pinterest' => [Platform::Pinterest, ['all' => ['summary_metrics' => [
        'IMPRESSION' => 30, 'SAVE' => 0, 'PIN_CLICK' => 2,
    ]]], ['impressions' => 30, 'saves' => 0, 'pin_clicks' => 2, 'engagements' => 2]],
    'youtube' => [Platform::YouTube, [
        'columnHeaders' => [['name' => 'views'], ['name' => 'estimatedMinutesWatched'], ['name' => 'averageViewDuration'], ['name' => 'likes']],
        'rows' => [[231, 2.5, 23.4, 0]],
        'items' => [['id' => '123456789', 'statistics' => []]],
    ], ['views' => 231, 'reactions' => 0, 'watch_time_milliseconds' => 150000, 'average_watch_time_milliseconds' => 23400, 'engagements' => 0]],
    'tiktok' => [Platform::TikTok, ['data' => ['videos' => [[
        'id' => '123456789', 'view_count' => 400, 'like_count' => 0, 'comment_count' => 3,
    ]]]], ['views' => 400, 'reactions' => 0, 'comments' => 3, 'engagements' => 3]],
    'mastodon' => [Platform::Mastodon, [
        'favourites_count' => 0, 'replies_count' => 2, 'reblogs_count' => 1,
    ], ['reactions' => 0, 'comments' => 2, 'shares' => 1, 'engagements' => 3]],
]);

test('pinterest preserves its rolling window basis', function (): void {
    Http::fake(['*' => Http::response(['all' => ['summary_metrics' => ['SAVE' => 0]]])]);
    $account = SocialAccount::factory()->create(['platform' => Platform::Pinterest]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::Pinterest,
        'platform_user_id' => $account->platform_user_id,
    ]);

    $metric = app(PinterestPublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::parse('2026-09-23', 'UTC'))->metrics[0];

    expect($metric->timeBasis)->toBe(MetricTimeBasis::Rolling90Days)
        ->and($metric->value)->toBe(0);
});

test('youtube falls back to current video statistics before Analytics has processed a new video', function (): void {
    $analyticsApi = config('trypost.platforms.youtube.analytics_api');
    $dataApi = config('trypost.platforms.youtube.data_api');
    Http::fake([
        "{$analyticsApi}/reports*" => Http::response([
            'columnHeaders' => [['name' => 'views'], ['name' => 'likes']],
            'rows' => [],
        ]),
        "{$dataApi}/videos*" => Http::response(['items' => [[
            'id' => 'video-new',
            'statistics' => ['viewCount' => '231', 'likeCount' => '0', 'commentCount' => '4'],
        ]]]),
    ]);
    $account = SocialAccount::factory()->create(['platform' => Platform::YouTube]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::YouTube,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => 'video-new',
    ]);

    $observation = app(YouTubePublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::parse('2026-09-23', 'UTC'));
    $metrics = collect($observation->metrics)->keyBy(fn ($metric) => $metric->key->value);

    expect($metrics->map(fn ($metric) => $metric->value)->all())->toBe([
        'views' => 231,
        'reactions' => 0,
        'comments' => 4,
        'engagements' => 4,
    ])
        ->and($metrics[MetricKey::Views->value]->timeBasis)->toBe(MetricTimeBasis::Lifetime);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/reports')
        && $request['filters'] === 'video==video-new');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/videos')
        && $request['part'] === 'statistics'
        && $request['id'] === 'video-new');
});

test('a rate-limited metric request throws a retryable collection exception', function (): void {
    Http::fake(['*' => Http::response(['error' => 'rate limited'], 429, ['Retry-After' => '120'])]);
    $account = SocialAccount::factory()->create(['platform' => Platform::Mastodon]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::Mastodon,
        'platform_user_id' => $account->platform_user_id,
    ]);

    try {
        app(MastodonPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));
        test()->fail('Expected rate limit classification.');
    } catch (AnalyticsCollectionException $exception) {
        expect($exception->category)->toBe('rate_limited')
            ->and($exception->retryAt)->not->toBeNull();
    }
});

test('instagram reels collect watch duration in milliseconds without losing engagement', function (): void {
    $account = SocialAccount::factory()->create(['platform' => Platform::Instagram]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::Instagram,
        'platform_user_id' => $account->platform_user_id,
        'content_type' => PublicationContentType::Reel,
    ]);
    Http::fake(['*' => Http::sequence()
        ->push(['data' => [
            ['name' => 'reach', 'values' => [['value' => 80]]],
            ['name' => 'likes', 'total_value' => ['value' => 5]],
        ]])
        ->push(['data' => [
            ['name' => 'ig_reels_video_view_total_time', 'total_value' => ['value' => 185000]],
            ['name' => 'ig_reels_avg_watch_time', 'values' => [['value' => 23000]]],
        ]])]);

    $metrics = collect(app(InstagramPublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::today('UTC'))->metrics)
        ->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value]);

    expect($metrics->all())->toBe([
        'reach' => 80,
        'reactions' => 5,
        'watch_time_milliseconds' => 185000,
        'average_watch_time_milliseconds' => 23000,
        'engagements' => 5,
    ]);
    Http::assertSentCount(2);
});

test('an optional Instagram Reel insight rate limit stays retryable', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::Instagram,
        'platform_user_id' => $account->platform_user_id,
        'content_type' => PublicationContentType::Reel,
    ]);
    Http::fake(['*' => Http::sequence()
        ->push(['data' => [['name' => 'reach', 'values' => [['value' => 80]]]]])
        ->push(['error' => ['code' => 4]], 429)]);

    expect(fn () => app(InstagramPublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::today('UTC')))
        ->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->category)->toBe('rate_limited'));

    Http::assertSentCount(2);
});

test('an unsupported optional Instagram insight does not discard base metrics', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::Instagram,
        'platform_user_id' => $account->platform_user_id,
        'content_type' => PublicationContentType::Reel,
    ]);
    Http::fake(['*' => Http::sequence()
        ->push(['data' => [['name' => 'reach', 'values' => [['value' => 80]]]]])
        ->push(['error' => ['code' => 200]], 400)
        ->whenEmpty(Http::response(['error' => ['code' => 200]], 400))]);

    $metrics = collect(app(InstagramPublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::today('UTC'))->metrics);

    expect($metrics->firstWhere('key', MetricKey::Reach)?->value)->toBe(80);
});

test('an imported Facebook video fetches video insights through its attachment target', function (): void {
    $graph = config('trypost.platforms.facebook.graph_api');
    $account = SocialAccount::factory()->facebook()->create();
    Http::fake([
        "{$graph}/{$account->platform_user_id}/published_posts*" => Http::response(['data' => [[
            'id' => 'page_video',
            'created_time' => '2026-09-20T12:00:00+0000',
            'attachments' => ['data' => [[
                'media_type' => 'video',
                'target' => ['id' => 'video-123'],
            ]]],
        ]]]),
        "{$graph}/video-123/video_insights*" => Http::response(['data' => [[
            'name' => 'fb_reels_total_plays',
            'values' => [['value' => 42]],
        ]]]),
        "{$graph}/video-123*" => Http::response(['picture' => 'https://example.com/video.jpg']),
        "{$graph}/page_video*" => Http::response(['reactions' => ['summary' => ['total_count' => 3]]]),
    ]);

    $page = app(FacebookPublicationCollector::class)->page(
        $account,
        null,
        CarbonImmutable::parse('2026-01-01', 'UTC'),
    );
    $publication = app(UpsertAnalyticsPublication::class)->external($account, $page->publications[0]);
    $metrics = collect(app(FacebookPublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::parse('2026-09-23', 'UTC'))->metrics)
        ->keyBy(fn ($metric) => $metric->key->value);

    expect($publication->remote_id)->toBe('page_video')
        ->and($publication->provider_metadata)->toBe(['video_id' => 'video-123'])
        ->and($metrics[MetricKey::Views->value]->value)->toBe(42)
        ->and($metrics[MetricKey::Reactions->value]->value)->toBe(3);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/video-123/video_insights'));
});

test('X requests only public fields outside the private-metric window', function (): void {
    Http::fake(['*' => Http::response(['data' => ['public_metrics' => ['like_count' => 0]]])]);
    $account = SocialAccount::factory()->create(['platform' => Platform::X]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::X,
        'platform_user_id' => $account->platform_user_id,
        'provider_published_at' => CarbonImmutable::now('UTC')->subDays(40),
    ]);

    app(XPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'tweet.fields=public_metrics'));
});

test('Meta rate limiting in HTTP 400 is classified as retryable', function (): void {
    Http::fake(['*' => Http::response(['error' => ['code' => 80002]], 400)]);
    $account = SocialAccount::factory()->create(['platform' => Platform::InstagramFacebook]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::InstagramFacebook,
        'platform_user_id' => $account->platform_user_id,
    ]);

    expect(fn () => app(InstagramPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC')))
        ->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->category)->toBe('rate_limited'));
});

test('Meta publication metrics classify missing permission on HTTP 400', function (): void {
    Http::fake(['*' => Http::response(['error' => ['code' => 200]], 400)]);
    $account = SocialAccount::factory()->instagram()->create();
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::Instagram,
        'platform_user_id' => $account->platform_user_id,
    ]);

    expect(fn () => app(InstagramPublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::today('UTC')))
        ->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->category)->toBe('permission'));
});

test('TikTok resolves a TryPost publish id before collecting the public video', function (): void {
    $account = SocialAccount::factory()->create(['platform' => Platform::TikTok]);
    $post = Post::factory()->forAccount($account, ContentType::TikTokVideo)->published()->create([
        'platform_post_id' => 'v_pub_abc',
    ]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
        'post_id' => $post->id,
        'network' => Platform::TikTok->network(),
        'platform' => Platform::TikTok,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => 'v_pub_abc',
        'origin' => PublicationOrigin::TryPost,
    ]);
    Http::fake(['*' => Http::sequence()
        ->push(['data' => ['publicaly_available_post_id' => ['123456789']]])
        ->push(['error' => ['code' => 'ok'], 'data' => ['videos' => [[
            'id' => '123456789', 'view_count' => 12, 'like_count' => 0,
        ]]]])]);

    $metrics = collect(app(TikTokPublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::today('UTC'))->metrics)
        ->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value]);

    expect($metrics->all())->toBe(['views' => 12, 'reactions' => 0, 'engagements' => 0])
        ->and($publication->fresh()->remote_id)->toBe('v_pub_abc')
        ->and($post->fresh()->platform_post_id)->toBe('v_pub_abc');
    Http::assertSentCount(2);
});

test('a youtube video the cache could not keep is read from the response, never reported deleted', function (): void {
    config()->set('cache.default', 'null');
    $analyticsApi = config('trypost.platforms.youtube.analytics_api');
    $dataApi = config('trypost.platforms.youtube.data_api');
    Http::fake([
        "{$analyticsApi}/reports*" => Http::response(['columnHeaders' => [['name' => 'views']], 'rows' => []]),
        "{$dataApi}/videos*" => Http::response(['items' => [['id' => 'video-live', 'statistics' => ['viewCount' => '12']]]]),
    ]);
    $account = SocialAccount::factory()->create(['platform' => Platform::YouTube]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::YouTube,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => 'video-live',
    ]);

    $observation = app(YouTubePublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    expect(collect($observation->metrics)->firstWhere('key', MetricKey::Views)?->value)->toBe(12);
});

test('a youtube video missing from another batch is read again before it is reported deleted', function (): void {
    $analyticsApi = config('trypost.platforms.youtube.analytics_api');
    $dataApi = config('trypost.platforms.youtube.data_api');
    Http::fake([
        "{$analyticsApi}/reports*" => Http::response(['columnHeaders' => [['name' => 'views']], 'rows' => []]),
        "{$dataApi}/videos*" => Http::sequence()
            ->push(['items' => [['id' => 'video-a', 'statistics' => ['viewCount' => '3']]]])
            ->push(['items' => [['id' => 'video-b', 'statistics' => ['viewCount' => '7']]]]),
    ]);
    $account = SocialAccount::factory()->create(['platform' => Platform::YouTube]);
    $publications = collect(['video-a', 'video-b'])->map(fn (string $video): AnalyticsPublication => AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::YouTube,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => $video,
    ]));
    $collector = app(YouTubePublicationMetricsCollector::class);

    $collector->collect($publications[0], CarbonImmutable::today('UTC'));
    $observation = $collector->collect($publications[1], CarbonImmutable::today('UTC'));

    expect(collect($observation->metrics)->firstWhere('key', MetricKey::Views)?->value)->toBe(7);
});

test('a youtube video cached as missing is read again before it is reported deleted', function (): void {
    $date = CarbonImmutable::today('UTC');
    $analyticsApi = config('trypost.platforms.youtube.analytics_api');
    $dataApi = config('trypost.platforms.youtube.data_api');
    $account = SocialAccount::factory()->create(['platform' => Platform::YouTube]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::YouTube,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => 'video-live',
    ]);
    Cache::put("analytics:youtube-statistics:{$account->id}:{$date->toDateString()}:video-live", false);
    Http::fake([
        "{$analyticsApi}/reports*" => Http::response(['columnHeaders' => [['name' => 'views']], 'rows' => []]),
        "{$dataApi}/videos*" => Http::response(['items' => [['id' => 'video-live', 'statistics' => ['viewCount' => '12']]]]),
    ]);

    $observation = app(YouTubePublicationMetricsCollector::class)->collect($publication, $date);

    expect(collect($observation->metrics)->firstWhere('key', MetricKey::Views)?->value)->toBe(12);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/videos'));
});

test('youtube collects current statistics and every Analytics metric for a short', function (): void {
    $analyticsApi = config('trypost.platforms.youtube.analytics_api');
    $dataApi = config('trypost.platforms.youtube.data_api');
    Http::fake([
        "{$analyticsApi}/reports*" => Http::response([
            'kind' => 'youtubeAnalytics#resultTable',
            'columnHeaders' => collect([
                'views', 'engagedViews', 'estimatedMinutesWatched', 'averageViewDuration', 'averageViewPercentage',
                'likes', 'comments', 'shares', 'videosAddedToPlaylists', 'subscribersGained', 'subscribersLost',
            ])->map(fn (string $name): array => ['name' => $name, 'columnType' => 'METRIC', 'dataType' => 'INTEGER'])->all(),
            'rows' => [[1010, 640, 152, 9, 31.4, 24, 0, 3, 2, 1, 0]],
        ]),
        "{$dataApi}/videos*" => Http::response(['kind' => 'youtube#videoListResponse', 'items' => [[
            'kind' => 'youtube#video',
            'id' => 'short-1',
            'statistics' => ['viewCount' => '1144', 'likeCount' => '26', 'favoriteCount' => '0', 'commentCount' => '0'],
        ]]]),
    ]);
    $account = SocialAccount::factory()->youtube()->create();
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::YouTube,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => 'short-1',
        'content_type' => PublicationContentType::Short,
    ]);

    $observation = app(YouTubePublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::parse('2026-09-23', 'UTC'));

    expect(collect($observation->metrics)->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value])->all())->toEqual([
        'views' => 1144,
        'reactions' => 26,
        'comments' => 0,
        'engaged_views' => 640,
        'watch_time_milliseconds' => 9120000,
        'average_watch_time_milliseconds' => 9000,
        'average_percentage_viewed' => 31.4,
        'shares' => 3,
        'saves' => 2,
        'subscribers_gained' => 1,
        'subscribers_lost' => 0,
        'engagements' => 31,
    ]);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/reports')
        && str_contains((string) $request['metrics'], 'videosAddedToPlaylists'));
});

test('youtube keeps current video statistics when Analytics refuses the report', function (): void {
    $analyticsApi = config('trypost.platforms.youtube.analytics_api');
    $dataApi = config('trypost.platforms.youtube.data_api');
    Http::fake([
        "{$analyticsApi}/reports*" => Http::response(['error' => [
            'code' => 403,
            'message' => 'Forbidden',
            'errors' => [['message' => 'Forbidden', 'domain' => 'global', 'reason' => 'forbidden']],
        ]], 403),
        "{$dataApi}/videos*" => Http::response(['items' => [[
            'id' => 'short-1',
            'statistics' => ['viewCount' => '1144', 'likeCount' => '26', 'commentCount' => '0'],
        ]]]),
    ]);
    $account = SocialAccount::factory()->youtube()->create();
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::YouTube,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => 'short-1',
        'content_type' => PublicationContentType::Short,
    ]);

    $observation = app(YouTubePublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::parse('2026-09-23', 'UTC'));

    expect(collect($observation->metrics)->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value])->all())
        ->toEqual(['views' => 1144, 'reactions' => 26, 'comments' => 0, 'engagements' => 26]);
});

test('an expired youtube token is refreshed before publication metrics are requested', function (): void {
    $analyticsApi = config('trypost.platforms.youtube.analytics_api');
    $dataApi = config('trypost.platforms.youtube.data_api');
    Http::fake([
        config('trypost.platforms.youtube.oauth_api').'/token' => Http::response([
            'access_token' => 'fresh-token',
            'expires_in' => 3599,
            'scope' => 'https://www.googleapis.com/auth/yt-analytics.readonly',
            'token_type' => 'Bearer',
        ]),
        "{$analyticsApi}/reports*" => Http::response(['columnHeaders' => [['name' => 'views']], 'rows' => [[5]]]),
        "{$dataApi}/videos*" => Http::response(['items' => [['id' => 'short-1', 'statistics' => ['viewCount' => '7']]]]),
    ]);
    $account = SocialAccount::factory()->youtube()->createQuietly([
        'access_token' => 'stale-token',
        'refresh_token' => 'refresh-token',
        'token_expires_at' => now()->subHour(),
    ]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::YouTube,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => 'short-1',
    ]);

    app(YouTubePublicationMetricsCollector::class)->collect($publication, CarbonImmutable::parse('2026-09-23', 'UTC'));

    Http::assertNotSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer stale-token'));
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/reports')
        && $request->hasHeader('Authorization', 'Bearer fresh-token'));
    expect($account->fresh()->access_token)->toBe('fresh-token');
});

test('a rejected token refresh is classified as an authentication failure', function (): void {
    Http::fake([
        config('trypost.platforms.youtube.oauth_api').'/token' => Http::response([
            'error' => 'invalid_grant',
            'error_description' => 'Token has been expired or revoked.',
        ], 400),
    ]);
    $account = SocialAccount::factory()->youtube()->createQuietly(['token_expires_at' => now()->subHour()]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::YouTube,
        'platform_user_id' => $account->platform_user_id,
    ]);

    expect(fn () => app(YouTubePublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::parse('2026-09-23', 'UTC')))
        ->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->category)->toBe('authentication'));
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/videos')
        || str_contains($request->url(), '/reports'));
});

test('mastodon uses an authenticated status read only if the scope is enabled and granted', function (array $scopes, array $requested, bool $authenticated): void {
    config(['trypost.platforms.mastodon.scopes' => $requested]);
    Http::fake(['https://mastodon.social/api/v1/statuses/*' => Http::response([
        'id' => '117304063461175259',
        'visibility' => 'public',
        'replies_count' => 1,
        'reblogs_count' => 2,
        'favourites_count' => 3,
    ])]);
    $account = SocialAccount::factory()->mastodon()->create(['scopes' => $scopes]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::Mastodon,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => '117304063461175259',
    ]);

    $observation = app(MastodonPublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::parse('2026-09-23', 'UTC'));

    expect(collect($observation->metrics)->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value])->all())
        ->toBe(['reactions' => 3, 'comments' => 1, 'shares' => 2, 'engagements' => 6]);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/api/v1/statuses/')
        && $request->hasHeader('Authorization') === $authenticated);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/api/v1/statuses/')
        && $request->hasHeader('Authorization') !== $authenticated);
})->with([
    'publish-only token' => [['read:accounts', 'write:statuses', 'write:media'], ['read:statuses'], false],
    'token with read:statuses' => [['read:accounts', 'read:statuses', 'write:statuses', 'write:media'], ['read:statuses'], true],
    'scope disabled with an older grant' => [['read', 'write'], ['read:accounts', 'write:statuses', 'write:media'], false],
]);

test('mastodon keeps the poll result from the status it already reads', function (bool $expired, ?int $hiddenVotes, int $storedVotes, string $status): void {
    $endsAt = now()->addDay()->toIso8601ZuluString();
    Http::fake(['https://mastodon.social/api/v1/statuses/*' => Http::response([
        'id' => '117304063461175259',
        'replies_count' => 1,
        'reblogs_count' => 0,
        'favourites_count' => 0,
        'poll' => [
            'expires_at' => $endsAt,
            'expired' => $expired,
            'multiple' => true,
            'options' => [['title' => 'Tabs', 'votes_count' => 3], ['title' => 'Spaces', 'votes_count' => $hiddenVotes]],
        ],
    ])]);
    $account = SocialAccount::factory()->mastodon()->create();
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::Mastodon,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => '117304063461175259',
    ]);

    $observation = app(MastodonPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    expect($observation->providerMetadata)->toEqual(['poll' => [
        'options' => [['label' => 'Tabs', 'votes' => 3], ['label' => 'Spaces', 'votes' => $storedVotes]],
        'voting_status' => $status,
        'end_datetime' => $endsAt,
        'duration_minutes' => null,
        'multiple' => true,
        'voters' => null,
        'totals_hidden' => blank($hiddenVotes),
    ]]);
    Http::assertSentCount(1);
})->with([
    'open' => [false, 1, 1, 'open'],
    'ended, a total still hidden reading as no votes' => [true, null, 0, 'closed'],
]);

test('mastodon stores no poll for a status without one', function (): void {
    Http::fake(['https://mastodon.social/api/v1/statuses/*' => Http::response([
        'id' => '117304063461175259',
        'replies_count' => 1,
        'reblogs_count' => 0,
        'favourites_count' => 0,
    ])]);
    $account = SocialAccount::factory()->mastodon()->create();
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::Mastodon,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => '117304063461175259',
    ]);

    $observation = app(MastodonPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    expect($observation->providerMetadata)->toBeNull();
});

test('facebook keeps public post counts when Page insights are not available', function (): void {
    $graph = config('trypost.platforms.facebook.graph_api');
    $account = SocialAccount::factory()->facebook()->create();
    Http::fake([
        "{$graph}/page_post/insights*" => Http::response(['error' => [
            'message' => '(#200) Permissions error',
            'type' => 'OAuthException',
            'code' => 200,
            'fbtrace_id' => 'trace',
        ]], 403),
        "{$graph}/page_post*" => Http::response([
            'id' => 'page_post',
            'reactions' => ['data' => [], 'summary' => ['total_count' => 5, 'viewer_reaction' => 'NONE']],
            'comments' => ['data' => [], 'summary' => ['order' => 'ranked', 'total_count' => 2, 'can_comment' => true]],
            'shares' => ['count' => 1],
        ]),
    ]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::Facebook,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => 'page_post',
        'content_type' => PublicationContentType::Image,
    ]);

    $observation = app(FacebookPublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::parse('2026-09-23', 'UTC'));

    expect(collect($observation->metrics)->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value])->all())
        ->toBe(['reactions' => 5, 'comments' => 2, 'shares' => 1, 'engagements' => 8]);
});

test('pinterest requests only documented pin metric types and keeps lifetime comments and reactions', function (): void {
    $api = config('trypost.platforms.pinterest.api');
    Http::fake(["{$api}/pins/*/analytics*" => Http::response(['all' => [
        'daily_metrics' => [],
        'summary_metrics' => ['IMPRESSION' => 240, 'SAVE' => 20, 'PIN_CLICK' => 37, 'OUTBOUND_CLICK' => 3, 'SAVE_RATE' => 0.0833],
        'lifetime_metrics' => ['TOTAL_COMMENTS' => 2, 'TOTAL_REACTIONS' => 12],
    ]])]);
    $account = SocialAccount::factory()->pinterest()->createQuietly();
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::Pinterest,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => '813744226420795884',
        'content_type' => PublicationContentType::Image,
    ]);

    $observation = app(PinterestPublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::parse('2026-09-23', 'UTC'));

    expect(collect($observation->metrics)->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value])->all())->toEqual([
        'impressions' => 240,
        'saves' => 20,
        'pin_clicks' => 37,
        'outbound_clicks' => 3,
        'save_rate' => 8.33,
        'comments' => 2,
        'reactions' => 12,
        'engagements' => 74,
    ]);
    Http::assertSent(function (Request $request): bool {
        $types = explode(',', (string) data_get($request->data(), 'metric_types'));

        return str_contains($request->url(), '/analytics')
            && in_array('TOTAL_COMMENTS', $types, true)
            && in_array('TOTAL_REACTIONS', $types, true)
            && array_diff($types, ['IMPRESSION', 'OUTBOUND_CLICK', 'PIN_CLICK', 'SAVE', 'SAVE_RATE', 'TOTAL_COMMENTS', 'TOTAL_REACTIONS']) === [];
    });
});

test('meta collectors send the token through the shared refreshing path', function (): void {
    $account = SocialAccount::factory()->instagram()->createQuietly([
        'access_token' => 'expiring-token',
        'refresh_token' => 'expiring-token',
        'token_expires_at' => now()->addMinutes(5),
    ]);
    Http::fake([
        config('trypost.platforms.instagram.auth_api').'/refresh_access_token*' => Http::response([
            'access_token' => 'extended-token',
            'token_type' => 'bearer',
            'expires_in' => 5183944,
        ]),
        '*' => Http::response(['data' => [['name' => 'reach', 'values' => [['value' => 9]]]]]),
    ]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::Instagram,
        'platform_user_id' => $account->platform_user_id,
    ]);

    app(InstagramPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::parse('2026-09-23', 'UTC'));

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/insights')
        && $request->hasHeader('Authorization', 'Bearer extended-token'));
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/insights')
        && str_contains($request->url(), 'access_token='));
});

test('facebook reports permission and logs the Graph code when every read is refused', function (): void {
    Log::spy();
    $account = SocialAccount::factory()->facebook()->createQuietly();
    Http::fake([
        config('trypost.platforms.facebook.graph_api').'/page_post/insights*' => Http::response(['error' => [
            'message' => '(#100) The value must be a valid insights metric',
            'type' => 'OAuthException',
            'code' => 100,
        ]], 400),
        '*' => Http::response(['error' => [
            'message' => '(#10) This endpoint requires the pages_read_user_content permission',
            'type' => 'OAuthException',
            'code' => 10,
        ]], 403),
    ]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::Facebook,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => 'page_post',
        'content_type' => PublicationContentType::Image,
    ]);

    expect(fn () => app(FacebookPublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::parse('2026-09-23', 'UTC')))
        ->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->category)->toBe('permission'));
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $message === 'analytics.meta_metric_rejected'
        && data_get($context, 'metric') === 'post_clicks'
        && str_contains((string) data_get($context, 'reason'), 'Graph code 100'));
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $message === 'analytics.facebook_read_refused'
        && str_contains((string) data_get($context, 'reason'), 'Graph code 10)'));
});

function instagramInsightsPublication(PublicationContentType $contentType): AnalyticsPublication
{
    $account = SocialAccount::factory()->instagram()->create();

    return AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::Instagram,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => 'ig_media',
        'content_type' => $contentType,
    ]);
}

function instagramInsightsMetricsSent(): array
{
    return collect(Http::recorded())
        ->map(fn (array $pair): string => (string) data_get($pair[0]->data(), 'metric'))
        ->all();
}

function instagramInsightsFake(array $values, array $rejected = []): void
{
    $insights = config('trypost.platforms.instagram.graph_api').'/ig_media/insights*';

    Http::fake([$insights => function (Request $request) use ($values, $rejected) {
        $metrics = explode(',', (string) data_get($request->data(), 'metric'));

        if (array_intersect($metrics, $rejected) !== []) {
            return Http::response(['error' => [
                'message' => '(#100) The Media Insights API does not support this metric for this media product type.',
                'type' => 'OAuthException',
                'code' => 100,
            ]], 400);
        }

        return Http::response(['data' => collect($metrics)
            ->filter(fn (string $metric): bool => array_key_exists($metric, $values))
            ->map(fn (string $metric): array => is_array($values[$metric])
                ? ['name' => $metric, 'total_value' => $values[$metric]]
                : ['name' => $metric, 'values' => [['value' => $values[$metric]]]])
            ->values()
            ->all()]);
    }]);
}

test('an Instagram feed post collects the follows and profile metrics documented for FEED', function (): void {
    $publication = instagramInsightsPublication(PublicationContentType::Image);
    instagramInsightsFake([
        'reach' => 120, 'views' => 300, 'likes' => 10, 'comments' => 2, 'shares' => 1, 'saved' => 3,
        'total_interactions' => 16, 'reposts' => 1, 'follows' => 4, 'profile_visits' => 9, 'profile_activity' => 6,
    ]);

    $metrics = collect(app(InstagramPublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::today('UTC'))->metrics)
        ->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value]);

    expect($metrics->only(['follows', 'profile_visits', 'profile_activity', 'reposts', 'total_interactions', 'engagements'])->all())->toEqual([
        'follows' => 4, 'profile_visits' => 9, 'profile_activity' => 6, 'reposts' => 1, 'total_interactions' => 16, 'engagements' => 16,
    ])
        ->and(instagramInsightsMetricsSent())->toBe([
            'reach,views,likes,comments,shares,saved',
            'total_interactions,reposts,follows,profile_visits,profile_activity',
        ]);
});

test('an Instagram reel never asks for the FEED-only follows and profile metrics', function (): void {
    $publication = instagramInsightsPublication(PublicationContentType::Reel);
    instagramInsightsFake([
        'reach' => 80, 'likes' => 5, 'total_interactions' => 7, 'reposts' => 2,
        'ig_reels_video_view_total_time' => 185000, 'ig_reels_avg_watch_time' => 23000,
    ], ['follows', 'profile_visits', 'profile_activity']);

    $metrics = collect(app(InstagramPublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::today('UTC'))->metrics)
        ->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value]);

    expect($metrics->only(['reach', 'reactions', 'total_interactions', 'reposts', 'watch_time_milliseconds', 'average_watch_time_milliseconds'])->all())->toEqual([
        'reach' => 80, 'reactions' => 5, 'total_interactions' => 7, 'reposts' => 2,
        'watch_time_milliseconds' => 185000, 'average_watch_time_milliseconds' => 23000,
    ])
        ->and($metrics->has('follows'))->toBeFalse()
        ->and(instagramInsightsMetricsSent())->toBe([
            'reach,views,likes,comments,shares,saved',
            'total_interactions,reposts,ig_reels_video_view_total_time,ig_reels_avg_watch_time',
        ]);
});

test('a rejected optional Instagram metric does not drop the other optional metrics', function (): void {
    Log::spy();
    $publication = instagramInsightsPublication(PublicationContentType::Image);
    instagramInsightsFake([
        'reach' => 120, 'likes' => 10, 'total_interactions' => 16, 'follows' => 4, 'profile_visits' => 9, 'profile_activity' => 6,
    ], ['reposts']);

    $metrics = collect(app(InstagramPublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::today('UTC'))->metrics)
        ->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value]);

    expect($metrics->only(['reach', 'follows', 'profile_visits', 'profile_activity', 'total_interactions'])->all())->toEqual([
        'reach' => 120, 'follows' => 4, 'profile_visits' => 9, 'profile_activity' => 6, 'total_interactions' => 16,
    ])
        ->and($metrics->has('reposts'))->toBeFalse();
    Http::assertSentCount(7);
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $message === 'analytics.meta_metric_rejected'
        && data_get($context, 'metric') === 'reposts'
        && data_get($context, 'category') === 'malformed');
});

test('an Instagram story collects profile metrics and its navigation breakdown', function (): void {
    $publication = instagramInsightsPublication(PublicationContentType::Story);
    instagramInsightsFake([
        'reach' => 50, 'views' => 70, 'replies' => 1, 'shares' => 2, 'follows' => 3, 'profile_visits' => 5,
        'navigation' => ['breakdowns' => [[
            'dimension_keys' => ['story_navigation_action_type'],
            'results' => [
                ['dimension_values' => ['TAP_FORWARD'], 'value' => 20],
                ['dimension_values' => ['TAP_BACK'], 'value' => 4],
                ['dimension_values' => ['TAP_EXIT'], 'value' => 6],
                ['dimension_values' => ['SWIPE_FORWARD'], 'value' => 2],
            ],
        ]]],
    ]);

    $metrics = collect(app(InstagramPublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::today('UTC'))->metrics)
        ->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value]);

    expect($metrics->only(['reach', 'comments', 'shares', 'follows', 'profile_visits', 'story_navigation', 'story_taps_forward', 'story_taps_back', 'story_exits', 'story_swipes_forward'])->all())->toEqual([
        'reach' => 50, 'comments' => 1, 'shares' => 2, 'follows' => 3, 'profile_visits' => 5,
        'story_navigation' => 32, 'story_taps_forward' => 20, 'story_taps_back' => 4, 'story_exits' => 6, 'story_swipes_forward' => 2,
    ]);
    Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'metric') === 'navigation'
        && data_get($request->data(), 'breakdown') === 'story_navigation_action_type');
});

test('youtube reads statistics for every due video of the channel in one videos call', function (): void {
    $analyticsApi = config('trypost.platforms.youtube.analytics_api');
    $dataApi = config('trypost.platforms.youtube.data_api');
    Http::fake([
        "{$analyticsApi}/reports*" => Http::response(['columnHeaders' => [], 'rows' => []]),
        "{$dataApi}/videos*" => fn (Request $request) => Http::response(['items' => collect(explode(',', (string) $request['id']))
            ->map(fn (string $id): array => ['id' => $id, 'statistics' => ['viewCount' => (string) strlen($id), 'likeCount' => '1', 'commentCount' => '0']])
            ->all()]),
    ]);
    $date = CarbonImmutable::parse('2026-09-23', 'UTC');
    $account = SocialAccount::factory()->youtube()->create();
    $publications = collect(['video-a', 'video-bb', 'video-ccc'])->map(fn (string $id, int $index) => AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::YouTube,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => $id,
        'provider_published_at' => $date->subDays($index + 1),
    ]));
    $collector = app(YouTubePublicationMetricsCollector::class);

    $views = $publications->map(fn (AnalyticsPublication $publication) => collect($collector->collect($publication, $date)->metrics)
        ->firstWhere('key', MetricKey::Views)->value);

    expect($views->all())->toBe([7, 8, 9]);
    expect(collect(Http::recorded())->filter(fn (array $pair): bool => str_contains($pair[0]->url(), '/videos'))->count())->toBe(1);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/videos')
        && collect(explode(',', (string) $request['id']))->sort()->values()->all() === ['video-a', 'video-bb', 'video-ccc']);
});

test('youtube keeps current video statistics when Analytics rejects the report as malformed', function (): void {
    $analyticsApi = config('trypost.platforms.youtube.analytics_api');
    $dataApi = config('trypost.platforms.youtube.data_api');
    Http::fake([
        "{$analyticsApi}/reports*" => Http::response(['error' => [
            'code' => 400,
            'message' => 'The query is not supported.',
            'errors' => [['message' => 'The query is not supported.', 'domain' => 'global', 'reason' => 'badRequest']],
        ]], 400),
        "{$dataApi}/videos*" => Http::response(['items' => [[
            'id' => 'short-1',
            'statistics' => ['viewCount' => '1144', 'likeCount' => '26', 'commentCount' => '3'],
        ]]]),
    ]);
    $account = SocialAccount::factory()->youtube()->create();
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::YouTube,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => 'short-1',
    ]);

    $observation = app(YouTubePublicationMetricsCollector::class)
        ->collect($publication, CarbonImmutable::parse('2026-09-23', 'UTC'));

    expect(collect($observation->metrics)->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value])->all())
        ->toEqual(['views' => 1144, 'reactions' => 26, 'comments' => 3, 'engagements' => 29]);
});

test('youtube reports a video it no longer returns as gone', function (): void {
    $dataApi = config('trypost.platforms.youtube.data_api');
    Http::fake(["{$dataApi}/videos*" => Http::response(['items' => []])]);
    $account = SocialAccount::factory()->youtube()->create();
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::YouTube,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => 'removed-video',
    ]);

    try {
        app(YouTubePublicationMetricsCollector::class)->collect($publication, CarbonImmutable::parse('2026-09-23', 'UTC'));
        $this->fail('Expected the collector to report the video as gone.');
    } catch (AnalyticsCollectionException $exception) {
        expect($exception->gone)->toBeTrue();
    }
});

test('TikTok classifies an invalid access token as an authentication failure', function (): void {
    $account = SocialAccount::factory()->create(['platform' => Platform::TikTok]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::TikTok,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => '123456789',
    ]);
    Http::fake(['*' => Http::response(['error' => ['code' => 'access_token_invalid'], 'data' => []])]);

    expect(fn () => app(TikTokPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC')))
        ->toThrow(fn (AnalyticsCollectionException $exception): bool => $exception->category === 'authentication');
});

/**
 * @return array<string, mixed>
 */
function metaMissingObject(string $id): array
{
    return ['error' => [
        'message' => "Unsupported get request. Object with ID '{$id}' does not exist, cannot be loaded due to missing permissions, or does not support this operation.",
        'type' => 'GraphMethodException',
        'code' => 100,
        'error_subcode' => 33,
    ]];
}

/**
 * @return array{error: array{message: string, type: string, code: int}}
 */
function metaNonexistingVideoInsights(): array
{
    return ['error' => [
        'message' => '(#100) Tried accessing nonexisting field (video_insights)',
        'type' => 'OAuthException',
        'code' => 100,
    ]];
}

function metaGraphBase(Platform $platform): string
{
    return match ($platform) {
        Platform::Instagram, Platform::InstagramFacebook => $platform->graphApiUrl(),
        Platform::Facebook => config('trypost.platforms.facebook.graph_api'),
        Platform::Threads => config('trypost.platforms.threads.graph_api'),
    };
}

/**
 * @param  array<string, mixed>  $attributes
 */
function networkPublication(SocialAccount $account, string $remoteId, array $attributes = []): AnalyticsPublication
{
    return AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => $account->platform,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => $remoteId,
        ...$attributes,
    ]);
}

function collectFrom(AnalyticsPublication $publication): Closure
{
    return fn () => app(PublicationMetricsCollectorFactory::class)
        ->for($publication->platform)
        ->collect($publication, CarbonImmutable::today('UTC'));
}

/**
 * @param  array<string, mixed>  $attributes
 */
function metaMetricsPublication(Platform $platform, array $attributes = []): AnalyticsPublication
{
    return networkPublication(
        SocialAccount::factory()->create(['platform' => $platform, 'platform_user_id' => '17841400000000001']),
        '17897891718416700',
        ['content_type' => PublicationContentType::Reel, ...$attributes],
    );
}

test('a Meta post the network no longer returns is reported deleted while the account posts still read', function (Platform $platform, string $postsEdge): void {
    $publication = metaMetricsPublication($platform);
    $graph = metaGraphBase($platform);
    Http::fake([
        "{$graph}/17841400000000001/{$postsEdge}*" => Http::response(['data' => [['id' => '1']]]),
        '*' => Http::response(metaMissingObject('17897891718416700'), 400),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->gone)->toBeTrue()->and($exception->deletedOnNetwork)->toBeTrue());
})->with([
    'instagram via facebook' => [Platform::InstagramFacebook, 'media'],
    'instagram login' => [Platform::Instagram, 'media'],
    'facebook' => [Platform::Facebook, 'published_posts'],
    'threads' => [Platform::Threads, 'threads'],
]);

test('a Facebook post is reported deleted even when the Page never granted insights', function (): void {
    $publication = metaMetricsPublication(Platform::Facebook, [
        'remote_id' => '17841400000000001_17897891718416700',
        'content_type' => PublicationContentType::Image,
    ]);
    $publication->socialAccount->update(['scopes' => ['pages_read_engagement']]);
    $graph = metaGraphBase(Platform::Facebook);
    Http::fake([
        "{$graph}/17841400000000001/published_posts*" => Http::response(['data' => [['id' => '1']]]),
        '*' => Http::response(metaMissingObject('17841400000000001_17897891718416700'), 400),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeTrue());
});

test('a Facebook Page post is reported deleted when its insights say it no longer exists, though its own node answers #10', function (): void {
    $publication = metaMetricsPublication(Platform::Facebook, [
        'remote_id' => '17841400000000001_17897891718416700',
        'content_type' => PublicationContentType::Text,
    ]);
    $graph = metaGraphBase(Platform::Facebook);
    Http::fake([
        "{$graph}/17841400000000001/published_posts*" => Http::response(['data' => [['id' => '1']]]),
        "{$graph}/17841400000000001_17897891718416700/insights*" => Http::response(metaMissingObject('17841400000000001_17897891718416700'), 400),
        '*' => Http::response(['error' => [
            'message' => "(#10) Object does not exist, cannot be loaded due to missing permission or reviewable feature, or does not support this operation. This endpoint requires the 'pages_read_engagement' permission or the 'Page Public Content Access' feature.",
            'type' => 'OAuthException',
            'code' => 10,
        ]], 400),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeTrue());
});

test('a Meta post is not reported deleted when the account posts cannot be read either', function (Platform $platform): void {
    $publication = metaMetricsPublication($platform);
    Http::fake(['*' => Http::response(metaMissingObject('17897891718416700'), 400)]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeFalse());
})->with([Platform::InstagramFacebook, Platform::Instagram, Platform::Facebook, Platform::Threads]);

test('a Meta post is not reported deleted when reading it fails for another reason', function (array $postRead): void {
    $publication = metaMetricsPublication(Platform::InstagramFacebook);
    $graph = metaGraphBase(Platform::InstagramFacebook);
    Http::fake([
        "{$graph}/17897891718416700/insights*" => Http::response(metaMissingObject('17897891718416700'), 400),
        "{$graph}/17897891718416700*" => Http::response(...$postRead),
        '*' => Http::response(['data' => [['id' => '1']]]),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeFalse());
})->with([
    'the post still reads' => [[['id' => '17897891718416700']]],
    'a server error' => [[['error' => ['code' => 2]], 500]],
    'code 100 without subcode 33' => [[['error' => ['code' => 100, 'message' => 'Unsupported']], 400]],
]);

test('a Facebook post whose metrics are refused for another reason never checks whether it was deleted', function (): void {
    $publication = metaMetricsPublication(Platform::Facebook, [
        'remote_id' => '17841400000000001_17897891718416700',
        'content_type' => PublicationContentType::Image,
    ]);
    Http::fake(['*' => Http::response(['error' => ['code' => 100, 'message' => 'Unsupported metric']], 400)]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeFalse());
    Http::assertNotSent(fn (Request $request): bool => data_get($request->data(), 'fields') === 'id');
});

test('a Meta deletion check that fails only for now is retried before anything is reported', function (array $post, array $posts, string $category): void {
    $publication = metaMetricsPublication(Platform::InstagramFacebook);
    $graph = metaGraphBase(Platform::InstagramFacebook);
    Http::fake([
        "{$graph}/17897891718416700/insights*" => Http::response(metaMissingObject('17897891718416700'), 400),
        "{$graph}/17897891718416700*" => Http::response(...$post),
        "{$graph}/17841400000000001/media*" => Http::response(...$posts),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->category)->toBe($category)->and($exception->deletedOnNetwork)->toBeFalse());
})->with([
    'the post read is rate limited' => [[['error' => ['code' => 4]], 400], [['data' => []]], 'rate_limited'],
    'the post read is throttled' => [[[], 429], [['data' => []]], 'rate_limited'],
    'the posts read fails on the server' => [[metaMissingObject('17897891718416700'), 400], [['error' => ['code' => 2]], 500], 'transient'],
]);

test('a Meta read that fails for a reason other than a missing post never checks whether it was deleted', function (): void {
    $publication = metaMetricsPublication(Platform::Facebook, [
        'remote_id' => '17841400000000001_17897891718416700',
        'content_type' => PublicationContentType::Image,
    ]);
    $graph = metaGraphBase(Platform::Facebook);
    Http::fake(fn (Request $request) => str_contains($request->url(), '/insights')
        ? Http::response(metaMissingObject('17841400000000001_17897891718416700'), 400)
        : Http::response(['error' => ['code' => 4]], 400));

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->category)->toBe('rate_limited'));
    Http::assertNotSent(fn (Request $request): bool => data_get($request->data(), 'fields') === 'id');
});

test('a Facebook post on a Page without insights keeps its permission refusal when the deletion is not confirmed', function (): void {
    $publication = metaMetricsPublication(Platform::Facebook, [
        'remote_id' => '17841400000000001_17897891718416700',
        'content_type' => PublicationContentType::Image,
    ]);
    $publication->socialAccount->update(['scopes' => ['pages_read_engagement']]);
    $graph = metaGraphBase(Platform::Facebook);
    Http::fake([
        "{$graph}/17841400000000001/published_posts*" => Http::response(['error' => ['code' => 10]], 403),
        '*' => Http::response(metaMissingObject('17841400000000001_17897891718416700'), 400),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->category)->toBe('permission')->and($exception->deletedOnNetwork)->toBeFalse());
});

test('a Facebook reel without insights is reported deleted when the video itself is missing', function (): void {
    $publication = metaMetricsPublication(Platform::Facebook);
    $publication->socialAccount->update(['scopes' => ['pages_read_engagement']]);
    $graph = metaGraphBase(Platform::Facebook);
    Http::fake([
        "{$graph}/17841400000000001/published_posts*" => Http::response(['data' => [['id' => '1']]]),
        '*' => Http::response(metaMissingObject('17897891718416700'), 400),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeTrue())
        ->and(Http::recorded(fn (Request $request): bool => Uri::of($request->url())->path() === Uri::of("{$graph}/17897891718416700")->path()))->toHaveCount(1);
});

test('a Facebook reel without insights stays published when the video still reads', function (): void {
    $publication = metaMetricsPublication(Platform::Facebook);
    $publication->socialAccount->update(['scopes' => ['pages_read_engagement']]);
    $graph = metaGraphBase(Platform::Facebook);
    Http::fake([
        "{$graph}/17897891718416700*" => Http::response(['id' => '17897891718416700']),
        '*' => Http::response(metaMissingObject('17897891718416700'), 400),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->category)->toBe('permission')->and($exception->deletedOnNetwork)->toBeFalse());
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/published_posts'));
});

test('a Facebook reel whose insights answer a nonexisting field is reported deleted when the video itself is missing', function (): void {
    $publication = metaMetricsPublication(Platform::Facebook);
    $graph = metaGraphBase(Platform::Facebook);
    Http::fake([
        "{$graph}/17897891718416700/video_insights*" => Http::response(metaNonexistingVideoInsights(), 400),
        "{$graph}/17841400000000001/published_posts*" => Http::response(['data' => [['id' => '1']]]),
        '*' => Http::response(metaMissingObject('17897891718416700'), 400),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeTrue());
});

test('a Facebook reel whose insights answer a nonexisting field stays published unless its deletion is confirmed', function (array $video, array $posts): void {
    $publication = metaMetricsPublication(Platform::Facebook);
    $graph = metaGraphBase(Platform::Facebook);
    Http::fake([
        "{$graph}/17897891718416700/video_insights*" => Http::response(metaNonexistingVideoInsights(), 400),
        "{$graph}/17897891718416700*" => Http::response(...$video),
        "{$graph}/17841400000000001/published_posts*" => Http::response(...$posts),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->category)->toBe('malformed')->and($exception->deletedOnNetwork)->toBeFalse());
})->with([
    'the video still reads' => [[['id' => '17897891718416700']], [['data' => [['id' => '1']]]]],
    'the Page posts cannot be read either' => [[metaMissingObject('17897891718416700'), 400], [['error' => ['code' => 10]], 403]],
]);

test('a Facebook reel whose insights are rate limited never checks whether it was deleted', function (): void {
    $publication = metaMetricsPublication(Platform::Facebook);
    Http::fake(['*' => Http::response(['error' => ['code' => 4]], 400)]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->category)->toBe('rate_limited'));
    Http::assertNotSent(fn (Request $request): bool => data_get($request->data(), 'fields') === 'id');
});

test('a Facebook reel on a Page that never granted reading it never checks whether it was deleted', function (): void {
    $publication = metaMetricsPublication(Platform::Facebook);
    $publication->socialAccount->update(['scopes' => ['read_insights']]);
    Http::fake(['*' => Http::response(metaMissingObject('17897891718416700'), 400)]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->category)->toBe('permission')->and($exception->deletedOnNetwork)->toBeFalse());
    Http::assertNothingSent();
});

test('a Meta collector reused for another post forgets the first one\'s refusals', function (): void {
    $collector = app(FacebookPublicationMetricsCollector::class);
    $deleted = metaMetricsPublication(Platform::Facebook);
    $live = networkPublication($deleted->socialAccount, '17841400000000001_17897891718416799', ['content_type' => PublicationContentType::Image]);
    $live->socialAccount->update(['scopes' => ['pages_read_engagement']]);
    $graph = metaGraphBase(Platform::Facebook);
    Http::fake(fn (Request $request) => match (true) {
        str_contains($request->url(), '/published_posts') => Http::response(['data' => [['id' => '1']]]),
        str_contains($request->url(), '17897891718416700') => Http::response(metaMissingObject('17897891718416700'), 400),
        data_get($request->data(), 'fields') === 'id' => Http::response(metaMissingObject('17841400000000001_17897891718416799'), 400),
        default => Http::response(['error' => ['code' => 10]], 403),
    });

    expect(fn () => $collector->collect($deleted, CarbonImmutable::today('UTC')))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeTrue())
        ->and(fn () => $collector->collect($live, CarbonImmutable::today('UTC')))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->category)->toBe('permission')->and($exception->deletedOnNetwork)->toBeFalse());
});

test('a Meta read refused for permission never checks whether the post was deleted', function (): void {
    $publication = metaMetricsPublication(Platform::Threads);
    $graph = metaGraphBase(Platform::Threads);
    Http::fake([
        "{$graph}/17897891718416700/insights*" => Http::response(['error' => ['code' => 10]], 403),
        '*' => Http::response(['data' => [['id' => '1']]]),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->category)->toBe('permission')->and($exception->deletedOnNetwork)->toBeFalse());
    Http::assertSentCount(1);
});

test('a story is never reported deleted, since stories expire on their own', function (Platform $platform): void {
    $publication = metaMetricsPublication($platform, ['content_type' => PublicationContentType::Story]);
    Http::fake(['*' => Http::response(metaMissingObject('17897891718416700'), 400)]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeFalse());
    Http::assertNotSent(fn (Request $request): bool => data_get($request->data(), 'fields') === 'id');
})->with([Platform::InstagramFacebook, Platform::Facebook]);

/**
 * @return array<string, mixed>
 */
function xNotFoundProblem(string $id, string $host = 'https://api.x.com'): array
{
    return [
        'type' => "{$host}/2/problems/resource-not-found",
        'title' => 'Not Found Error',
        'detail' => "Could not find tweet with id: [{$id}].",
        'resource_type' => 'tweet',
        'resource_id' => $id,
    ];
}

test('an X post the network deleted is reported deleted from the lookup itself', function (string $host): void {
    $publication = networkPublication(SocialAccount::factory()->x()->create(), '1900000000000000001');
    Http::fake(['*' => Http::response(['errors' => [xNotFoundProblem('1900000000000000001', $host)]])]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeTrue());
    Http::assertSentCount(1);
})->with([
    'api.x.com' => ['https://api.x.com'],
    'api.twitter.com' => ['https://api.twitter.com'],
]);

test('an X problem that does not name this post as deleted is not reported deleted', function (array $error): void {
    $publication = networkPublication(SocialAccount::factory()->x()->create(), '1900000000000000001');
    Http::fake(['*' => Http::response(['errors' => [$error]])]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeFalse());
})->with([
    'not authorized' => [['type' => 'https://api.x.com/2/problems/not-authorized-for-resource', 'resource_type' => 'tweet', 'resource_id' => '1900000000000000001']],
    'another post' => [xNotFoundProblem('1900000000000000002')],
    'not a post' => [[...xNotFoundProblem('1900000000000000001'), 'resource_type' => 'user']],
    'no resource id' => [collect(xNotFoundProblem('1900000000000000001'))->except('resource_id')->all()],
]);

test('an X post read with its reply polls is reported deleted when the lookup names the post itself', function (): void {
    $account = SocialAccount::factory()->x()->create();
    $post = Post::factory()->forAccount($account, ContentType::XPoll)->published()->create([
        'meta' => ['poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 1440], 'thread_replies' => [
            ['text' => 'And next time?', 'media' => [], 'poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]],
        ]],
    ]);
    $post->forceFill(['thread_reply_ids' => ['1900000000000000002']])->save();
    $publication = networkPublication($account, '1900000000000000001', ['post_id' => $post->id]);
    Http::fake([config('trypost.platforms.x.api').'/tweets*' => Http::response([
        'data' => [['id' => '1900000000000000002', 'public_metrics' => ['impression_count' => 3]]],
        'errors' => [xNotFoundProblem('1900000000000000001')],
    ])]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeTrue());
    Http::assertSent(fn (Request $request): bool => $request['ids'] === '1900000000000000001,1900000000000000002');
});

test('a Bluesky post the AppView returns is read once, with no deletion check', function (): void {
    $publication = networkPublication(SocialAccount::factory()->bluesky()->create(['platform_user_id' => 'did:plc:trypost']), '3kpost');
    $appView = config('trypost.platforms.bluesky.public_appview');
    Http::fake(["{$appView}/xrpc/app.bsky.feed.getPosts*" => Http::response(['posts' => [['likeCount' => 2, 'replyCount' => 1]]])]);

    collectFrom($publication)();

    Http::assertSentCount(1);
});

test('a Bluesky post its repository no longer holds is reported deleted while the repository still reads', function (?string $service): void {
    $account = SocialAccount::factory()->bluesky()->create(['platform_user_id' => 'did:plc:trypost']);
    $account->update(['meta' => [...$account->meta, 'service' => $service ?? data_get($account->meta, 'service')]]);
    $pds = data_get($account->fresh()->meta, 'service');
    $publication = networkPublication($account, '3kpost');
    $appView = config('trypost.platforms.bluesky.public_appview');
    Http::fake([
        "{$appView}/xrpc/app.bsky.feed.getPosts*" => Http::response(['posts' => []]),
        "{$pds}/xrpc/com.atproto.repo.getRecord*" => Http::response(['error' => 'RecordNotFound', 'message' => 'Could not locate record'], 400),
        "{$pds}/xrpc/com.atproto.repo.listRecords*" => Http::response(['records' => [['uri' => 'at://did:plc:trypost/app.bsky.feed.post/3kother']]]),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeTrue());
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), BlueskyLexicon::GET_RECORD)
        && data_get($request->data(), 'repo') === 'did:plc:trypost'
        && data_get($request->data(), 'collection') === BlueskyLexicon::FEED_POST
        && data_get($request->data(), 'rkey') === '3kpost'
        && ! $request->hasHeader('Authorization'));
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), BlueskyLexicon::LIST_RECORDS)
        && data_get($request->data(), 'repo') === 'did:plc:trypost'
        && data_get($request->data(), 'collection') === BlueskyLexicon::FEED_POST
        && (int) data_get($request->data(), 'limit') === 1
        && ! $request->hasHeader('Authorization'));
})->with([
    'the account PDS' => [null],
    'a self-hosted PDS' => ['https://pds.example.test'],
]);

test('a Bluesky post the AppView hides, or one whose repository cannot be read, is not reported deleted', function (array $record, array $list): void {
    $account = SocialAccount::factory()->bluesky()->create(['platform_user_id' => 'did:plc:trypost']);
    $publication = networkPublication($account, '3kpost');
    $appView = config('trypost.platforms.bluesky.public_appview');
    $pds = $account->bluesky_service;
    Http::fake([
        "{$appView}/xrpc/app.bsky.feed.getPosts*" => Http::response(['posts' => []]),
        "{$pds}/xrpc/com.atproto.repo.getRecord*" => Http::response(...$record),
        "{$pds}/xrpc/com.atproto.repo.listRecords*" => Http::response(...$list),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeFalse());
})->with([
    'the record still exists' => [[['uri' => 'at://did:plc:trypost/app.bsky.feed.post/3kpost']], [['records' => []]]],
    'the repository is deactivated' => [[['error' => 'RepoDeactivated'], 400], [['records' => []]]],
    'the repository does not list' => [[['error' => 'RecordNotFound'], 400], [['error' => 'RepoNotFound'], 400]],
]);

test('a Mastodon status the owner can no longer read is reported deleted while the account statuses still read', function (int $status): void {
    $account = SocialAccount::factory()->mastodon()->create(['scopes' => ['read', 'write']]);
    $publication = networkPublication($account, '113000000000000001');
    Http::fake([
        "{$account->mastodon_instance}/api/v1/statuses/113000000000000001" => Http::response(['error' => 'Record not found'], $status),
        "{$account->mastodon_instance}/api/v1/accounts/*" => Http::response([['id' => '113000000000000002']]),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeTrue());
    Http::assertSent(fn (Request $request): bool => Uri::of($request->url())->path() === "api/v1/accounts/{$account->platform_user_id}/statuses"
        && data_get($request->data(), 'limit') === 1
        && $request->hasHeader('Authorization'));
})->with(['404' => [404], '410' => [410]]);

test('a Mastodon status is not reported deleted without an owner read, an error other than 404, or an account that no longer reads', function (array $scopes, int $status, int $accountStatus): void {
    $account = SocialAccount::factory()->mastodon()->create(['scopes' => $scopes]);
    $publication = networkPublication($account, '113000000000000001');
    Http::fake([
        "{$account->mastodon_instance}/api/v1/statuses/*" => Http::response(['error' => 'Record not found'], $status),
        "{$account->mastodon_instance}/api/v1/accounts/*" => Http::response([], $accountStatus),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeFalse());
})->with([
    'without read access' => [['write'], 404, 200],
    'a server error' => [['read', 'write'], 500, 200],
    'a refusal' => [['read', 'write'], 403, 200],
    'the account no longer reads' => [['read', 'write'], 404, 401],
]);

test('a deletion check that fails only for now is retried before anything is reported', function (Closure $account, Closure $fakes, string $category): void {
    $publication = networkPublication($account(), '113000000000000001');
    Http::fake($fakes($publication->socialAccount));

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->category)->toBe($category)->and($exception->gone)->toBeFalse());
})->with([
    'mastodon statuses fail on the server' => [
        fn (): SocialAccount => SocialAccount::factory()->mastodon()->create(['scopes' => ['read']]),
        fn (SocialAccount $account): array => [
            "{$account->mastodon_instance}/api/v1/accounts/*" => Http::response([], 503),
            '*' => Http::response([], 404),
        ],
        'transient',
    ],
    'pinterest Pins fail on the server' => [
        fn (): SocialAccount => SocialAccount::factory()->pinterest()->create(),
        fn (): array => [
            config('trypost.platforms.pinterest.api').'/pins?*' => Http::response([], 503),
            '*' => Http::response(['code' => 2], 404),
        ],
        'transient',
    ],
    'pinterest Pin read is rate limited' => [
        fn (): SocialAccount => SocialAccount::factory()->pinterest()->create(),
        fn (): array => [
            config('trypost.platforms.pinterest.api').'/pins/113000000000000001/analytics*' => Http::response(['code' => 2], 404),
            '*' => Http::response([], 429),
        ],
        'rate_limited',
    ],
    'bluesky record read fails on the server' => [
        fn (): SocialAccount => SocialAccount::factory()->bluesky()->create(['platform_user_id' => 'did:plc:trypost']),
        fn (SocialAccount $account): array => [
            config('trypost.platforms.bluesky.public_appview').'/xrpc/app.bsky.feed.getPosts*' => Http::response(['posts' => []]),
            '*' => Http::response([], 503),
        ],
        'transient',
    ],
]);

test('a Pinterest Pin the account no longer has is reported deleted while its Pins still read', function (): void {
    $publication = networkPublication(SocialAccount::factory()->pinterest()->create(), '900000000000000001');
    $api = config('trypost.platforms.pinterest.api');
    Http::fake([
        "{$api}/pins/900000000000000001*" => Http::response(['code' => 2, 'message' => 'Pin not found.'], 404),
        "{$api}/pins?page_size=1" => Http::response(['items' => [['id' => '900000000000000002']]]),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeTrue());
});

test('a Pinterest Pin that still reads, is refused, or whose Pins do not read, is not reported deleted', function (array $pin, array $pins): void {
    $publication = networkPublication(SocialAccount::factory()->pinterest()->create(), '900000000000000001');
    $api = config('trypost.platforms.pinterest.api');
    Http::fake([
        "{$api}/pins/900000000000000001/analytics*" => Http::response(['code' => 2], 404),
        "{$api}/pins/900000000000000001" => Http::response(...$pin),
        "{$api}/pins?page_size=1" => Http::response(...$pins),
    ]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->deletedOnNetwork)->toBeFalse());
})->with([
    'the Pin still reads' => [[['id' => '900000000000000001']], [['items' => []]]],
    'the Pin read is refused' => [[['code' => 3], 401], [['items' => []]]],
    'the Pins do not read' => [[['code' => 2], 404], [['code' => 3], 401]],
]);

test('a Pinterest read refused for authentication never checks whether the Pin was deleted', function (): void {
    $publication = networkPublication(SocialAccount::factory()->pinterest()->create(), '900000000000000001');
    Http::fake(['*' => Http::response(['code' => 3], 401)]);

    expect(collectFrom($publication))->toThrow(fn (AnalyticsCollectionException $exception): Expectation => expect($exception->category)->toBe('authentication'));
    Http::assertSentCount(1);
});

/**
 * @return array<string, mixed>
 */
function xPollResponse(string $endsAt): array
{
    return [
        'data' => [
            'attachments' => ['poll_ids' => ['2117330255450890240']],
            'public_metrics' => ['impression_count' => 200, 'like_count' => 4],
        ],
        'includes' => ['polls' => [[
            'id' => '2117330255450890240',
            'duration_minutes' => 1440,
            'end_datetime' => $endsAt,
            'voting_status' => 'open',
            'options' => [
                ['position' => 2, 'label' => '❌ No refund', 'votes' => 2],
                ['position' => 1, 'label' => '✅ Refund', 'votes' => 1],
            ],
        ]]],
    ];
}

test('the x collector reads the poll with the metrics in one request', function (): void {
    $account = SocialAccount::factory()->create(['platform' => Platform::X]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::X,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => '2117330256323379666',
    ]);
    $endsAt = now('UTC')->addDay()->toIso8601ZuluString('millisecond');
    Http::fake([config('trypost.platforms.x.api').'/tweets/2117330256323379666*' => Http::response(xPollResponse($endsAt))]);

    $observation = app(XPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request['expansions'] === 'attachments.poll_ids'
        && $request['poll.fields'] === XPoll::LOOKUP_FIELDS);
    expect($observation->providerMetadata['poll'])->toEqual([
        'options' => [
            ['label' => '✅ Refund', 'votes' => 1],
            ['label' => '❌ No refund', 'votes' => 2],
        ],
        'voting_status' => 'open',
        'end_datetime' => $endsAt,
        'duration_minutes' => 1440,
    ]);
    $metrics = collect($observation->metrics)->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value]);
    expect($metrics->all())->toMatchArray(['impressions' => 200, 'reactions' => 4]);
});

test('a poll whose voting state x does not report stores no state', function (array $poll): void {
    $account = SocialAccount::factory()->create(['platform' => Platform::X]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::X,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => '2117330256323379666',
    ]);
    $response = xPollResponse(now('UTC')->addDay()->toIso8601ZuluString('millisecond'));
    data_set($response, 'includes.polls.0', [...Arr::except(data_get($response, 'includes.polls.0'), 'voting_status'), ...$poll]);
    Http::fake([config('trypost.platforms.x.api').'/tweets/2117330256323379666*' => Http::response($response)]);

    $observation = app(XPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    expect(data_get($observation->providerMetadata, 'poll.voting_status'))->toBeNull();
})->with([
    'missing' => [[]],
    'unknown' => [['voting_status' => 'paused']],
]);

test('a post without a poll stores no poll result', function (): void {
    Http::fake(['*' => Http::response(['data' => ['public_metrics' => ['impression_count' => 200, 'like_count' => 4]]])]);
    $account = SocialAccount::factory()->create(['platform' => Platform::X]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::X,
        'platform_user_id' => $account->platform_user_id,
    ]);

    $observation = app(XPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    expect($observation->providerMetadata)->toBeNull();
    $metrics = collect($observation->metrics)->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value]);
    expect($metrics->all())->toMatchArray(['impressions' => 200, 'reactions' => 4]);
});

test('the x collector reads the polls of the thread replies in the same request as the post', function (): void {
    $account = SocialAccount::factory()->create(['platform' => Platform::X]);
    $post = Post::factory()->forAccount($account, ContentType::XPoll)->published()->create([
        'meta' => ['poll' => ['options' => ['✅ Refund', '❌ No refund'], 'duration_minutes' => 1440], 'thread_replies' => [
            ['text' => 'Why?', 'media' => []],
            ['text' => 'And next time?', 'media' => [], 'poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]],
        ]],
    ]);
    $post->forceFill(['thread_reply_ids' => ['2117330256323379667', '2117330256323379668']])->save();
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'post_id' => $post->id,
        'platform' => Platform::X,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => '2117330256323379666',
    ]);
    $endsAt = now('UTC')->addDay()->toIso8601ZuluString('millisecond');
    $root = xPollResponse($endsAt);
    Http::fake([config('trypost.platforms.x.api').'/tweets*' => Http::response([
        'data' => [
            ['id' => '2117330256323379666', ...$root['data']],
            ['id' => '2117330256323379668', 'attachments' => ['poll_ids' => ['2117330255450890241']], 'public_metrics' => ['impression_count' => 9]],
        ],
        'includes' => ['polls' => [...$root['includes']['polls'], [
            'id' => '2117330255450890241',
            'duration_minutes' => 60,
            'end_datetime' => $endsAt,
            'voting_status' => 'open',
            'options' => [['position' => 1, 'label' => 'Yes', 'votes' => 5], ['position' => 2, 'label' => 'No', 'votes' => 3]],
        ]]],
    ])]);

    $observation = app(XPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), config('trypost.platforms.x.api').'/tweets?')
        && $request['ids'] === '2117330256323379666,2117330256323379668');
    expect($observation->providerMetadata['poll']['options'])->toEqual([
        ['label' => '✅ Refund', 'votes' => 1],
        ['label' => '❌ No refund', 'votes' => 2],
    ])->and($observation->providerMetadata['thread_polls'])->toEqual([[
        'reply' => 1,
        'options' => [['label' => 'Yes', 'votes' => 5], ['label' => 'No', 'votes' => 3]],
        'voting_status' => 'open',
        'end_datetime' => $endsAt,
        'duration_minutes' => 60,
    ]]);
    $metrics = collect($observation->metrics)->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value]);
    expect($metrics->all())->toMatchArray(['impressions' => 200, 'reactions' => 4]);
});

test('the x collector reads the post alone when the reply with a poll never went live', function (): void {
    $account = SocialAccount::factory()->create(['platform' => Platform::X]);
    $post = Post::factory()->forAccount($account, ContentType::XPoll)->published()->create([
        'meta' => ['poll' => ['options' => ['✅ Refund', '❌ No refund'], 'duration_minutes' => 1440], 'thread_replies' => [
            ['text' => 'Why?', 'media' => []],
            ['text' => 'And next time?', 'media' => [], 'poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]],
        ]],
    ]);
    $post->forceFill(['thread_reply_ids' => ['2117330256323379667']])->save();
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'post_id' => $post->id,
        'platform' => Platform::X,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => '2117330256323379666',
    ]);
    Http::fake([config('trypost.platforms.x.api').'/tweets/2117330256323379666*' => Http::response(xPollResponse(now('UTC')->addDay()->toIso8601ZuluString('millisecond')))]);

    $observation = app(XPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), config('trypost.platforms.x.api').'/tweets/2117330256323379666'));
    expect($observation->providerMetadata)->toHaveKey('poll')->not->toHaveKey('thread_polls');
});

test('the x collector leaves out a reply poll whose tweet is gone and still reads the post', function (): void {
    $account = SocialAccount::factory()->create(['platform' => Platform::X]);
    $post = Post::factory()->forAccount($account, ContentType::XPoll)->published()->create([
        'meta' => ['poll' => ['options' => ['✅ Refund', '❌ No refund'], 'duration_minutes' => 1440], 'thread_replies' => [
            ['text' => 'And next time?', 'media' => [], 'poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]],
        ]],
    ]);
    $post->forceFill(['thread_reply_ids' => ['2117330256323379668']])->save();
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'post_id' => $post->id,
        'platform' => Platform::X,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => '2117330256323379666',
    ]);
    $root = xPollResponse(now('UTC')->addDay()->toIso8601ZuluString('millisecond'));
    Http::fake([config('trypost.platforms.x.api').'/tweets*' => Http::response([
        'data' => [['id' => '2117330256323379666', ...$root['data']]],
        'includes' => $root['includes'],
        'errors' => [['resource_id' => '2117330256323379668', 'title' => 'Not Found Error']],
    ])]);

    $observation = app(XPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    expect($observation->providerMetadata)->toHaveKey('poll')->not->toHaveKey('thread_polls');
    $metrics = collect($observation->metrics)->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value]);
    expect($metrics->all())->toMatchArray(['impressions' => 200]);
});

/**
 * A published Mastodon poll whose second reply is a poll too, with its publication.
 */
function mastodonThreadPollPublication(): AnalyticsPublication
{
    $account = SocialAccount::factory()->mastodon()->create();
    $post = Post::factory()->forAccount($account, ContentType::MastodonPoll)->published()->create([
        'meta' => ['poll' => ['options' => ['Tabs', 'Spaces'], 'duration_minutes' => 1440], 'thread_replies' => [
            ['text' => 'Why?', 'media' => []],
            ['text' => 'And next time?', 'media' => [], 'poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]],
        ]],
    ]);
    $post->forceFill(['thread_reply_ids' => ['200', '201']])->save();

    return AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'post_id' => $post->id,
        'platform' => Platform::Mastodon,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => '100',
    ]);
}

/**
 * @param  array<int, int>  $votes
 * @return array<string, mixed>
 */
function mastodonPollStatus(string $id, array $labels, array $votes, string $endsAt): array
{
    return [
        'id' => $id,
        'replies_count' => 1,
        'reblogs_count' => 2,
        'favourites_count' => 3,
        'poll' => [
            'expires_at' => $endsAt,
            'expired' => false,
            'multiple' => false,
            'options' => collect($labels)->map(fn (string $label, int $index): array => ['title' => $label, 'votes_count' => $votes[$index]])->all(),
        ],
    ];
}

test('the mastodon collector reads the polls of the thread replies in the same request as the status', function (): void {
    $publication = mastodonThreadPollPublication();
    $endsAt = now('UTC')->addDay()->toIso8601ZuluString();
    Http::fake(['https://mastodon.social/api/v1/statuses?*' => Http::response([
        mastodonPollStatus('201', ['Yes', 'No'], [5, 3], $endsAt),
        mastodonPollStatus('100', ['Tabs', 'Spaces'], [1, 2], $endsAt),
    ])]);

    $observation = app(MastodonPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://mastodon.social/api/v1/statuses?id%5B%5D=100&id%5B%5D=201');
    expect($observation->providerMetadata['poll']['options'])->toEqual([['label' => 'Tabs', 'votes' => 1], ['label' => 'Spaces', 'votes' => 2]])
        ->and($observation->providerMetadata['thread_polls'])->toEqual([[
            'reply' => 1,
            'options' => [['label' => 'Yes', 'votes' => 5], ['label' => 'No', 'votes' => 3]],
            'voting_status' => 'open',
            'end_datetime' => $endsAt,
            'duration_minutes' => null,
            'multiple' => false,
            'voters' => null,
            'totals_hidden' => false,
        ]]);
    expect(collect($observation->metrics)->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value])->all())
        ->toMatchArray(['reactions' => 3, 'comments' => 1, 'shares' => 2]);
});

test('the mastodon collector reads the status alone when the server has no multiple read or leaves the status out', function (int $status, array $body): void {
    $publication = mastodonThreadPollPublication();
    $endsAt = now('UTC')->addDay()->toIso8601ZuluString();
    Http::fake([
        'https://mastodon.social/api/v1/statuses?*' => Http::response($body, $status),
        'https://mastodon.social/api/v1/statuses/100' => Http::response(mastodonPollStatus('100', ['Tabs', 'Spaces'], [1, 2], $endsAt)),
    ]);

    $observation = app(MastodonPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    Http::assertSentCount(2);
    expect($observation->providerMetadata)->toHaveKey('poll')->not->toHaveKey('thread_polls');
})->with([
    'a server before mastodon 4.3' => [404, ['error' => 'Record not found']],
    'the status left out' => [200, []],
]);

test('the mastodon collector reads a thread without a reply poll as before, one status alone', function (): void {
    $publication = mastodonThreadPollPublication();
    $publication->post->forceFill(['meta' => ['poll' => ['options' => ['Tabs', 'Spaces'], 'duration_minutes' => 1440], 'thread_replies' => [['text' => 'Why?', 'media' => []]]]])->save();
    Http::fake(['https://mastodon.social/api/v1/statuses/100' => Http::response(mastodonPollStatus('100', ['Tabs', 'Spaces'], [1, 2], now('UTC')->addDay()->toIso8601ZuluString()))]);

    app(MastodonPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://mastodon.social/api/v1/statuses/100');
});

test('the mastodon collector retries later when the multiple read is only rate limited', function (): void {
    $publication = mastodonThreadPollPublication();
    Http::fake(['https://mastodon.social/api/v1/statuses?*' => Http::response(['error' => 'Too many requests'], 429)]);

    expect(fn () => app(MastodonPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC')))
        ->toThrow(AnalyticsCollectionException::class);
    Http::assertSentCount(1);
});

function threadsPollPublication(PublicationContentType $type = PublicationContentType::Poll): AnalyticsPublication
{
    $account = SocialAccount::factory()->threads()->create();

    return AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'platform' => Platform::Threads,
        'platform_user_id' => $account->platform_user_id,
        'remote_id' => 'thread-1',
        'content_type' => $type,
    ]);
}

function fakeThreadsInsights(mixed $postRead): void
{
    $graph = config('trypost.platforms.threads.graph_api');

    Http::fake([
        "{$graph}/thread-1/insights*" => Http::response(['data' => [['name' => 'views', 'total_value' => ['value' => 40]]]]),
        "{$graph}/thread-1?*" => $postRead,
    ]);
}

test('the threads collector reads a poll result on each metrics read, like x', function (): void {
    $endsAt = now('UTC')->addHours(12)->startOfSecond();
    fakeThreadsInsights(Http::response(['id' => 'thread-1', 'poll_attachment' => [
        'option_a' => 'Tabs',
        'option_b' => 'Spaces',
        'option_a_votes_percentage' => 0.25,
        'option_b_votes_percentage' => 0.75,
        'total_votes' => 8,
        'expiration_timestamp' => $endsAt->toIso8601String(),
    ]]));

    $observation = app(ThreadsPublicationMetricsCollector::class)->collect(threadsPollPublication(), CarbonImmutable::today('UTC'));

    expect($observation->providerMetadata)->toEqual(['poll' => [
        'options' => [['label' => 'Tabs', 'votes' => 2], ['label' => 'Spaces', 'votes' => 6]],
        'voting_status' => 'open',
        'end_datetime' => $endsAt->toIso8601ZuluString(),
        'duration_minutes' => null,
    ]]);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/thread-1?') && $request['fields'] === ThreadsPoll::LOOKUP_FIELDS);
});

test('the threads collector makes no poll read for a post that is not a poll', function (): void {
    fakeThreadsInsights(Http::response([], 500));

    $observation = app(ThreadsPublicationMetricsCollector::class)->collect(threadsPollPublication(PublicationContentType::Text), CarbonImmutable::today('UTC'));

    expect($observation->providerMetadata)->toBeNull();
    Http::assertSentCount(1);
});

test('the threads collector keeps the metrics when the poll read is refused', function (): void {
    fakeThreadsInsights(Http::response(['error' => ['message' => 'Missing permission', 'type' => 'OAuthException', 'code' => 10]], 403));

    $observation = app(ThreadsPublicationMetricsCollector::class)->collect(threadsPollPublication(), CarbonImmutable::today('UTC'));

    expect($observation->providerMetadata)->toBeNull()
        ->and(collect($observation->metrics)->mapWithKeys(fn ($metric) => [$metric->key->value => $metric->value])->all())->toMatchArray(['views' => 40]);
});

test('the threads collector stops reading a poll once its stored result is closed', function (): void {
    $publication = threadsPollPublication();
    $publication->update(['provider_metadata' => ['poll' => ['options' => [], 'voting_status' => 'closed']]]);
    fakeThreadsInsights(Http::response([], 500));

    $observation = app(ThreadsPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    expect($observation->providerMetadata)->toBeNull();
    Http::assertSentCount(1);
});

test('the mastodon collector skips a reply poll the multiple read leaves out and keeps the others', function (): void {
    $publication = mastodonThreadPollPublication();
    $publication->post->forceFill(['meta' => ['poll' => ['options' => ['Tabs', 'Spaces'], 'duration_minutes' => 1440], 'thread_replies' => [
        ['text' => 'Why?', 'media' => [], 'poll' => ['options' => ['Fast', 'Slow'], 'duration_minutes' => 60]],
        ['text' => 'And next time?', 'media' => [], 'poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]],
    ]]])->save();
    $endsAt = now('UTC')->addDay()->toIso8601ZuluString();
    Http::fake(['https://mastodon.social/api/v1/statuses?*' => Http::response([
        mastodonPollStatus('100', ['Tabs', 'Spaces'], [1, 2], $endsAt),
        mastodonPollStatus('201', ['Yes', 'No'], [5, 3], $endsAt),
    ])]);

    $observation = app(MastodonPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://mastodon.social/api/v1/statuses?id%5B%5D=100&id%5B%5D=200&id%5B%5D=201');
    expect(collect($observation->providerMetadata['thread_polls'])->pluck('reply')->all())->toBe([1])
        ->and($observation->providerMetadata['thread_polls'][0]['options'])->toEqual([['label' => 'Yes', 'votes' => 5], ['label' => 'No', 'votes' => 3]]);
});

test('the mastodon collector reads the status alone when the multiple read is refused', function (int $status): void {
    $publication = mastodonThreadPollPublication();
    Http::fake([
        'https://mastodon.social/api/v1/statuses?*' => Http::response(['error' => 'This action is not allowed'], $status),
        'https://mastodon.social/api/v1/statuses/100' => Http::response(mastodonPollStatus('100', ['Tabs', 'Spaces'], [1, 2], now('UTC')->addDay()->toIso8601ZuluString())),
    ]);

    $observation = app(MastodonPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://mastodon.social/api/v1/statuses/100');
    expect($observation->providerMetadata)->toHaveKey('poll')->not->toHaveKey('thread_polls');
})->with([401, 403]);

test('the mastodon collector marks a reply poll whose totals mastodon hides', function (): void {
    $publication = mastodonThreadPollPublication();
    $endsAt = now('UTC')->addDay()->toIso8601ZuluString();
    $reply = mastodonPollStatus('201', ['Yes', 'No'], [5, 3], $endsAt);
    data_set($reply, 'poll.options', [['title' => 'Yes', 'votes_count' => null], ['title' => 'No', 'votes_count' => null]]);
    Http::fake(['https://mastodon.social/api/v1/statuses?*' => Http::response([mastodonPollStatus('100', ['Tabs', 'Spaces'], [1, 2], $endsAt), $reply])]);

    $observation = app(MastodonPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    expect($observation->providerMetadata['thread_polls'][0])->toMatchArray([
        'reply' => 1,
        'options' => [['label' => 'Yes', 'votes' => 0], ['label' => 'No', 'votes' => 0]],
        'totals_hidden' => true,
    ])
        ->and($observation->providerMetadata['poll']['totals_hidden'])->toBeFalse();
});

test('the mastodon collector keeps how many people voted on a multiple choice poll', function (): void {
    $publication = mastodonThreadPollPublication();
    $endsAt = now('UTC')->addDay()->toIso8601ZuluString();
    $status = mastodonPollStatus('100', ['Tabs', 'Spaces'], [4, 3], $endsAt);
    data_set($status, 'poll.multiple', true);
    data_set($status, 'poll.voters_count', 5);
    Http::fake(['https://mastodon.social/api/v1/statuses?*' => Http::response([$status, mastodonPollStatus('201', ['Yes', 'No'], [5, 3], $endsAt)])]);

    $observation = app(MastodonPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    expect($observation->providerMetadata['poll'])->toMatchArray(['multiple' => true, 'voters' => 5])
        ->and($observation->providerMetadata['thread_polls'][0])->toMatchArray(['multiple' => false, 'voters' => null]);
});

test('the threads collector retries later when the poll read fails for now', function (int $status): void {
    fakeThreadsInsights(Http::response(['error' => ['message' => 'Please retry', 'type' => 'OAuthException', 'code' => 2]], $status));

    expect(fn () => app(ThreadsPublicationMetricsCollector::class)->collect(threadsPollPublication(), CarbonImmutable::today('UTC')))
        ->toThrow(AnalyticsCollectionException::class);
})->with([500, 429]);

test('the threads collector stores no poll when the poll read has no poll', function (): void {
    fakeThreadsInsights(Http::response(['id' => 'thread-1']));

    $observation = app(ThreadsPublicationMetricsCollector::class)->collect(threadsPollPublication(), CarbonImmutable::today('UTC'));

    expect($observation->providerMetadata)->toBeNull();
    Http::assertSentCount(2);
});

test('the threads collector reads a poll once more after its stored end, so the final tally is stored closed', function (): void {
    $endedAt = now('UTC')->subHour()->startOfSecond();
    $publication = threadsPollPublication();
    $publication->update(['provider_metadata' => ['poll' => [
        'options' => [['label' => 'Tabs', 'votes' => 1], ['label' => 'Spaces', 'votes' => 1]],
        'voting_status' => 'open',
        'end_datetime' => $endedAt->toIso8601ZuluString(),
    ]]]);
    fakeThreadsInsights(Http::response(['id' => 'thread-1', 'poll_attachment' => [
        'option_a' => 'Tabs',
        'option_b' => 'Spaces',
        'option_a_votes_percentage' => 0.25,
        'option_b_votes_percentage' => 0.75,
        'total_votes' => 8,
        'expiration_timestamp' => $endedAt->toIso8601String(),
    ]]));

    $observation = app(ThreadsPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    expect(data_get($observation->providerMetadata, 'poll.voting_status'))->toBe('closed')
        ->and(data_get($observation->providerMetadata, 'poll.options'))->toBe([['label' => 'Tabs', 'votes' => 2], ['label' => 'Spaces', 'votes' => 6]]);
    Http::assertSentCount(2);
});

test('the threads collector keeps reading a poll whose stored end is still ahead', function (): void {
    $publication = threadsPollPublication();
    $publication->update(['provider_metadata' => ['poll' => [
        'options' => [['label' => 'Tabs', 'votes' => 0], ['label' => 'Spaces', 'votes' => 0]],
        'voting_status' => 'open',
        'end_datetime' => now('UTC')->addHours(2)->toIso8601ZuluString(),
    ]]]);
    fakeThreadsInsights(Http::response(['id' => 'thread-1', 'poll_attachment' => [
        'option_a' => 'Tabs',
        'option_b' => 'Spaces',
        'option_a_votes_percentage' => 0.5,
        'option_b_votes_percentage' => 0.5,
        'total_votes' => 4,
        'expiration_timestamp' => now('UTC')->addHours(2)->toIso8601String(),
    ]]));

    $observation = app(ThreadsPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    expect(data_get($observation->providerMetadata, 'poll.voting_status'))->toBe('open');
    Http::assertSentCount(2);
});

/**
 * A published Mastodon poll whose 24 replies are all polls, reply n published as status 200 + n.
 */
function mastodonFullThreadPollPublication(): AnalyticsPublication
{
    $publication = mastodonThreadPollPublication();
    $publication->post->forceFill([
        'meta' => ['poll' => ['options' => ['Tabs', 'Spaces'], 'duration_minutes' => 1440], 'thread_replies' => collect(range(0, 23))
            ->map(fn (int $reply): array => ['text' => "Reply {$reply}?", 'media' => [], 'poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]])
            ->all()],
        'thread_reply_ids' => collect(range(0, 23))->map(fn (int $reply): string => (string) (200 + $reply))->all(),
    ])->save();

    return $publication;
}

/**
 * @param  list<int>  $ids
 */
function mastodonStatusesUrl(array $ids): string
{
    return 'https://mastodon.social/api/v1/statuses?'.collect($ids)->map(fn (int $id): string => "id%5B%5D={$id}")->implode('&');
}

test('the mastodon collector reads a thread of 24 reply polls in reads of 20 statuses', function (): void {
    $publication = mastodonFullThreadPollPublication();
    $endsAt = now('UTC')->addDay()->toIso8601ZuluString();
    Http::fake(['https://mastodon.social/api/v1/statuses?*' => Http::sequence()
        ->push([mastodonPollStatus('100', ['Tabs', 'Spaces'], [1, 2], $endsAt), ...collect(range(200, 218))->map(fn (int $id): array => mastodonPollStatus((string) $id, ['Yes', 'No'], [$id - 200, 1], $endsAt))->all()])
        ->push(collect(range(219, 223))->map(fn (int $id): array => mastodonPollStatus((string) $id, ['Yes', 'No'], [$id - 200, 1], $endsAt))->all()),
    ]);

    $observation = app(MastodonPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->url() === mastodonStatusesUrl([100, ...range(200, 218)]));
    Http::assertSent(fn (Request $request): bool => $request->url() === mastodonStatusesUrl(range(219, 223)));
    expect(collect($observation->providerMetadata['thread_polls'])->pluck('reply')->all())->toBe(range(0, 23))
        ->and($observation->providerMetadata['thread_polls'][23]['options'])->toEqual([['label' => 'Yes', 'votes' => 23], ['label' => 'No', 'votes' => 1]])
        ->and($observation->providerMetadata['poll']['options'])->toEqual([['label' => 'Tabs', 'votes' => 1], ['label' => 'Spaces', 'votes' => 2]]);
});

test('the mastodon collector keeps the reply polls of the first read when a later read is refused', function (): void {
    $publication = mastodonFullThreadPollPublication();
    $endsAt = now('UTC')->addDay()->toIso8601ZuluString();
    Http::fake(['https://mastodon.social/api/v1/statuses?*' => Http::sequence()
        ->push([mastodonPollStatus('100', ['Tabs', 'Spaces'], [1, 2], $endsAt), ...collect(range(200, 218))->map(fn (int $id): array => mastodonPollStatus((string) $id, ['Yes', 'No'], [1, 1], $endsAt))->all()])
        ->push(['error' => 'This action is not allowed'], 403),
    ]);

    $observation = app(MastodonPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    Http::assertSentCount(2);
    expect(collect($observation->providerMetadata['thread_polls'])->pluck('reply')->all())->toBe(range(0, 18))
        ->and($observation->providerMetadata)->toHaveKey('poll');
});

test('the mastodon collector retries later when a later read of the thread is only rate limited', function (): void {
    $publication = mastodonFullThreadPollPublication();
    $endsAt = now('UTC')->addDay()->toIso8601ZuluString();
    Http::fake(['https://mastodon.social/api/v1/statuses?*' => Http::sequence()
        ->push([mastodonPollStatus('100', ['Tabs', 'Spaces'], [1, 2], $endsAt), ...collect(range(200, 218))->map(fn (int $id): array => mastodonPollStatus((string) $id, ['Yes', 'No'], [1, 1], $endsAt))->all()])
        ->push(['error' => 'Too many requests'], 429),
    ]);

    expect(fn () => app(MastodonPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC')))
        ->toThrow(AnalyticsCollectionException::class);
    Http::assertSentCount(2);
});

test('the mastodon collector stores only the reply poll of a plain post whose first reply is a poll', function (): void {
    $publication = mastodonThreadPollPublication();
    $publication->post->forceFill([
        'content_type' => ContentType::MastodonPost,
        'meta' => ['thread_replies' => [['text' => 'Tabs or spaces?', 'media' => [], 'poll' => ['options' => ['Tabs', 'Spaces'], 'duration_minutes' => 60]]]],
        'thread_reply_ids' => ['200'],
    ])->save();
    $endsAt = now('UTC')->addDay()->toIso8601ZuluString();
    $status = Arr::except(mastodonPollStatus('100', [], [], $endsAt), 'poll');
    Http::fake(['https://mastodon.social/api/v1/statuses?*' => Http::response([$status, mastodonPollStatus('200', ['Tabs', 'Spaces'], [4, 1], $endsAt)])]);

    $observation = app(MastodonPublicationMetricsCollector::class)->collect($publication, CarbonImmutable::today('UTC'));

    Http::assertSent(fn (Request $request): bool => $request->url() === mastodonStatusesUrl([100, 200]));
    expect($observation->providerMetadata)->not->toHaveKey('poll')
        ->and(collect($observation->providerMetadata['thread_polls'])->pluck('reply')->all())->toBe([0])
        ->and($observation->providerMetadata['thread_polls'][0]['options'])->toEqual([['label' => 'Tabs', 'votes' => 4], ['label' => 'Spaces', 'votes' => 1]]);
});

test('the threads collector logs a refused poll read with its category, reason and path', function (): void {
    Log::spy();
    fakeThreadsInsights(Http::response(['error' => ['message' => 'Missing permission', 'type' => 'OAuthException', 'code' => 10]], 403));
    $path = Uri::of(config('trypost.platforms.threads.graph_api').'/thread-1')->path();

    app(ThreadsPublicationMetricsCollector::class)->collect(threadsPollPublication(), CarbonImmutable::today('UTC'));

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $message === 'analytics.threads_read_refused'
        && data_get($context, 'category') === 'permission'
        && filled(data_get($context, 'reason'))
        && data_get($context, 'path') === $path)->once();
});
