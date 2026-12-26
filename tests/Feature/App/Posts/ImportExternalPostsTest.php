<?php

declare(strict_types=1);

use App\Actions\Analytics\SyncTryPostPublication as SyncTryPostPublicationAction;
use App\Actions\Analytics\UpsertAnalyticsPublication;
use App\Actions\Post\ImportExternalPosts;
use App\Dto\Analytics\DiscoveredPublication;
use App\Enums\Analytics\PublicationAvailability;
use App\Enums\Analytics\PublicationContentType;
use App\Enums\Analytics\PublicationOrigin;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Post\Origin;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Events\PostCreated;
use App\Events\PostStatusChanged;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Jobs\Analytics\SyncTryPostPublication;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsPublicationDailySnapshot;
use App\Models\InboxConversation;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Publications\FacebookPublicationCollector;
use App\Support\Inbox\PlatformIdHash;
use App\Support\Social\ThreadProgress;
use App\Support\Social\XPoll;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    $this->travelTo(CarbonImmutable::parse('2026-10-01 12:00:00', 'UTC'));
    config()->set('trypost.external_posts.import_limit', 50);
});

function externalPublication(SocialAccount $account, array $attributes = []): AnalyticsPublication
{
    return AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
        'network' => $account->platform->network(),
        'platform_user_id' => $account->platform_user_id,
        'platform' => $account->platform,
        'provider_published_at' => now()->subDay(),
        ...$attributes,
    ]);
}

function sentByTryPost(SocialAccount $account, string $platformPostId, string $content, CarbonImmutable $publishedAt, ?ContentType $contentType = null): Post
{
    return Post::factory()
        ->forAccount($account, $contentType ?? ($account->platform === Platform::TikTok ? ContentType::TikTokVideo : ContentType::defaultFor($account->platform)))
        ->published()
        ->create([
            'content' => $content,
            'origin' => Origin::TryPost,
            'platform_post_id' => $platformPostId,
            'platform_url' => null,
            'published_at' => $publishedAt,
        ]);
}

test('a publication becomes a published network post linked to its analytics row', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $publication = externalPublication($account, [
        'remote_id' => 'ig-1',
        'permalink' => 'https://www.instagram.com/reel/ig-1/',
        'excerpt' => "  First line\nSecond line  ",
        'content_type' => PublicationContentType::Reel,
        'provider_published_at' => CarbonImmutable::parse('2026-09-30 08:15:00', 'UTC'),
    ]);

    $created = ImportExternalPosts::execute($account);

    $post = Post::query()->imported()->sole();

    expect($created)->toBe([$post->id])
        ->and($post->origin)->toBe(Origin::Network)
        ->and($post->status)->toBe(PostStatus::Published)
        ->and($post->user_id)->toBeNull()
        ->and($post->created_via)->toBeNull()
        ->and($post->scheduled_at)->toBeNull()
        ->and($post->schedule_mode)->toBeNull()
        ->and($post->recurrence_frequency)->toBeNull()
        ->and($post->post_group_id)->not->toBeNull()
        ->and($post->content)->toBe("First line\nSecond line")
        ->and($post->media)->toBe([])
        ->and($post->published_at->toIso8601String())->toBe('2026-09-30T08:15:00+00:00')
        ->and($post->social_account_id)->toBe($account->id)
        ->and($post->platform)->toBe($account->platform)
        ->and($post->publish_status)->toBe(PublishStatus::Published)
        ->and($post->content_type)->toBe(ContentType::InstagramReel)
        ->and($post->platform_post_id)->toBe('ig-1')
        ->and($post->platform_url)->toBe('https://www.instagram.com/reel/ig-1/')
        ->and($publication->fresh()->post_id)->toBe($post->id);
});

test('an image-only publication without text imports with empty content', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    externalPublication($account, ['excerpt' => null]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->sole()->content)->toBe('');
});

test('only the newest publications up to the limit are imported regardless of insert order', function (): void {
    config()->set('trypost.external_posts.import_limit', 3);
    $account = SocialAccount::factory()->instagram()->create();

    foreach ([3, 1, 5, 2, 4] as $daysAgo) {
        externalPublication($account, ['remote_id' => "d{$daysAgo}", 'provider_published_at' => now()->subDays($daysAgo)]);
    }

    ImportExternalPosts::execute($account);

    expect(Post::query()->pluck('platform_post_id')->sort()->values()->all())->toBe(['d1', 'd2', 'd3']);
});

test('stories have their own import limit and never push feed posts out', function (): void {
    config()->set('trypost.external_posts.import_limit', 2);
    $account = SocialAccount::factory()->instagram()->create();

    foreach ([1, 2, 3] as $hoursAgo) {
        externalPublication($account, ['remote_id' => "story-{$hoursAgo}", 'content_type' => PublicationContentType::Story, 'provider_published_at' => now()->subHours($hoursAgo)]);
    }

    foreach ([1, 2, 3] as $daysAgo) {
        externalPublication($account, ['remote_id' => "feed-{$daysAgo}", 'content_type' => PublicationContentType::Image, 'provider_published_at' => now()->subDays($daysAgo)]);
    }

    ImportExternalPosts::execute($account);

    expect(Post::query()->pluck('platform_post_id')->sort()->values()->all())->toBe(['feed-1', 'feed-2', 'story-1', 'story-2']);
});

test('discovery imports newer posts and never removes older imports', function (): void {
    config()->set('trypost.external_posts.import_limit', 2);
    $account = SocialAccount::factory()->instagram()->create();
    externalPublication($account, ['remote_id' => 'old-1', 'provider_published_at' => now()->subDays(9)]);
    externalPublication($account, ['remote_id' => 'old-2', 'provider_published_at' => now()->subDays(8)]);
    ImportExternalPosts::execute($account);

    externalPublication($account, ['remote_id' => 'new-1', 'provider_published_at' => now()->subDays(2)]);
    externalPublication($account, ['remote_id' => 'new-2', 'provider_published_at' => now()->subDay()]);
    ImportExternalPosts::execute($account);

    expect(Post::query()->pluck('platform_post_id')->sort()->values()->all())->toBe(['new-1', 'new-2', 'old-1', 'old-2']);
});

test('x imports its newest publications however old, like every other network', function (): void {
    config()->set('trypost.external_posts.import_limit', 2);
    $account = SocialAccount::factory()->x()->create();
    foreach ([10, 40, 90] as $daysAgo) {
        externalPublication($account, ['remote_id' => "x-{$daysAgo}", 'provider_published_at' => now()->subDays($daysAgo)]);
    }

    ImportExternalPosts::execute($account);

    expect(Post::query()->pluck('platform_post_id')->sort()->values()->all())->toBe(['x-10', 'x-40']);
});

test('running the import twice creates each post once', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    externalPublication($account);

    ImportExternalPosts::execute($account);
    $second = ImportExternalPosts::execute($account);

    expect($second)->toBe([])
        ->and(Post::query()->imported()->count())->toBe(1);
});

test('a publication trypost already published is linked instead of duplicated', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $tryPost = Post::factory()->forAccount($account)->instagram()->published()->create([
        'platform_post_id' => 'shared-1',
    ]);
    $publication = externalPublication($account, ['remote_id' => 'shared-1']);

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and(Post::query()->imported()->count())->toBe(0)
        ->and($publication->fresh()->post_id)->toBe($tryPost->id);
});

test('a facebook post links the trypost video it carries by video id', function (): void {
    $account = SocialAccount::factory()->facebook()->create();
    $tryPost = Post::factory()->forAccount($account)->facebookReel()->published()->create([
        'platform_post_id' => 'video-9',
    ]);
    $publication = externalPublication($account, [
        'remote_id' => 'page_post-1',
        'provider_published_at' => now()->subMinute(),
        'provider_metadata' => ['video_id' => 'video-9'],
    ]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->count())->toBe(0)
        ->and($publication->fresh()->post_id)->toBe($tryPost->id);
});

