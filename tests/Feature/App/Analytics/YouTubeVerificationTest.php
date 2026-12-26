<?php

declare(strict_types=1);

use App\Actions\Analytics\RefreshYouTubeChannelIdentity;
use App\Enums\Analytics\PublicationAvailability;
use App\Enums\Analytics\PublicationOrigin;
use App\Enums\Post\PublishStatus;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Jobs\Analytics\CollectPublicationMetrics;
use App\Jobs\Analytics\VerifyYouTubeChannel;
use App\Jobs\Post\ImportExternalPostMedia;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsPublicationDailySnapshot;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Workspace;
use App\Support\Analytics\YouTubeDataLifetime;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['trypost.self_hosted' => true]);
    Bus::fake([CollectPublicationMetrics::class, VerifyYouTubeChannel::class, ImportExternalPostMedia::class]);
    Storage::fake();
    fakePublicDns();
});

const YOUTUBE_AVATAR_URL = 'https://yt3.ggpht.com/new-avatar';

/** @return array<string, mixed> */
function youtubeChannelRow(): array
{
    return [
        'id' => 'UC-channel',
        'snippet' => [
            'title' => 'Renamed channel',
            'customUrl' => '@renamed',
            'thumbnails' => ['default' => ['url' => YOUTUBE_AVATAR_URL]],
        ],
    ];
}

/** @return array<string, mixed> */
function fakeYouTubeChannel(): array
{
    return [
        config('trypost.platforms.youtube.data_api').'/channels*' => Http::response(['items' => [youtubeChannelRow()]]),
        YOUTUBE_AVATAR_URL => Http::response('new-image', 200, ['Content-Type' => 'image/jpeg']),
    ];
}

function verifiedYouTubeChannel(array $attributes = []): SocialAccount
{
    return SocialAccount::factory()->youtube()->create([
        'platform_user_id' => 'UC-channel',
        'status' => Status::Connected,
        ...$attributes,
    ]);
}

function storedVideo(SocialAccount $channel, string $videoId, array $attributes = []): AnalyticsPublication
{
    return AnalyticsPublication::factory()->create([
        'workspace_id' => $channel->workspace_id,
        'social_account_id' => $channel->id,
        'social_account_key' => $channel->id,
        'platform' => Platform::YouTube,
        'network' => Platform::YouTube->network(),
        'platform_user_id' => $channel->platform_user_id,
        'remote_id' => $videoId,
        'provider_published_at' => now()->subDays(200),
        'last_seen_at' => now()->subDays(30),
        'excerpt' => 'Old description',
        ...$attributes,
    ]);
}

/**
 * @return array<string, mixed>
 */
function youtubeVideoRow(string $videoId, string $description = 'New description'): array
{
    return [
        'id' => $videoId,
        'snippet' => [
            'publishedAt' => now()->subDays(200)->toIso8601String(),
            'title' => 'New title',
            'description' => $description,
            'thumbnails' => ['high' => ['url' => "https://i.ytimg.com/vi/{$videoId}/new.jpg"]],
        ],
        'contentDetails' => ['duration' => 'PT1M'],
        'statistics' => ['viewCount' => '100', 'likeCount' => '7', 'commentCount' => '2'],
    ];
}

/**
 * @param  list<string>  $missing
 */
function fakeYouTubeVideos(array $missing = [], array $missingFromBatchOnly = []): void
{
    Http::fake([...fakeYouTubeChannel(), config('trypost.platforms.youtube.data_api').'/videos*' => function (Request $request) use ($missing, $missingFromBatchOnly) {
        $ids = Str::of((string) data_get($request->data(), 'id'))->explode(',')->filter()->values();
        $alone = $ids->count() === 1;

        return Http::response(['items' => $ids
            ->reject(fn (string $id): bool => in_array($id, $missing, true))
            ->reject(fn (string $id): bool => ! $alone && in_array($id, $missingFromBatchOnly, true))
            ->map(fn (string $id): array => youtubeVideoRow($id))
            ->values()
            ->all()]);
    }]);
}

function verifyChannel(SocialAccount $channel): void
{
    app()->call([new VerifyYouTubeChannel($channel->id), 'handle']);
}

test('a youtube channel never verified, or whose stored data expires within 9 days, is queued for verification', function (): void {
    $this->freezeTime();
    $never = verifiedYouTubeChannel();
    $due = verifiedYouTubeChannel(['stored_data_expires_at' => now()->addDays(VerifyYouTubeChannel::VERIFY_DAYS_BEFORE_EXPIRY)]);

    $this->artisan('analytics:verify-youtube-data')->assertSuccessful();

    Bus::assertDispatched(VerifyYouTubeChannel::class, fn (VerifyYouTubeChannel $job): bool => $job->socialAccountId === $never->id);
    Bus::assertDispatched(VerifyYouTubeChannel::class, fn (VerifyYouTubeChannel $job): bool => $job->socialAccountId === $due->id);
});

test('a youtube channel whose stored data expires in 10 days, disconnected, or of an account without app access is not queued', function (): void {
    $recent = verifiedYouTubeChannel(['stored_data_expires_at' => now()->addDays(10)]);
    $disconnected = verifiedYouTubeChannel(['status' => Status::Disconnected]);
    $instagram = SocialAccount::factory()->create(['platform' => Platform::Instagram]);

    $this->artisan('analytics:verify-youtube-data')->assertSuccessful();

    config(['trypost.self_hosted' => false]);
    $lapsed = verifiedYouTubeChannel(['workspace_id' => Workspace::factory()->create()->id]);
    $this->artisan('analytics:verify-youtube-data')->assertSuccessful();

    foreach ([$recent, $disconnected, $instagram, $lapsed] as $channel) {
        Bus::assertNotDispatched(VerifyYouTubeChannel::class, fn (VerifyYouTubeChannel $job): bool => $job->socialAccountId === $channel->id);
    }
});

test('a verification queued before its channel was disconnected or its account lost app access reads nothing', function (string $change): void {
    Http::fake();
    $channel = verifiedYouTubeChannel(['workspace_id' => Workspace::factory()->create()->id]);
    storedVideo($channel, 'video-1');

    match ($change) {
        'disconnected' => $channel->update(['status' => Status::Disconnected]),
        'lost app access' => config(['trypost.self_hosted' => false]),
    };
    verifyChannel($channel);

    Http::assertNotSent(fn (Request $request): bool => Str::startsWith($request->url(), config('trypost.platforms.youtube.data_api').'/videos'));
    expect($channel->fresh()->stored_data_expires_at)->toBeNull();
})->with(['disconnected', 'lost app access']);

test('a youtube channel is verified once at a time, however many times it is queued', function (): void {
    $channel = verifiedYouTubeChannel();

    VerifyYouTubeChannel::dispatch($channel->id);
    VerifyYouTubeChannel::dispatch($channel->id);

    Bus::assertDispatchedTimes(VerifyYouTubeChannel::class, 1);
    Bus::assertDispatched(VerifyYouTubeChannel::class, fn (VerifyYouTubeChannel $job): bool => $job->queue === 'analytics');
});

test('a full verification renews the deadline without moving the channel updated at', function (): void {
    fakeYouTubeVideos();
    $channel = verifiedYouTubeChannel();
    storedVideo($channel, 'video-1');
    $updatedAt = $channel->fresh()->updated_at;
    $this->travel(1)->minutes();

    verifyChannel($channel);

    $channel->refresh();
    expect($channel->stored_data_expires_at->isSameDay(now()->addDays(YouTubeDataLifetime::DAYS)))->toBeTrue()
        ->and($channel->updated_at->equalTo($updatedAt))->toBeTrue();
});