test('turning text matching off keeps linking a facebook post by the media it carries', function (): void {
    config()->set('trypost.external_posts.match_window_minutes', 0);
    $account = SocialAccount::factory()->facebook()->create();
    $tryPost = Post::factory()->forAccount($account)->facebookReel()->published()->create(['platform_post_id' => 'video-9']);
    $publication = externalPublication($account, ['remote_id' => 'page_post-1', 'provider_published_at' => now()->subMinute(), 'provider_metadata' => ['video_id' => 'video-9']]);

    ImportExternalPosts::execute($account);

    expect($publication->fresh()->post_id)->toBe($tryPost->id);
});

test('a facebook video already tracked by its trypost publication is merged into it', function (): void {
    $account = SocialAccount::factory()->facebook()->create();
    $tryPost = Post::factory()->forAccount($account)->facebookReel()->published()->create([
        'platform_post_id' => 'video-9',
    ]);
    $tracked = externalPublication($account, [
        'remote_id' => 'video-9',
        'post_id' => $tryPost->id,
        'origin' => PublicationOrigin::TryPost,
        'content_type' => PublicationContentType::Video,
    ]);
    $external = externalPublication($account, [
        'remote_id' => 'page_post-1',
        'provider_published_at' => now()->subMinute(),
        'permalink' => 'https://www.facebook.com/reel/video-9',
        'content_type' => PublicationContentType::Reel,
        'provider_metadata' => ['video_id' => 'video-9'],
    ]);
    AnalyticsPublicationDailySnapshot::factory()->create([
        'publication_id' => $tracked->id,
        'date' => today()->subDay(),
        'views_count' => 200,
    ]);
    AnalyticsPublicationDailySnapshot::factory()->create([
        'publication_id' => $external->id,
        'date' => today(),
        'views_count' => 234,
        'comments_count' => 0,
    ]);

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and(Post::query()->imported()->count())->toBe(0)
        ->and($external->fresh())->toBeNull()
        ->and(AnalyticsPublication::query()->where('social_account_id', $account->id)->count())->toBe(1);

    $merged = $tracked->fresh();

    expect($merged->remote_id)->toBe('page_post-1')
        ->and($merged->content_type)->toBe(PublicationContentType::Reel)
        ->and($merged->post_id)->toBe($tryPost->id)
        ->and($merged->provider_metadata)->toEqual(['video_id' => 'video-9'])
        ->and($merged->dailySnapshots()->orderBy('date')->pluck('views_count')->all())->toBe([200, 234])
        ->and($tryPost->fresh()->platform_post_id)->toBe('video-9');
});

test('a merge keeps the trypost type when discovery could not tell it', function (): void {
    $account = SocialAccount::factory()->facebook()->create();
    $tryPost = Post::factory()->forAccount($account)->facebookReel()->published()->create(['platform_post_id' => 'video-9']);
    $tracked = externalPublication($account, ['remote_id' => 'video-9', 'post_id' => $tryPost->id, 'origin' => PublicationOrigin::TryPost, 'content_type' => PublicationContentType::Reel]);
    externalPublication($account, ['remote_id' => 'page_post-1', 'provider_published_at' => now()->subMinute(), 'content_type' => PublicationContentType::Unknown, 'provider_metadata' => ['video_id' => 'video-9']]);

    ImportExternalPosts::execute($account);

    expect($tracked->fresh()->remote_id)->toBe('page_post-1')
        ->and($tracked->fresh()->content_type)->toBe(PublicationContentType::Reel);
});

test('a merged facebook video stays one publication when it syncs and is discovered again', function (): void {
    $account = SocialAccount::factory()->facebook()->create();
    $tryPost = Post::factory()->forAccount($account)->facebookReel()->published()->create([
        'platform_post_id' => 'video-9',
        'content' => 'The caption written in TryPost',
    ]);
    $tracked = app(SyncTryPostPublicationAction::class)->handle($tryPost);
    $discovered = new DiscoveredPublication(
        providerPostId: 'page_post-1',
        publishedAt: now()->subHour()->toImmutable(),
        contentType: PublicationContentType::Reel,
        providerContentType: 'video_inline',
        permalink: 'https://www.facebook.com/reel/video-9/',
        excerpt: 'The caption on the Page',
        previewMetadata: null,
        providerMetadata: ['video_id' => 'video-9'],
    );
    app(UpsertAnalyticsPublication::class)->external($account, $discovered);

    ImportExternalPosts::execute($account);
    app(UpsertAnalyticsPublication::class)->external($account, $discovered);
    app(SyncTryPostPublicationAction::class)->handle($tryPost->fresh());
    ImportExternalPosts::execute($account);

    $publication = AnalyticsPublication::query()->where('social_account_id', $account->id)->sole();

    expect($publication->id)->toBe($tracked->id)
        ->and($publication->remote_id)->toBe('page_post-1')
        ->and($publication->post_id)->toBe($tryPost->id)
        ->and($publication->origin)->toBe(PublicationOrigin::TryPost)
        ->and($publication->permalink)->toBe('https://www.facebook.com/reel/video-9/')
        ->and($publication->provider_content_type)->toBe('video_inline')
        ->and($publication->excerpt)->toBe('The caption on the Page')
        ->and($publication->content_type)->toBe(PublicationContentType::Reel)
        ->and($publication->provider_published_at->toIso8601String())->toBe($discovered->publishedAt->toIso8601String())
        ->and(Post::query()->imported()->count())->toBe(0)
        ->and($tryPost->fresh()->platform_post_id)->toBe('video-9');
});

test('a facebook video carried by two page posts links neither, tracked or not', function (bool $tracked): void {
    $account = SocialAccount::factory()->facebook()->create();
    $tryPost = Post::factory()->forAccount($account)->facebookReel()->published()->create(['platform_post_id' => 'video-9']);

    if ($tracked) {
        externalPublication($account, ['remote_id' => 'video-9', 'post_id' => $tryPost->id, 'origin' => PublicationOrigin::TryPost]);
    }

    $original = externalPublication($account, ['remote_id' => 'page_post-1', 'provider_published_at' => now()->subMinutes(2), 'provider_metadata' => ['video_id' => 'video-9']]);
    $share = externalPublication($account, ['remote_id' => 'page_post-2', 'provider_published_at' => now()->subMinute(), 'provider_metadata' => ['video_id' => 'video-9']]);

    ImportExternalPosts::execute($account);
    ImportExternalPosts::execute($account);

    expect($original->fresh()->post_id)->toBeNull()
        ->and($share->fresh()->post_id)->toBeNull()
        ->and($tryPost->analyticsPublication?->remote_id)->toBe($tracked ? 'video-9' : null)
        ->and(Post::query()->imported()->exists())->toBeFalse();
})->with(['tracked' => true, 'not tracked yet' => false]);

test('a trypost post without a published time is placed by its publication clock', function (): void {
    $account = SocialAccount::factory()->facebook()->create();
    $tryPost = Post::factory()->forAccount($account)->facebookReel()->published()->create(['platform_post_id' => 'video-9']);
    $tryPost->forceFill(['published_at' => null, 'publication_updated_at' => now()->subMinutes(2)])->saveQuietly();
    $publication = externalPublication($account, ['remote_id' => 'page_post-1', 'provider_published_at' => now()->subMinute(), 'provider_metadata' => ['video_id' => 'video-9']]);

    ImportExternalPosts::execute($account);

    expect($publication->fresh()->post_id)->toBe($tryPost->id);
});

test('a page post deleted on the network no longer shares a facebook video', function (): void {
    $account = SocialAccount::factory()->facebook()->create();
    $tryPost = Post::factory()->forAccount($account)->facebookReel()->published()->create(['platform_post_id' => 'video-9']);
    $tracked = externalPublication($account, ['remote_id' => 'video-9', 'post_id' => $tryPost->id, 'origin' => PublicationOrigin::TryPost]);
    externalPublication($account, ['remote_id' => 'page_post-2', 'provider_published_at' => now()->subMinute(), 'availability' => PublicationAvailability::Deleted, 'provider_metadata' => ['video_id' => 'video-9']]);
    externalPublication($account, ['remote_id' => 'page_post-1', 'provider_published_at' => now()->subMinute(), 'provider_metadata' => ['video_id' => 'video-9']]);

    ImportExternalPosts::execute($account);

    expect($tracked->fresh()->remote_id)->toBe('page_post-1');
});

test('a page post sharing a facebook video days later does not stop the trypost one from merging', function (): void {
    $account = SocialAccount::factory()->facebook()->create();
    $tryPost = Post::factory()->forAccount($account)->facebookReel()->published()->create(['platform_post_id' => 'video-9', 'published_at' => now()->subDays(3)]);
    $tracked = externalPublication($account, ['remote_id' => 'video-9', 'post_id' => $tryPost->id, 'origin' => PublicationOrigin::TryPost]);
    externalPublication($account, ['remote_id' => 'page_post-1', 'provider_published_at' => now()->subDays(3)->addMinute(), 'provider_metadata' => ['video_id' => 'video-9']]);
    $share = externalPublication($account, ['remote_id' => 'page_post-2', 'provider_published_at' => now()->subHour(), 'provider_metadata' => ['video_id' => 'video-9']]);

    ImportExternalPosts::execute($account);

    expect($tracked->fresh()->remote_id)->toBe('page_post-1')
        ->and($share->fresh()->post_id)->toBeNull()
        ->and(Post::query()->imported()->exists())->toBeFalse();
});

test('an ambiguous page post is reported once a day, and a later share is not', function (): void {
    Log::spy();
    $account = SocialAccount::factory()->facebook()->create();
    $tryPost = Post::factory()->forAccount($account)->facebookReel()->published()->create(['platform_post_id' => 'video-9', 'published_at' => now()->subDays(2)]);
    externalPublication($account, ['remote_id' => 'video-9', 'post_id' => $tryPost->id, 'origin' => PublicationOrigin::TryPost]);
    $first = externalPublication($account, ['remote_id' => 'page_post-1', 'provider_published_at' => now()->subDays(2)->addMinute(), 'provider_metadata' => ['video_id' => 'video-9']]);
    $second = externalPublication($account, ['remote_id' => 'page_post-2', 'provider_published_at' => now()->subDays(2)->addMinutes(2), 'provider_metadata' => ['video_id' => 'video-9']]);
    $share = externalPublication($account, ['remote_id' => 'page_post-3', 'provider_published_at' => now()->subHour(), 'provider_metadata' => ['video_id' => 'video-9']]);

    ImportExternalPosts::execute($account);
    ImportExternalPosts::execute($account);

    $reported = fn (AnalyticsPublication $publication): Closure => fn (array $context): bool => $context['analytics_publication_id'] === $publication->id;
    Log::shouldHaveReceived('warning')->with('Facebook Page post carrying a TryPost media was left unlinked.', Mockery::on($reported($first)))->once();
    Log::shouldHaveReceived('warning')->with('Facebook Page post carrying a TryPost media was left unlinked.', Mockery::on($reported($second)))->once();
    Log::shouldNotHaveReceived('warning', ['Facebook Page post carrying a TryPost media was left unlinked.', Mockery::on($reported($share))]);
});

test('a facebook page post published long after the trypost post is not its own', function (bool $tracked): void {
    $account = SocialAccount::factory()->facebook()->create();
    $tryPost = Post::factory()->forAccount($account)->facebookReel()->published()->create(['platform_post_id' => 'video-9', 'published_at' => now()->subDays(2)]);

    if ($tracked) {
        externalPublication($account, ['remote_id' => 'video-9', 'post_id' => $tryPost->id, 'origin' => PublicationOrigin::TryPost]);
    }

    $later = externalPublication($account, ['remote_id' => 'page_post-1', 'provider_published_at' => now()->subHour(), 'provider_metadata' => ['video_id' => 'video-9']]);

    ImportExternalPosts::execute($account);

    expect($later->fresh()->post_id)->toBeNull()
        ->and($tryPost->analyticsPublication?->remote_id)->toBe($tracked ? 'video-9' : null)
        ->and(Post::query()->imported()->exists())->toBeFalse();
})->with(['tracked' => true, 'not tracked yet' => false]);

test('a facebook publication tracked as deleted is not merged into', function (): void {
    $account = SocialAccount::factory()->facebook()->create();
    $tryPost = Post::factory()->forAccount($account)->facebookReel()->published()->create(['platform_post_id' => 'video-9']);
    $tracked = externalPublication($account, ['remote_id' => 'video-9', 'post_id' => $tryPost->id, 'origin' => PublicationOrigin::TryPost, 'availability' => PublicationAvailability::Deleted]);
    $discovered = externalPublication($account, ['remote_id' => 'page_post-1', 'provider_published_at' => now()->subMinute(), 'provider_metadata' => ['video_id' => 'video-9']]);

    ImportExternalPosts::execute($account);

    expect($tracked->fresh()->remote_id)->toBe('video-9')
        ->and($discovered->fresh())->not->toBeNull()
        ->and(Post::query()->imported()->exists())->toBeFalse();
});

test('a facebook post matched by its own id links whatever else carries its media', function (): void {
    $account = SocialAccount::factory()->facebook()->create();
    $tryPost = Post::factory()->forAccount($account)->facebook()->published()->create(['platform_post_id' => 'page_post-2']);
    externalPublication($account, ['remote_id' => 'page_post-1', 'provider_published_at' => now()->subHours(3), 'provider_metadata' => ['photo_id' => 'photo-9']]);
    $own = externalPublication($account, ['remote_id' => 'page_post-2', 'provider_published_at' => now()->subHour(), 'provider_metadata' => ['photo_id' => 'photo-9']]);

    ImportExternalPosts::execute($account);

    expect($own->fresh()->post_id)->toBe($tryPost->id);
});

test('a trypost sync rewrites the link of a facebook publication that does not carry its media', function (): void {
    $account = SocialAccount::factory()->facebook()->create();
    $tryPost = Post::factory()->forAccount($account)->facebook()->published()->create(['platform_post_id' => 'page_post-2', 'platform_url' => 'https://www.facebook.com/page_post-2']);
    $tracked = externalPublication($account, ['remote_id' => 'page_post-1', 'post_id' => $tryPost->id, 'origin' => PublicationOrigin::TryPost, 'permalink' => 'https://www.facebook.com/page_post-1']);

    app(SyncTryPostPublicationAction::class)->handle($tryPost);

    expect($tracked->fresh()->permalink)->toBe('https://www.facebook.com/page_post-2');
});

test('a facebook publication links the post published under its own id before one sharing its media', function (): void {
    $account = SocialAccount::factory()->facebook()->create();
    $byMedia = Post::factory()->forAccount($account)->facebookReel()->published()->create(['platform_post_id' => 'video-9']);
    $byId = Post::factory()->forAccount($account)->facebook()->published()->create(['platform_post_id' => 'page_post-1']);
    $publication = externalPublication($account, ['remote_id' => 'page_post-1', 'provider_published_at' => now()->subMinute(), 'provider_metadata' => ['video_id' => 'video-9']]);

    ImportExternalPosts::execute($account);

    expect($publication->fresh()->post_id)->toBe($byId->id)
        ->and($byMedia->fresh()->analyticsPublication)->toBeNull();
});

test('a trypost sync rewrites the link of another network\'s publication found by its post', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $tryPost = Post::factory()->forAccount($account)->instagram()->published()->create(['platform_post_id' => 'media-9', 'platform_url' => 'https://www.instagram.com/p/media-9/']);
    $tracked = externalPublication($account, ['remote_id' => 'container-9', 'post_id' => $tryPost->id, 'origin' => PublicationOrigin::TryPost, 'permalink' => 'https://example.com/old']);

    app(SyncTryPostPublicationAction::class)->handle($tryPost);

    expect($tracked->fresh()->permalink)->toBe('https://www.instagram.com/p/media-9/');
});