test('verification refreshes the title, description and thumbnail of an old video and the text of its imported post', function (): void {
    fakeYouTubeVideos();
    $channel = verifiedYouTubeChannel();
    $imported = Post::factory()->forAccount($channel)->imported()->create(['content' => 'Old description', 'platform_post_id' => 'video-1']);
    $updatedAt = $imported->fresh()->updated_at;
    $publication = storedVideo($channel, 'video-1', ['post_id' => $imported->id, 'preview_metadata' => ['thumbnail_url' => 'https://i.ytimg.com/vi/video-1/old.jpg']]);
    $this->travel(1)->minutes();

    verifyChannel($channel);

    $publication->refresh();
    expect($publication->excerpt)->toBe('New description')
        ->and(data_get($publication->preview_metadata, 'thumbnail_url'))->toBe('https://i.ytimg.com/vi/video-1/new.jpg')
        ->and($imported->fresh()->content)->toBe('New description')
        ->and($imported->fresh()->updated_at->equalTo($updatedAt))->toBeTrue();
});

test('verification drops the copied cover of an imported post and imports the current one', function (): void {
    fakeYouTubeVideos();
    $channel = verifiedYouTubeChannel();
    $imported = Post::factory()->forAccount($channel)->imported()->create(['platform_post_id' => 'video-1']);
    $cover = Media::factory()->ownedByPost($imported)->create();
    $imported->forceFill(['media' => [['id' => $cover->id]]])->saveQuietly();
    storedVideo($channel, 'video-1', ['post_id' => $imported->id]);

    verifyChannel($channel);

    $this->assertModelMissing($cover);
    expect($imported->fresh()->media)->toBe([]);
    Bus::assertDispatched(ImportExternalPostMedia::class, fn (ImportExternalPostMedia $job): bool => $job->postId === $imported->id);
});

test('verification never rewrites the text of a post written in TryPost', function (): void {
    fakeYouTubeVideos();
    $channel = verifiedYouTubeChannel();
    $written = Post::factory()->forAccount($channel)->published()->create(['content' => 'Written in TryPost', 'platform_post_id' => 'video-1']);
    storedVideo($channel, 'video-1', ['post_id' => $written->id, 'origin' => PublicationOrigin::TryPost]);

    verifyChannel($channel);

    expect($written->fresh()->content)->toBe('Written in TryPost');
});

test('verification reads 120 videos in 3 requests without queueing metrics reads', function (): void {
    fakeYouTubeVideos();
    $channel = verifiedYouTubeChannel();
    collect(range(1, 120))->each(fn (int $number) => storedVideo($channel, "video-{$number}"));

    verifyChannel($channel);

    expect(Http::recorded(fn (Request $request): bool => Str::contains($request->url(), '/youtube/v3/videos')))->toHaveCount(3)
        ->and(Http::recorded(fn (Request $request): bool => Str::contains($request->url(), '/youtube/v3/channels?part=snippet')))->toHaveCount(1);
    Bus::assertNotDispatched(CollectPublicationMetrics::class);
});

test('a video marked deleted that youtube returns again is restored with its post', function (): void {
    fakeYouTubeVideos();
    $channel = verifiedYouTubeChannel();
    $written = Post::factory()->forAccount($channel)->published()->create(['platform_post_id' => 'video-1']);
    $written->markPublicationDeleted();
    $video = storedVideo($channel, 'video-1', ['post_id' => $written->id, 'origin' => PublicationOrigin::TryPost, 'availability' => PublicationAvailability::Deleted]);

    verifyChannel($channel);

    expect($video->fresh()->availability)->toBe(PublicationAvailability::Available)
        ->and($written->fresh()->publish_status)->toBe(PublishStatus::Published);
});

test('a channel without the post history permission is left to expire', function (): void {
    gateFeature(Platform::YouTube, GatedFeature::PostHistory, ['https://www.googleapis.com/auth/youtube.readonly-test']);
    Http::fake();
    $channel = verifiedYouTubeChannel(['scopes' => ['https://www.googleapis.com/auth/youtube.upload']]);
    storedVideo($channel, 'video-1');

    verifyChannel($channel);

    Http::assertNothingSent();
    expect($channel->fresh()->stored_data_expires_at)->toBeNull();
});

test('a video youtube no longer returns, read again alone, loses its stored data', function (): void {
    fakeYouTubeVideos(missing: ['video-gone']);
    $channel = verifiedYouTubeChannel();
    storedVideo($channel, 'video-kept');
    $gone = storedVideo($channel, 'video-gone');
    $snapshot = AnalyticsPublicationDailySnapshot::factory()->create(['publication_id' => $gone->id]);

    verifyChannel($channel);

    $this->assertDatabaseMissing('analytics_publications', ['id' => $gone->id]);
    $this->assertDatabaseMissing('analytics_publication_daily_snapshots', ['id' => $snapshot->id]);
    expect(Http::recorded(fn (Request $request): bool => Str::contains($request->url(), '/youtube/v3/videos')))->toHaveCount(2)
        ->and(Http::recorded(fn (Request $request): bool => Str::contains($request->url(), '/youtube/v3/channels?part=snippet')))->toHaveCount(1);
});

test('verifying a channel leaves the same youtube channel connected in another workspace untouched', function (): void {
    fakeYouTubeVideos(missing: ['video-gone']);
    $channel = verifiedYouTubeChannel();
    storedVideo($channel, 'video-gone');
    $expiresAt = now()->addDays(4)->startOfSecond();
    $other = verifiedYouTubeChannel(['workspace_id' => Workspace::factory()->create()->id, 'stored_data_expires_at' => $expiresAt]);
    $otherGone = storedVideo($other, 'video-gone');
    $otherKept = storedVideo($other, 'video-kept');

    verifyChannel($channel);

    $this->assertDatabaseHas('analytics_publications', ['id' => $otherGone->id]);
    $this->assertDatabaseHas('analytics_publications', ['id' => $otherKept->id, 'excerpt' => 'Old description']);
    expect($other->fresh()->stored_data_expires_at->equalTo($expiresAt))->toBeTrue();
});

test('a missing video of a post written in TryPost marks the post deleted on the network, and an imported one is deleted', function (): void {
    fakeYouTubeVideos(missing: ['video-written', 'video-imported']);
    $channel = verifiedYouTubeChannel();
    $written = Post::factory()->forAccount($channel)->published()->create(['platform_post_id' => 'video-written']);
    $imported = Post::factory()->forAccount($channel)->imported()->create(['platform_post_id' => 'video-imported']);
    storedVideo($channel, 'video-written', ['post_id' => $written->id, 'origin' => PublicationOrigin::TryPost]);
    storedVideo($channel, 'video-imported', ['post_id' => $imported->id]);

    verifyChannel($channel);

    expect($written->fresh()->publish_status)->toBe(PublishStatus::Deleted);
    $this->assertDatabaseMissing('posts', ['id' => $imported->id]);
});

test('a video left out of a batch but returned when read alone is kept', function (): void {
    fakeYouTubeVideos(missingFromBatchOnly: ['video-flaky']);
    $channel = verifiedYouTubeChannel();
    storedVideo($channel, 'video-other');
    $flaky = storedVideo($channel, 'video-flaky');

    verifyChannel($channel);

    $this->assertDatabaseHas('analytics_publications', ['id' => $flaky->id]);
});

test('a video a sync saw after the read started is kept', function (): void {
    Http::fake([...fakeYouTubeChannel(), config('trypost.platforms.youtube.data_api').'/videos*' => function () {
        AnalyticsPublication::query()->where('remote_id', 'video-seen')->update(['last_seen_at' => now()->addSecond()]);

        return Http::response(['items' => []]);
    }]);
    $channel = verifiedYouTubeChannel();
    $seen = storedVideo($channel, 'video-seen');

    verifyChannel($channel);

    $this->assertDatabaseHas('analytics_publications', ['id' => $seen->id]);
});