test('two page posts carrying a facebook video in the same second link neither', function (): void {
    $account = SocialAccount::factory()->facebook()->create();
    $tryPost = Post::factory()->forAccount($account)->facebookReel()->published()->create(['platform_post_id' => 'video-9']);
    $tracked = externalPublication($account, ['remote_id' => 'video-9', 'post_id' => $tryPost->id, 'origin' => PublicationOrigin::TryPost]);
    $publishedAt = now()->subHour();
    externalPublication($account, ['remote_id' => 'page_post-1', 'provider_published_at' => $publishedAt, 'provider_metadata' => ['video_id' => 'video-9']]);
    externalPublication($account, ['remote_id' => 'page_post-2', 'provider_published_at' => $publishedAt, 'provider_metadata' => ['video_id' => 'video-9']]);

    ImportExternalPosts::execute($account);

    expect($tracked->fresh()->remote_id)->toBe('video-9')
        ->and(Post::query()->imported()->exists())->toBeFalse();
});

test('another page post sharing a merged facebook video stays a publication of its own', function (): void {
    $account = SocialAccount::factory()->facebook()->create();
    $tryPost = Post::factory()->forAccount($account)->facebookReel()->published()->create(['platform_post_id' => 'video-9']);
    $tracked = externalPublication($account, ['remote_id' => 'video-9', 'post_id' => $tryPost->id, 'origin' => PublicationOrigin::TryPost]);
    externalPublication($account, ['remote_id' => 'page_post-1', 'provider_published_at' => now()->subMinute(), 'provider_metadata' => ['video_id' => 'video-9']]);
    ImportExternalPosts::execute($account);
    $repost = externalPublication($account, ['remote_id' => 'page_post-2', 'provider_published_at' => now()->subMinute(), 'provider_metadata' => ['video_id' => 'video-9']]);

    ImportExternalPosts::execute($account);
    ImportExternalPosts::execute($account);

    expect($tracked->fresh()->remote_id)->toBe('page_post-1')
        ->and($repost->fresh())->not->toBeNull()
        ->and($repost->fresh()->post_id)->toBeNull()
        ->and(Post::query()->imported()->exists())->toBeFalse()
        ->and($tryPost->fresh()->platform_post_id)->toBe('video-9');
});

test('another network never links a post by a media id in its metadata', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $tryPost = Post::factory()->forAccount($account)->instagram()->published()->create(['platform_post_id' => 'media-9']);
    $publication = externalPublication($account, ['remote_id' => 'ig-1', 'provider_published_at' => now()->subMinute(), 'provider_metadata' => ['video_id' => 'media-9']]);

    ImportExternalPosts::execute($account);

    expect($publication->fresh()->post_id)->not->toBe($tryPost->id);
});

test('a publication of another network tracked under another id is left to that publication', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $tryPost = Post::factory()->forAccount($account)->instagram()->published()->create(['platform_post_id' => 'media-9']);
    $tracked = externalPublication($account, ['remote_id' => 'container-9', 'post_id' => $tryPost->id, 'origin' => PublicationOrigin::TryPost]);
    $discovered = externalPublication($account, ['remote_id' => 'media-9']);

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and(Post::query()->imported()->exists())->toBeFalse()
        ->and($tracked->fresh()->remote_id)->toBe('container-9')
        ->and($discovered->fresh()->post_id)->toBeNull();
});

test('a facebook photo discovered under its feed post id does not duplicate the original', function (bool $tracked): void {
    $account = SocialAccount::factory()->facebook()->create();
    $original = sentByTryPost($account, 'photo-9', 'Our photo', now()->subHour()->toImmutable());

    if ($tracked) {
        externalPublication($account, [
            'remote_id' => 'photo-9',
            'post_id' => $original->id,
            'origin' => PublicationOrigin::TryPost,
        ]);
    }

    Http::fake([
        '*/published_posts*' => Http::response(['data' => [[
            'id' => 'page_post-1',
            'message' => 'Our photo',
            'status_type' => 'added_photos',
            'created_time' => now()->subHour()->toIso8601String(),
            'attachments' => ['data' => [[
                'media_type' => 'photo',
                'type' => 'photo',
                'target' => ['id' => 'photo-9'],
            ]]],
        ]]]),
    ]);

    $page = app(FacebookPublicationCollector::class)->page($account, null, now()->subDay()->toImmutable());
    $publication = app(UpsertAnalyticsPublication::class)->external($account, $page->publications[0]);

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and(ImportExternalPosts::execute($account))->toBe([])
        ->and(Post::query()->imported()->count())->toBe(0)
        ->and(AnalyticsPublication::query()->where('social_account_id', $account->id)->sole()->post_id)->toBe($original->id);

    if ($tracked) {
        expect($publication->fresh())->toBeNull()
            ->and($original->fresh()->platform_post_id)->toBe('photo-9');
    }

    Http::assertSentCount(1);
})->with(['untracked original' => false, 'tracked original' => true]);

test('importing fires no post events and queues nothing', function (): void {
    Event::fake([PostCreated::class, PostStatusChanged::class]);
    $account = SocialAccount::factory()->instagram()->create();
    externalPublication($account);
    Queue::fake();

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->count())->toBe(1);
    Event::assertNotDispatched(PostCreated::class);
    Event::assertNotDispatched(PostStatusChanged::class);
    Queue::assertNothingPushed();
});

test('a broken publication is reported and the rest of the page still imports', function (): void {
    Exceptions::fake();
    $account = SocialAccount::factory()->instagram()->create();
    $broken = externalPublication($account, ['remote_id' => 'broken', 'provider_published_at' => now()->subDay()]);
    externalPublication($account, ['remote_id' => 'fine', 'provider_published_at' => now()->subDays(2)]);
    DB::table('analytics_publications')->where('id', $broken->id)->update(['content_type' => 'not-a-type']);

    ImportExternalPosts::execute($account);

    expect(Post::query()->pluck('platform_post_id')->all())->toBe(['fine'])
        ->and(DB::table('analytics_publications')->where('id', $broken->id)->value('post_id'))->toBeNull();
    Exceptions::assertReported(ValueError::class);
});

test('platforms excluded from analytics never import', function (): void {
    $account = SocialAccount::factory()->linkedin()->create();
    externalPublication($account);

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and(Post::query()->imported()->count())->toBe(0);
});

test('an account only imports its own workspace publications', function (): void {
    $ours = SocialAccount::factory()->instagram()->create();
    $theirs = SocialAccount::factory()->instagram()->create();
    externalPublication($ours, ['remote_id' => 'ours']);
    externalPublication($theirs, ['remote_id' => 'theirs']);

    ImportExternalPosts::execute($ours);

    $post = Post::query()->imported()->sole();

    expect($post->workspace_id)->toBe($ours->workspace_id)
        ->and($post->platform_post_id)->toBe('ours');
});

test('a reconnected account does not import posts that already exist', function (): void {
    $old = SocialAccount::factory()->instagram()->create();
    externalPublication($old, ['remote_id' => 'kept']);
    ImportExternalPosts::execute($old);
    $old->delete();

    $new = SocialAccount::factory()->instagram()->create([
        'workspace_id' => $old->workspace_id,
        'platform_user_id' => $old->platform_user_id,
    ]);
    AnalyticsPublication::query()->where('remote_id', 'kept')->update(['social_account_id' => $new->id]);

    ImportExternalPosts::execute($new);

    expect(Post::query()->imported()->count())->toBe(1);
});

test('a dismissed publication and one older than the history retention are skipped', function (): void {
    config()->set('trypost.posts.history_retention_days', 730);
    $account = SocialAccount::factory()->instagram()->create();
    externalPublication($account, ['remote_id' => 'dismissed', 'post_dismissed_at' => now()]);
    externalPublication($account, ['remote_id' => 'expired', 'provider_published_at' => now()->subDays(731)]);

    expect(ImportExternalPosts::execute($account))->toBe([]);
});

test('an import limit of zero turns importing off', function (): void {
    config()->set('trypost.external_posts.import_limit', 0);
    $account = SocialAccount::factory()->instagram()->create();
    externalPublication($account);

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and(Post::query()->imported()->count())->toBe(0);
});

test('an instagram post trypost published under its container id is linked instead of imported', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $tryPost = sentByTryPost($account, 'container-1', '<p>Launch   day</p><p>is <strong>here</strong> &amp; now</p>', now()->subHours(3)->toImmutable());
    $publication = externalPublication($account, [
        'remote_id' => 'media-1',
        'permalink' => 'https://www.instagram.com/p/media-1/',
        'excerpt' => "Launch day\nis here & now",
        'provider_published_at' => now()->subHours(3)->addMinutes(2),
    ]);

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and(Post::query()->imported()->count())->toBe(0)
        ->and($publication->fresh()->post_id)->toBe($tryPost->id)
        ->and($tryPost->fresh()->platform_post_id)->toBe('media-1')
        ->and($tryPost->fresh()->platform_url)->toBe('https://www.instagram.com/p/media-1/');
});

test('linking a sent post to its publication moves only the publication clock and queues no sync', function (): void {
    Queue::fake();
    $account = SocialAccount::factory()->instagram()->create();
    $tryPost = sentByTryPost($account, 'container-2', '<p>Quiet link</p>', now()->subHours(3)->toImmutable());
    $tryPost->forceFill(['updated_at' => now()->subDays(2)->startOfSecond(), 'publication_updated_at' => now()->subDays(2)->startOfSecond()])->saveQuietly();
    $updatedAt = $tryPost->fresh()->updated_at;
    externalPublication($account, [
        'remote_id' => 'media-2',
        'excerpt' => 'Quiet link',
        'provider_published_at' => now()->subHours(3)->addMinutes(2),
    ]);

    ImportExternalPosts::execute($account);

    expect($tryPost->fresh())
        ->platform_post_id->toBe('media-2')
        ->updated_at->toIso8601String()->toBe($updatedAt->toIso8601String())
        ->and($tryPost->fresh()->publication_updated_at->isAfter(now()->subMinute()))->toBeTrue();
    Queue::assertNotPushed(SyncTryPostPublication::class);
});

test('a tiktok post still keyed by its publish id is reconciled into the discovered video', function (ContentType $contentType, string $publishId, string $ellipsis): void {
    $account = SocialAccount::factory()->tiktok()->create();
    $tryPost = sentByTryPost($account, $publishId, '<p>A long description that the network cuts short</p>', now()->subHour()->toImmutable(), $contentType);
    $media = $contentType === ContentType::TikTokPhoto
        ? collect(range(1, 4))->map(fn (int $index): array => [
            'id' => "photo-{$index}",
            'url' => "https://cdn.example/photo-{$index}.jpg",
            'mime_type' => 'image/jpeg',
        ])->all()
        : [['id' => 'video-1', 'url' => 'https://cdn.example/video.mp4', 'mime_type' => 'video/mp4']];
    $tryPost->update(['media' => $media]);
    $provisional = externalPublication($account, [
        'remote_id' => $publishId,
        'post_id' => $tryPost->id,
        'origin' => PublicationOrigin::TryPost,
        'provider_synced_at' => null,
        'excerpt' => 'A long description that the network cuts short',
    ]);
    $discovered = externalPublication($account, [
        'remote_id' => '7300000000000000001',
        'permalink' => 'https://www.tiktok.com/@trypost/video/7300000000000000001',
        'excerpt' => 'A long description that the network'.$ellipsis,
        'content_type' => PublicationContentType::Video,
        'provider_published_at' => now()->subHour()->addMinutes(5),
    ]);

    expect(ImportExternalPosts::execute($account))->toBe([]);

    $tryPost->refresh();
    $provisional->refresh();

    $this->assertModelMissing($discovered);

    expect(Post::query()->imported()->count())->toBe(0)
        ->and($provisional->remote_id)->toBe('7300000000000000001')
        ->and($provisional->post_id)->toBe($tryPost->id)
        ->and($tryPost->content_type)->toBe($contentType)
        ->and($tryPost->fresh()->media)->toEqual($media)
        ->and($tryPost->platform_post_id)->toBe('7300000000000000001')
        ->and($tryPost->platform_url)->toBe('https://www.tiktok.com/@trypost/video/7300000000000000001');
})->with([
    'video' => [ContentType::TikTokVideo, 'v_pub_url~123'],
    'photo carousel' => [ContentType::TikTokPhoto, 'p_pub_url~123'],
])->with(['three dots' => '...', 'unicode ellipsis' => '…']);

test('a trypost target whose id the network already confirmed is never relinked by text', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $tryPost = sentByTryPost($account, 'media-0', 'Same caption', now()->subHour()->toImmutable());
    externalPublication($account, ['remote_id' => 'media-0', 'post_id' => $tryPost->id, 'origin' => PublicationOrigin::TryPost]);
    externalPublication($account, ['remote_id' => 'media-2', 'excerpt' => 'Same caption', 'provider_published_at' => now()->subHour()]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->count())->toBe(1)
        ->and($tryPost->fresh()->platform_post_id)->toBe('media-0');
});

test('a tiktok post whose video id TikTok already reported is never moved to a native video with the same caption', function (): void {
    $account = SocialAccount::factory()->tiktok()->create();
    $tryPost = sentByTryPost($account, '7300000000000000001', 'Same caption', now()->subHour()->toImmutable());
    externalPublication($account, [
        'remote_id' => '7300000000000000001',
        'post_id' => $tryPost->id,
        'origin' => PublicationOrigin::TryPost,
        'provider_synced_at' => null,
    ]);
    externalPublication($account, [
        'remote_id' => '7300000000000000002',
        'excerpt' => 'Same caption',
        'content_type' => PublicationContentType::Video,
        'provider_published_at' => now()->subHour(),
    ]);

    ImportExternalPosts::execute($account);

    expect($tryPost->fresh()->platform_post_id)->toBe('7300000000000000001')
        ->and(Post::query()->imported()->sole()->platform_post_id)->toBe('7300000000000000002');
});

test('two trypost posts matching the same publication link neither and import nothing this run', function (): void {
    Log::spy();
    $account = SocialAccount::factory()->instagram()->create();
    $first = sentByTryPost($account, 'container-1', 'Same caption', now()->subHour()->toImmutable());
    $second = sentByTryPost($account, 'container-2', 'Same caption', now()->subMinutes(50)->toImmutable());
    $publication = externalPublication($account, ['remote_id' => 'media-1', 'excerpt' => 'Same caption', 'provider_published_at' => now()->subMinutes(55)]);

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and(Post::query()->imported()->count())->toBe(0)
        ->and($publication->fresh()->post_id)->toBeNull()
        ->and($first->fresh()->platform_post_id)->toBe('container-1')
        ->and($second->fresh()->platform_post_id)->toBe('container-2');
    Log::shouldHaveReceived('warning')->once();
});

test('a tiktok discovery matching both a photo and video waits instead of claiming either', function (): void {
    Log::spy();
    $account = SocialAccount::factory()->tiktok()->create();
    $photo = sentByTryPost($account, 'p_pub_url~123', 'Same caption', now()->subHour()->toImmutable(), ContentType::TikTokPhoto);
    $video = sentByTryPost($account, 'v_pub_url~123', 'Same caption', now()->subHour()->toImmutable(), ContentType::TikTokVideo);
    $publication = externalPublication($account, [
        'remote_id' => '7694308097568836885',
        'excerpt' => 'Same caption',
        'content_type' => PublicationContentType::Video,
        'provider_published_at' => now()->subHour(),
    ]);

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and(Post::query()->imported()->count())->toBe(0)
        ->and($publication->fresh()->post_id)->toBeNull()
        ->and($photo->fresh()->platform_post_id)->toBe('p_pub_url~123')
        ->and($video->fresh()->platform_post_id)->toBe('v_pub_url~123');
    Log::shouldHaveReceived('warning')->once();
});