test('verification gives the channel the full data lifetime again when every request succeeded', function (): void {
    fakeYouTubeVideos();
    $channel = verifiedYouTubeChannel(['stored_data_expires_at' => now()->addDays(4)]);
    storedVideo($channel, 'video-1');

    verifyChannel($channel);

    expect($channel->fresh()->stored_data_expires_at->isSameDay(now()->addDays(YouTubeDataLifetime::DAYS)))->toBeTrue();
});

test('verification refreshes the name, handle and avatar of the channel and of its posts', function (): void {
    fakeYouTubeVideos();
    Storage::put('social-accounts/old.jpg', 'old-image');
    Storage::put('social-accounts/older.jpg', 'older-image');
    $channel = verifiedYouTubeChannel(['display_name' => 'Old name', 'username' => 'old', 'avatar_url' => 'social-accounts/old.jpg']);
    $post = Post::factory()->forAccount($channel)->published()->create(['platform_name' => 'Old name', 'platform_username' => 'old', 'platform_avatar' => 'social-accounts/older.jpg']);

    verifyChannel($channel);

    $channel->refresh();
    $avatar = $channel->getRawOriginal('avatar_url');
    expect($channel->display_name)->toBe('Renamed channel')
        ->and($channel->username)->toBe('renamed')
        ->and(Storage::get($avatar))->toBe('new-image')
        ->and($post->fresh()->only('platform_name', 'platform_username', 'platform_avatar'))->toBe(['platform_name' => 'Renamed channel', 'platform_username' => 'renamed', 'platform_avatar' => $avatar]);
    Storage::assertMissing('social-accounts/old.jpg');
    Storage::assertMissing('social-accounts/older.jpg');
});

test('the downloaded avatar is deleted when the identity refresh fails because the channel was disconnected meanwhile', function (): void {
    Http::fake(fakeYouTubeChannel());
    $channel = verifiedYouTubeChannel();
    SocialAccount::query()->whereKey($channel->id)->delete();

    expect(fn () => RefreshYouTubeChannelIdentity::from($channel, youtubeChannelRow()))->toThrow(ModelNotFoundException::class);

    expect(Storage::allFiles())->toBe([]);
});

test('a channel read or an avatar download that fails keeps the deadline and the stored identity', function (string $failure): void {
    $channelUrl = config('trypost.platforms.youtube.data_api').'/channels*';
    Http::fake([
        $channelUrl => match ($failure) {
            'channel read' => Http::response(['error' => ['code' => 500]], 500),
            'no channel' => Http::response(['items' => []]),
            'avatar download' => Http::response(['items' => [youtubeChannelRow()]]),
        },
        YOUTUBE_AVATAR_URL => Http::response('', 404),
        config('trypost.platforms.youtube.data_api').'/videos*' => Http::response(['items' => [youtubeVideoRow('video-1')]]),
    ]);
    $expiresAt = now()->addDays(4)->startOfSecond();
    $channel = verifiedYouTubeChannel(['stored_data_expires_at' => $expiresAt, 'display_name' => 'Old name']);
    storedVideo($channel, 'video-1');

    rescue(fn () => verifyChannel($channel), report: false);

    $channel->refresh();
    expect($channel->stored_data_expires_at->equalTo($expiresAt))->toBeTrue()
        ->and($channel->display_name)->toBe('Old name');
})->with(['channel read', 'no channel', 'avatar download']);