test('a trypost post outside the match window is not linked by text', function (): void {
    config()->set('trypost.external_posts.match_window_minutes', 120);
    $account = SocialAccount::factory()->instagram()->create();
    $tryPost = sentByTryPost($account, 'container-1', 'Same caption', now()->subHours(5)->toImmutable());
    externalPublication($account, ['remote_id' => 'media-1', 'excerpt' => 'Same caption', 'provider_published_at' => now()->subHours(2)->subMinute()]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->count())->toBe(1)
        ->and($tryPost->fresh()->platform_post_id)->toBe('container-1');
});

test('a trypost post with different text is not linked', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $tryPost = sentByTryPost($account, 'container-1', 'Our caption', now()->subHour()->toImmutable());
    externalPublication($account, ['remote_id' => 'media-1', 'excerpt' => 'Another caption', 'provider_published_at' => now()->subHour()]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->count())->toBe(1)
        ->and($tryPost->fresh()->platform_post_id)->toBe('container-1');
});

test('a caption-less trypost story is never taken over by a caption-less native feed post', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $story = sentByTryPost($account, 'story-container', '', now()->subHour()->toImmutable(), ContentType::InstagramStory);
    externalPublication($account, ['remote_id' => 'feed-1', 'excerpt' => null, 'content_type' => PublicationContentType::Image, 'provider_published_at' => now()->subHour()]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->count())->toBe(1)
        ->and($story->fresh()->platform_post_id)->toBe('story-container');
});

test('captionless instagram discoveries wait without claiming an unresolved post', function (?string $excerpt): void {
    $account = SocialAccount::factory()->instagram()->create();
    $tryPost = sentByTryPost($account, 'container-1', '', now()->subHour()->toImmutable());
    $publication = externalPublication($account, ['remote_id' => 'media-1', 'excerpt' => $excerpt, 'provider_published_at' => now()->subHour()]);

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and(ImportExternalPosts::execute($account))->toBe([])
        ->and(Post::query()->imported()->count())->toBe(0)
        ->and($publication->refresh()->post_id)->toBeNull()
        ->and($publication->post_dismissed_at)->toBeNull()
        ->and($tryPost->fresh()->platform_post_id)->toBe('container-1');
})->with([null, '', '   ', "\u{00A0}"]);

test('a captionless discovery imports once the other instagram post has a confirmed identity', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $original = sentByTryPost($account, 'media-ours', '', now()->subHour()->toImmutable());
    $tracked = externalPublication($account, [
        'remote_id' => 'media-ours',
        'post_id' => $original->id,
        'origin' => PublicationOrigin::TryPost,
        'provider_synced_at' => null,
    ]);
    $native = externalPublication($account, ['remote_id' => 'media-native', 'excerpt' => null, 'provider_published_at' => now()->subHour()]);

    expect(ImportExternalPosts::execute($account))->toBe([]);

    $tracked->update(['provider_synced_at' => now()]);

    expect(ImportExternalPosts::execute($account))->toHaveCount(1)
        ->and(Post::query()->imported()->count())->toBe(1)
        ->and($native->fresh()->post_id)->not->toBe($original->id)
        ->and($original->fresh()->platform_post_id)->toBe('media-ours');
});

test('captionless instagram deferral stays within the channel and time window', function (string $difference): void {
    $account = SocialAccount::factory()->instagram()->create();
    $originalAccount = $difference === 'channel'
        ? SocialAccount::factory()->instagram()->create(['workspace_id' => $account->workspace_id])
        : $account;
    sentByTryPost($originalAccount, 'container-1', '', now()->subHour()->toImmutable());
    externalPublication($account, [
        'remote_id' => 'media-1',
        'excerpt' => null,
        'provider_published_at' => $difference === 'time' ? now()->subHours(4) : now()->subHour(),
    ]);

    expect(ImportExternalPosts::execute($account))->toHaveCount(1)
        ->and(Post::query()->imported()->count())->toBe(1);
})->with(['channel', 'time']);

test('a captionless instagram discovery still links by its exact public id', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $original = sentByTryPost($account, 'media-1', '', now()->subHour()->toImmutable());
    $publication = externalPublication($account, ['remote_id' => 'media-1', 'excerpt' => null, 'provider_published_at' => now()->subHour()]);

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and(Post::query()->imported()->count())->toBe(0)
        ->and($publication->fresh()->post_id)->toBe($original->id);
});

test('instagram discoveries wait for an in-flight publication without claiming its id', function (PublishStatus $status, string $caption): void {
    $account = SocialAccount::factory()->instagram()->create();
    $target = sentByTryPost($account, 'container-1', $caption, now()->toImmutable());
    $target->forceFill([
        'status' => PostStatus::Publishing,
        'publish_status' => $status,
        'publication_updated_at' => now(),
        'platform_post_id' => null,
        'published_at' => null,
        'error_context' => $status === PublishStatus::Retrying
            ? ['instagram_workflow' => ['stage' => 'final_container', 'container_id' => 'container-1']]
            : null,
    ])->save();
    $publication = externalPublication($account, ['remote_id' => 'media-1', 'excerpt' => $caption, 'provider_published_at' => now()]);

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and($publication->refresh()->post_id)->toBeNull()
        ->and($target->refresh()->platform_post_id)->toBeNull()
        ->and($target->publish_status)->toBe($status);

    $target->forceFill(['status' => PostStatus::Failed, 'publish_status' => PublishStatus::Failed])->save();

    expect(ImportExternalPosts::execute($account))->toHaveCount(1)
        ->and($publication->refresh()->post_id)->not->toBe($target->id);
})->with([PublishStatus::Publishing, PublishStatus::Retrying])->with(['', 'Our caption']);

test('an unrelated pending instagram target does not hold a native import', function (string $difference): void {
    $account = SocialAccount::factory()->instagram()->create();
    $targetAccount = $difference === 'channel'
        ? SocialAccount::factory()->instagram()->create(['workspace_id' => $account->workspace_id])
        : $account;
    $target = sentByTryPost($targetAccount, 'container-1', '', now()->toImmutable());
    $target->forceFill([
        'status' => $difference === 'draft' ? PostStatus::Draft : PostStatus::Publishing,
        'publish_status' => $difference === 'draft' ? PublishStatus::Pending : PublishStatus::Retrying,
        'publication_updated_at' => now(),
        'content_type' => $difference === 'type' ? ContentType::InstagramStory : ContentType::InstagramFeed,
        'platform_post_id' => null,
        'published_at' => null,
        'error_context' => $difference === 'no container' ? null : ['instagram_workflow' => ['container_id' => 'container-1']],
    ])->save();
    externalPublication($account, [
        'remote_id' => 'media-1',
        'excerpt' => null,
        'provider_published_at' => $difference === 'time' ? now()->subHours(4) : now(),
    ]);

    expect(ImportExternalPosts::execute($account))->toHaveCount(1)
        ->and($target->fresh()->platform_post_id)->toBeNull();
})->with(['channel', 'time', 'type', 'draft', 'no container']);

test('a trypost story is not taken over by a native feed post with the same caption', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $story = sentByTryPost($account, 'story-container', 'Same caption', now()->subHour()->toImmutable(), ContentType::InstagramStory);
    externalPublication($account, ['remote_id' => 'feed-1', 'excerpt' => 'Same caption', 'content_type' => PublicationContentType::Image, 'provider_published_at' => now()->subHour()]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->count())->toBe(1)
        ->and($story->fresh()->platform_post_id)->toBe('story-container');
});

test('an x post not yet reported is never taken over by a native duplicate', function (): void {
    $account = SocialAccount::factory()->x()->create();
    $tryPost = sentByTryPost($account, 'tweet-1', 'Same words on x', now()->subHour()->toImmutable());
    externalPublication($account, ['remote_id' => 'tweet-2', 'excerpt' => 'Same words on x', 'content_type' => PublicationContentType::Text, 'provider_published_at' => now()->subHour()]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->count())->toBe(1)
        ->and($tryPost->fresh()->platform_post_id)->toBe('tweet-1');
});

test('a native post whose text is only the start of a trypost caption is not a match', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $tryPost = sentByTryPost($account, 'container-1', '🔥 big launch today for everyone who waited', now()->subHour()->toImmutable());
    externalPublication($account, ['remote_id' => 'media-1', 'excerpt' => '🔥', 'provider_published_at' => now()->subHour()]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->count())->toBe(1)
        ->and($tryPost->fresh()->platform_post_id)->toBe('container-1');
});

test('a truncated network text shorter than twenty characters is not a match', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $tryPost = sentByTryPost($account, 'container-1', '🔥 big launch today for everyone who waited', now()->subHour()->toImmutable());
    externalPublication($account, ['remote_id' => 'media-1', 'excerpt' => '🔥 big launch…', 'provider_published_at' => now()->subHour()]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->count())->toBe(1)
        ->and($tryPost->fresh()->platform_post_id)->toBe('container-1');
});

test('an ambiguous match is logged once a day, not on every run', function (): void {
    Log::spy();
    $account = SocialAccount::factory()->instagram()->create();
    sentByTryPost($account, 'container-1', 'Same caption', now()->subHour()->toImmutable());
    sentByTryPost($account, 'container-2', 'Same caption', now()->subMinutes(50)->toImmutable());
    externalPublication($account, ['remote_id' => 'media-1', 'excerpt' => 'Same caption', 'provider_published_at' => now()->subMinutes(55)]);

    ImportExternalPosts::execute($account);
    ImportExternalPosts::execute($account);
    Log::shouldHaveReceived('warning')->once();

    $this->travel(25)->hours();
    ImportExternalPosts::execute($account);
    Log::shouldHaveReceived('warning')->twice();
});

test('merging into the provisional trypost row keeps the network text and publish time', function (): void {
    $account = SocialAccount::factory()->tiktok()->create();
    $tryPost = sentByTryPost($account, 'v_pub_url~9', 'A caption that is long enough to match', now()->subHour()->toImmutable());
    $provisional = externalPublication($account, [
        'remote_id' => 'v_pub_url~9',
        'post_id' => $tryPost->id,
        'origin' => PublicationOrigin::TryPost,
        'provider_synced_at' => null,
        'excerpt' => 'stale excerpt',
        'provider_published_at' => now()->subHour(),
    ]);
    externalPublication($account, [
        'remote_id' => '7300000000000000009',
        'excerpt' => 'A caption that is long enough to match',
        'content_type' => PublicationContentType::Video,
        'provider_published_at' => now()->subMinutes(40),
    ]);

    ImportExternalPosts::execute($account);

    expect($provisional->fresh()->remote_id)->toBe('7300000000000000009')
        ->and($provisional->fresh()->excerpt)->toBe('A caption that is long enough to match')
        ->and($provisional->fresh()->provider_published_at->toIso8601String())->toBe(now()->subMinutes(40)->toIso8601String());
});

test('a trypost feed video that instagram reports as a reel is linked', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $tryPost = sentByTryPost($account, 'container-1', 'Our feed video caption', now()->subHour()->toImmutable(), ContentType::InstagramFeed);
    $publication = externalPublication($account, ['remote_id' => 'reel-1', 'excerpt' => 'Our feed video caption', 'content_type' => PublicationContentType::Reel, 'provider_published_at' => now()->subHour()]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->count())->toBe(0)
        ->and($publication->fresh()->post_id)->toBe($tryPost->id)
        ->and($tryPost->fresh()->platform_post_id)->toBe('reel-1');
});

test('a trypost story is not taken over by a native reel with the same caption', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $story = sentByTryPost($account, 'story-container', 'Same caption', now()->subHour()->toImmutable(), ContentType::InstagramStory);
    externalPublication($account, ['remote_id' => 'reel-1', 'excerpt' => 'Same caption', 'content_type' => PublicationContentType::Reel, 'provider_published_at' => now()->subHour()]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->count())->toBe(1)
        ->and($story->fresh()->platform_post_id)->toBe('story-container');
});

test('our own thread replies are never imported as external posts', function (): void {
    $account = SocialAccount::factory()->mastodon()->create();
    $root = sentByTryPost($account, 'root-1', 'Root', now()->subDay()->toImmutable(), ContentType::MastodonPost);
    $root->update(['thread_reply_ids' => ['reply-1', 'reply-2']]);
    externalPublication($account, ['remote_id' => 'reply-1', 'excerpt' => 'Second', 'content_type' => PublicationContentType::Text]);
    externalPublication($account, ['remote_id' => 'other-1', 'excerpt' => 'Unrelated', 'content_type' => PublicationContentType::Text]);

    ImportExternalPosts::execute($account);

    expect(AnalyticsPublication::where('remote_id', 'reply-1')->value('post_id'))->toBeNull()
        ->and(Post::where('platform_post_id', 'reply-1')->exists())->toBeFalse()
        ->and(Post::where('platform_post_id', 'other-1')->exists())->toBeTrue();
});

test('the live part of a thread that failed midway is never imported as external posts', function (): void {
    $account = SocialAccount::factory()->bluesky()->create();
    Post::factory()->forAccount($account, ContentType::BlueskyPost)->failed()->create([
        'error_context' => ['category' => 'rate_limit', ThreadProgress::KEY => [
            ['hash' => 'h0', 'id' => 'root-1', 'uri' => 'at://did/app.bsky.feed.post/root-1', 'cid' => 'c1'],
            ['hash' => 'h1', 'id' => 'reply-1', 'uri' => 'at://did/app.bsky.feed.post/reply-1', 'cid' => 'c2'],
        ]],
    ]);
    externalPublication($account, ['remote_id' => 'root-1', 'excerpt' => 'Root', 'content_type' => PublicationContentType::Text]);
    externalPublication($account, ['remote_id' => 'reply-1', 'excerpt' => 'Second', 'content_type' => PublicationContentType::Text]);
    externalPublication($account, ['remote_id' => 'other-1', 'excerpt' => 'Unrelated', 'content_type' => PublicationContentType::Text]);

    ImportExternalPosts::execute($account);

    expect(Post::where('origin', Origin::Network)->count())->toBe(1)
        ->and(Post::where('platform_post_id', 'other-1')->exists())->toBeTrue()
        ->and(AnalyticsPublication::whereIn('remote_id', ['root-1', 'reply-1'])->whereNotNull('post_id')->exists())->toBeFalse();
});

test('captions that differ only after a less-than sign are not linked', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $tryPost = sentByTryPost($account, 'container-1', 'We <3 apples and pears', now()->subHour()->toImmutable());
    externalPublication($account, ['remote_id' => 'media-1', 'excerpt' => 'We <3 bananas', 'provider_published_at' => now()->subHour()]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->count())->toBe(1)
        ->and($tryPost->fresh()->platform_post_id)->toBe('container-1');
});

test('a caption with a less-than sign links to its own publication', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $tryPost = sentByTryPost($account, 'container-1', 'We <3 apples and pears', now()->subHour()->toImmutable());
    externalPublication($account, ['remote_id' => 'media-1', 'excerpt' => 'We <3 apples and pears', 'provider_published_at' => now()->subHour()]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->count())->toBe(0)
        ->and($tryPost->fresh()->platform_post_id)->toBe('media-1');
});

test('imports an x poll made on x as a poll', function (): void {
    $account = SocialAccount::factory()->create(['platform' => Platform::X]);
    externalPublication($account, [
        'remote_id' => 'x-poll-1',
        'excerpt' => 'Should we refund?',
        'content_type' => PublicationContentType::Poll,
        'provider_metadata' => ['poll' => [
            'options' => [['label' => '✅ Refund', 'votes' => 3], ['label' => '❌ No refund', 'votes' => 1]],
            'voting_status' => 'open',
            'end_datetime' => now()->addHour()->toIso8601ZuluString(),
            'duration_minutes' => 1440,
        ]],
    ]);
    externalPublication($account, ['remote_id' => 'x-plain-1', 'excerpt' => 'Plain', 'content_type' => PublicationContentType::Text]);

    ImportExternalPosts::execute($account);

    $poll = Post::query()->imported()->where('platform_post_id', 'x-poll-1')->sole();
    $plain = Post::query()->imported()->where('platform_post_id', 'x-plain-1')->sole();

    expect($poll->content_type)->toBe(ContentType::XPoll)
        ->and($poll->meta)->toEqual(['poll' => ['options' => ['✅ Refund', '❌ No refund'], 'duration_minutes' => 1440]])
        ->and($plain->content_type)->toBe(ContentType::XPost)
        ->and($plain->meta)->toBe([]);
});