test('a failed youtube answer moves nothing and deletes nothing', function (int $status): void {
    Http::fake([...fakeYouTubeChannel(), config('trypost.platforms.youtube.data_api').'/videos*' => Http::response(['error' => ['code' => $status]], $status)]);
    $expiresAt = now()->addDays(4)->startOfSecond();
    $channel = verifiedYouTubeChannel(['stored_data_expires_at' => $expiresAt]);
    $video = storedVideo($channel, 'video-1');

    rescue(fn () => verifyChannel($channel), report: false);

    $channel->refresh();
    expect($channel->stored_data_expires_at->equalTo($expiresAt))->toBeTrue();
    $this->assertDatabaseHas('analytics_publications', ['id' => $video->id, 'excerpt' => 'Old description']);
})->with([403, 429, 500]);

test('an answer without a video list, a timeout, a second batch or a single read that fails moves nothing and deletes nothing', function (string $failure): void {
    $url = config('trypost.platforms.youtube.data_api').'/videos*';
    $expiresAt = now()->addDays(4)->startOfSecond();
    $channel = verifiedYouTubeChannel(['stored_data_expires_at' => $expiresAt]);
    $videos = collect(range(1, 51))->map(fn (int $number): AnalyticsPublication => storedVideo($channel, "video-{$number}"));
    $allRows = ['items' => $videos->map(fn (AnalyticsPublication $video): array => youtubeVideoRow($video->remote_id))->all()];

    Http::fake([...fakeYouTubeChannel(), $url => match ($failure) {
        'no video list' => Http::response(['kind' => 'youtube#videoListResponse']),
        'timeout' => fn () => throw new ConnectionException('timed out'),
        'second batch' => Http::sequence()->push($allRows)->push(['error' => ['code' => 500]], 500),
        'single read' => Http::sequence()->push(['items' => []])->push(['items' => []])->push(['error' => ['code' => 500]], 500),
    }]);

    rescue(fn () => verifyChannel($channel), report: false);

    $channel->refresh();
    expect($channel->stored_data_expires_at->equalTo($expiresAt))->toBeTrue()
        ->and(AnalyticsPublication::query()->whereBelongsTo($channel, 'socialAccount')->count())->toBe(51);
})->with(['no video list', 'timeout', 'second batch', 'single read']);

test('a verification youtube refuses for good fails at once, without another try', function (int $status): void {
    Http::fake([...fakeYouTubeChannel(), config('trypost.platforms.youtube.data_api').'/videos*' => Http::response(['error' => ['code' => $status]], $status)]);
    $channel = verifiedYouTubeChannel(['stored_data_expires_at' => now()->addDays(4)]);
    storedVideo($channel, 'video-1');
    $job = (new VerifyYouTubeChannel($channel->id))->withFakeQueueInteractions();

    app()->call([$job, 'handle']);

    $job->assertFailed();
})->with([401, 403, 404]);

test('a verification that fails for now is tried again 5 and then 30 minutes later', function (string $failure): void {
    Http::fake([...fakeYouTubeChannel(), config('trypost.platforms.youtube.data_api').'/videos*' => match ($failure) {
        'server error' => Http::response(['error' => ['code' => 500]], 500),
        'rate limit' => Http::response(['error' => ['code' => 429]], 429),
        'quota' => Http::response(['error' => ['code' => 403, 'errors' => [['reason' => 'quotaExceeded']]]], 403),
        'timeout' => fn () => throw new ConnectionException('timed out'),
    }]);
    $channel = verifiedYouTubeChannel(['stored_data_expires_at' => now()->addDays(4)]);
    storedVideo($channel, 'video-1');
    $job = (new VerifyYouTubeChannel($channel->id))->withFakeQueueInteractions();

    expect(fn () => app()->call([$job, 'handle']))->toThrow(Exception::class);

    $job->assertNotFailed();
    expect($job->tries)->toBe(3)
        ->and($job->backoff())->toBe([300, 1800]);
})->with(['server error', 'rate limit', 'quota', 'timeout']);

test('the youtube verification runs daily at 04:30 UTC without overlapping', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'analytics:verify-youtube-data'));

    expect($event->expression)->toBe('30 4 * * *')
        ->and($event->timezone)->toBe('UTC')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue();
});