test('an imported x poll without a length gets the default one', function (): void {
    $account = SocialAccount::factory()->create(['platform' => Platform::X]);
    externalPublication($account, [
        'remote_id' => 'x-poll-3',
        'excerpt' => 'Tabs or spaces?',
        'content_type' => PublicationContentType::Poll,
        'provider_metadata' => ['poll' => [
            'options' => [['label' => 'Tabs', 'votes' => 0], ['label' => 'Spaces', 'votes' => 0]],
            'voting_status' => 'open',
            'end_datetime' => null,
            'duration_minutes' => null,
        ]],
    ]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->where('platform_post_id', 'x-poll-3')->sole()->meta)
        ->toEqual(['poll' => ['options' => ['Tabs', 'Spaces'], 'duration_minutes' => XPoll::DEFAULT_DURATION]]);
});

test('imports a mastodon poll with its length from publishing to its end', function (): void {
    $account = SocialAccount::factory()->mastodon()->create();
    $publishedAt = now()->subHours(3)->startOfMinute();
    externalPublication($account, [
        'remote_id' => 'mastodon-poll-1',
        'excerpt' => 'Tabs or spaces?',
        'content_type' => PublicationContentType::Poll,
        'provider_published_at' => $publishedAt,
        'provider_metadata' => ['poll' => [
            'options' => [['label' => 'Tabs', 'votes' => 2], ['label' => 'Spaces', 'votes' => 5]],
            'voting_status' => 'open',
            'end_datetime' => $publishedAt->addDays(2)->toIso8601ZuluString(),
            'duration_minutes' => null,
            'multiple' => true,
        ]],
    ]);

    ImportExternalPosts::execute($account);

    $poll = Post::query()->imported()->where('platform_post_id', 'mastodon-poll-1')->sole();

    expect($poll->content_type)->toBe(ContentType::MastodonPoll)
        ->and($poll->meta)->toEqual(['poll' => ['options' => ['Tabs', 'Spaces'], 'duration_minutes' => 2880, 'multiple' => true]]);
});

test('an imported mastodon post keeps the visibility it has on mastodon', function (string $visibility, array $meta): void {
    $account = SocialAccount::factory()->mastodon()->create();
    externalPublication($account, [
        'remote_id' => "mastodon-{$visibility}",
        'excerpt' => 'Hello',
        'provider_metadata' => ['visibility' => $visibility],
    ]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->where('platform_post_id', "mastodon-{$visibility}")->sole()->meta)->toEqual($meta);
})->with([
    'public' => ['public', ['visibility' => 'public']],
    'unlisted' => ['unlisted', ['visibility' => 'unlisted']],
    'private' => ['private', ['visibility' => 'private']],
    'direct' => ['direct', []],
    'unknown' => ['', []],
]);

test('an imported mastodon poll keeps its visibility next to its poll', function (): void {
    $account = SocialAccount::factory()->mastodon()->create();
    externalPublication($account, [
        'remote_id' => 'mastodon-private-poll',
        'excerpt' => 'Tabs or spaces?',
        'content_type' => PublicationContentType::Poll,
        'provider_metadata' => ['visibility' => 'private', 'poll' => [
            'options' => [['label' => 'Tabs', 'votes' => 2], ['label' => 'Spaces', 'votes' => 5]],
            'voting_status' => 'open',
            'end_datetime' => now()->addDay()->toIso8601ZuluString(),
            'duration_minutes' => null,
        ]],
    ]);

    ImportExternalPosts::execute($account);

    expect(Post::query()->imported()->where('platform_post_id', 'mastodon-private-poll')->sole()->meta)
        ->toHaveKey('visibility', 'private')
        ->toHaveKey('poll');
});

test('a poll found before its choices were read is imported as a plain post', function (string $platform, ContentType $expected, array $meta): void {
    $account = SocialAccount::factory()->{$platform}()->create();
    externalPublication($account, [
        'remote_id' => 'poll-old',
        'excerpt' => 'Tabs or spaces?',
        'content_type' => PublicationContentType::Poll,
        'provider_metadata' => ['visibility' => 'public'],
    ]);

    ImportExternalPosts::execute($account);

    $post = Post::query()->imported()->where('platform_post_id', 'poll-old')->sole();

    expect($post->content_type)->toBe($expected)
        ->and($post->meta)->toBe($meta);
})->with([
    'x' => ['x', ContentType::XPost, []],
    'mastodon' => ['mastodon', ContentType::MastodonPost, ['visibility' => 'public']],
    'threads' => ['threads', ContentType::ThreadsPost, []],
]);

test('imports a threads poll with its choices', function (): void {
    $account = SocialAccount::factory()->threads()->create();
    externalPublication($account, [
        'remote_id' => 'threads-poll-1',
        'excerpt' => 'Tabs or spaces?',
        'content_type' => PublicationContentType::Poll,
        'provider_metadata' => ['poll' => [
            'options' => [['label' => 'Tabs', 'votes' => 2], ['label' => 'Spaces', 'votes' => 5]],
            'voting_status' => 'closed',
            'end_datetime' => now()->subDay()->toIso8601ZuluString(),
            'duration_minutes' => null,
        ]],
    ]);

    ImportExternalPosts::execute($account);

    $poll = Post::query()->imported()->where('platform_post_id', 'threads-poll-1')->sole();

    expect($poll->content_type)->toBe(ContentType::ThreadsPoll)
        ->and($poll->meta)->toEqual(['poll' => ['options' => ['Tabs', 'Spaces']]]);
});

test('a poll published through trypost is linked, not imported again', function (string $platform, ContentType $type): void {
    $account = SocialAccount::factory()->{$platform}()->create();
    $tryPost = Post::factory()->forAccount($account, $type)->published()->create(['platform_post_id' => 'poll-2']);
    $publication = externalPublication($account, [
        'remote_id' => 'poll-2',
        'content_type' => PublicationContentType::Poll,
        'provider_metadata' => ['poll' => ['options' => [['label' => 'Yes', 'votes' => 3], ['label' => 'No', 'votes' => 1]], 'voting_status' => 'open', 'duration_minutes' => 1440]],
    ]);
    $count = Post::query()->count();

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and(Post::query()->count())->toBe($count)
        ->and(Post::query()->where('content_type', $type)->sole()->id)->toBe($tryPost->id)
        ->and($publication->fresh()->post_id)->toBe($tryPost->id);
})->with([
    'x' => ['x', ContentType::XPoll],
    'mastodon' => ['mastodon', ContentType::MastodonPoll],
    'threads' => ['threads', ContentType::ThreadsPoll],
]);

test('a sent post that claims its publication by text takes the comment conversation stored under the real media id', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $tryPost = sentByTryPost($account, 'container-1', 'Same caption', now()->subHour()->toImmutable());
    externalPublication($account, ['remote_id' => 'media-1', 'excerpt' => 'Same caption', 'provider_published_at' => now()->subHour()]);
    $conversation = InboxConversation::factory()->create([
        'social_account_id' => $account->id,
        'workspace_id' => $account->workspace_id,
        'kind' => ConversationKind::Comment,
        'platform_conversation_id' => 'media-1',
        'platform_conversation_hash' => PlatformIdHash::hash('media-1'),
    ]);

    ImportExternalPosts::execute($account);

    expect($tryPost->fresh()->platform_post_id)->toBe('media-1')
        ->and($conversation->fresh()->post_id)->toBe($tryPost->id);
});
