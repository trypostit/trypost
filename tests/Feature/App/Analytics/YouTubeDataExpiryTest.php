<?php

declare(strict_types=1);

use App\Dto\Analytics\AccountDailyObservation;
use App\Dto\Analytics\PublicationMetricObservation;
use App\Enums\Analytics\CollectionError;
use App\Enums\Analytics\MetricPrecision;
use App\Enums\Analytics\ObservationProvenance;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Jobs\Analytics\CollectPublicationMetrics;
use App\Jobs\Analytics\VerifyYouTubeChannel;
use App\Jobs\Media\DeleteMediaFiles;
use App\Jobs\RevokeGoogleGrant;
use App\Jobs\SendNotification;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsSyncState;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\InboxPendingMessage;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Workspace;
use App\Services\Analytics\Collectors\Followers\AbstractFollowerCollector;
use App\Services\Analytics\Collectors\Followers\FollowerCollectorFactory;
use App\Services\Analytics\Collectors\Metrics\PublicationMetricsCollectorFactory;
use App\Services\Analytics\Collectors\Metrics\YouTubePublicationMetricsCollector;
use App\Support\Analytics\YouTubeDataLifetime;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Queue::fake([RevokeGoogleGrant::class]);
});

function youtubeChannelExpiringAt(?CarbonImmutable $expiresAt, array $attributes = []): SocialAccount
{
    return SocialAccount::factory()->youtube()->create([
        'refresh_token' => 'refresh-secret',
        'meta' => ['google_user_id' => 'google-user'],
        'stored_data_expires_at' => $expiresAt,
        ...$attributes,
    ]);
}

function youtubeDataExpiresAt(SocialAccount $channel): ?CarbonImmutable
{
    return $channel->stored_data_expires_at?->toImmutable();
}

function youtubePublicationOf(SocialAccount $channel): AnalyticsPublication
{
    return AnalyticsPublication::factory()->create([
        'workspace_id' => $channel->workspace_id,
        'social_account_id' => $channel->id,
        'social_account_key' => $channel->id,
        'platform' => Platform::YouTube,
        'network' => Platform::YouTube->network(),
        'platform_user_id' => $channel->platform_user_id,
        'provider_published_at' => now()->subDay(),
    ]);
}

test('connecting a youtube channel gives it the full data lifetime', function (): void {
    Http::fake();
    $workspace = Workspace::factory()->create();

    $channel = SocialAccount::connectIdentity($workspace, Platform::YouTube, 'UC-channel', [
        'workspace_id' => $workspace->id,
        'status' => Status::Connected,
        'access_token' => 'token',
        'meta' => ['google_user_id' => 'google-user'],
    ]);

    expect(youtubeDataExpiresAt($channel->fresh())->isSameDay(now()->addDays(YouTubeDataLifetime::DAYS)))->toBeTrue();
});

test('reconnecting a youtube channel keeps its deadline and verifies its stored videos at once', function (): void {
    Http::fake();
    Queue::fake([VerifyYouTubeChannel::class]);
    $workspace = Workspace::factory()->create();
    $channel = SocialAccount::connectIdentity($workspace, Platform::YouTube, 'UC-channel', [
        'workspace_id' => $workspace->id,
        'status' => Status::Connected,
        'access_token' => 'token',
        'meta' => ['google_user_id' => 'google-user'],
    ]);
    $expiresAt = now()->addDay()->startOfSecond();
    $channel->forceFill(['stored_data_expires_at' => $expiresAt])->saveQuietly();
    youtubePublicationOf($channel);

    SocialAccount::connectIdentity($workspace, Platform::YouTube, 'UC-channel', ['access_token' => 'new-token'], $channel);

    expect(youtubeDataExpiresAt($channel->fresh())->equalTo($expiresAt))->toBeTrue();
    Queue::assertPushed(VerifyYouTubeChannel::class, fn (VerifyYouTubeChannel $job): bool => $job->socialAccountId === $channel->id);
});

test('reconnecting a youtube channel whose data already expired gives it the full data lifetime, even with an old deadline close', function (): void {
    Http::fake();
    Queue::fake([VerifyYouTubeChannel::class]);
    $workspace = Workspace::factory()->create();
    $channel = SocialAccount::connectIdentity($workspace, Platform::YouTube, 'UC-channel', [
        'workspace_id' => $workspace->id,
        'status' => Status::Connected,
        'access_token' => 'token',
    ]);
    $channel->forceFill(['stored_data_expires_at' => now()->addDay()])->saveQuietly();

    SocialAccount::connectIdentity($workspace, Platform::YouTube, 'UC-channel', ['access_token' => 'new-token'], $channel);

    expect(youtubeDataExpiresAt($channel->fresh())->isSameDay(now()->addDays(YouTubeDataLifetime::DAYS)))->toBeTrue();
    Queue::assertNotPushed(VerifyYouTubeChannel::class);
});

test('connecting a channel of another network gives it no date', function (): void {
    $workspace = Workspace::factory()->create();

    $channel = SocialAccount::connectIdentity($workspace, Platform::LinkedIn, 'li-user', [
        'workspace_id' => $workspace->id,
        'status' => Status::Connected,
        'access_token' => 'token',
    ]);

    expect(youtubeDataExpiresAt($channel->fresh()))->toBeNull();
});

test('a successful youtube follower read leaves the date to the video verification', function (): void {
    $expiresAt = CarbonImmutable::now()->addDay()->startOfSecond();
    $channel = youtubeChannelExpiringAt($expiresAt);
    $collector = Mockery::mock(AbstractFollowerCollector::class);
    $collector->shouldReceive('collect')->andReturn(new AccountDailyObservation(
        date: CarbonImmutable::now('UTC')->startOfDay(),
        followers: 10,
        provenance: ObservationProvenance::Actual,
        precision: MetricPrecision::Exact,
        providerObservedAt: CarbonImmutable::now('UTC'),
    ));
    $factory = Mockery::mock(FollowerCollectorFactory::class);
    $factory->shouldReceive('supports')->andReturnTrue();
    $factory->shouldReceive('for')->andReturn($collector);

    app()->call([new CollectAccountDailySnapshot($channel->id, now('UTC')->toDateString()), 'handle'], ['collectors' => $factory]);

    expect(youtubeDataExpiresAt($channel->fresh())->equalTo($expiresAt))->toBeTrue();
});

test('a successful youtube metrics read leaves the date to the video verification', function (): void {
    $expiresAt = CarbonImmutable::now()->addDay()->startOfSecond();
    $channel = youtubeChannelExpiringAt($expiresAt);
    $publication = youtubePublicationOf($channel);
    $collector = Mockery::mock(YouTubePublicationMetricsCollector::class);
    $collector->shouldReceive('collect')->andReturn(new PublicationMetricObservation(CarbonImmutable::now('UTC')->startOfDay(), []));
    $factory = Mockery::mock(PublicationMetricsCollectorFactory::class);
    $factory->shouldReceive('for')->andReturn($collector);

    app()->call([new CollectPublicationMetrics($publication->id, now('UTC')->toDateString()), 'handle'], ['collectors' => $factory]);

    expect(youtubeDataExpiresAt($channel->fresh())->equalTo($expiresAt))->toBeTrue();
});

test('a failed youtube read does not move the date', function (): void {
    $expiresAt = CarbonImmutable::now()->addDay()->startOfSecond();
    $channel = youtubeChannelExpiringAt($expiresAt);
    $collector = Mockery::mock(AbstractFollowerCollector::class);
    $collector->shouldReceive('collect')->andThrow(new AnalyticsCollectionException(CollectionError::Authentication, 'revoked'));
    $factory = Mockery::mock(FollowerCollectorFactory::class);
    $factory->shouldReceive('supports')->andReturnTrue();
    $factory->shouldReceive('for')->andReturn($collector);

    app()->call([new CollectAccountDailySnapshot($channel->id, now('UTC')->toDateString()), 'handle'], ['collectors' => $factory]);

    expect(youtubeDataExpiresAt($channel->fresh())->equalTo($expiresAt))->toBeTrue();
});

test('a youtube channel past its date loses its stored youtube data, keeps its photo and its posts written in TryPost but not those imported from youtube', function (bool $selfHosted): void {
    config(['trypost.self_hosted' => $selfHosted]);
    Http::fake();
    Log::spy();
    Storage::fake();
    Storage::put('avatars/channel.jpg', 'image');
    $channel = youtubeChannelExpiringAt(now()->subMinute(), ['avatar_url' => 'avatars/channel.jpg']);
    $this->travel(1)->minutes();
    $updatedAt = $channel->fresh()->updated_at;

    if (! $selfHosted) {
        subscribeAccount($channel->workspace->account);
    }
    $publication = youtubePublicationOf($channel);
    $written = Post::factory()->forAccount($channel)->published()->create(['platform_avatar' => 'avatars/channel.jpg']);
    $imported = Post::factory()->forAccount($channel)->imported()->create();

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $this->assertDatabaseMissing('analytics_publications', ['id' => $publication->id]);
    $this->assertDatabaseMissing('posts', ['id' => $imported->id]);
    $this->assertDatabaseHas('posts', ['id' => $written->id, 'platform_avatar' => 'avatars/channel.jpg']);
    Storage::assertExists('avatars/channel.jpg');
    $channel->refresh();
    expect($channel->getRawOriginal('avatar_url'))->toBe('avatars/channel.jpg')
        ->and(youtubeDataExpiresAt($channel)->isSameDay(now()->addDays(YouTubeDataLifetime::DAYS)))->toBeTrue()
        ->and($channel->status)->toBe(Status::Connected)
        ->and($channel->refresh_token)->toBe('refresh-secret')
        ->and(data_get($channel->meta, 'google_user_id'))->toBe('google-user')
        ->and($channel->updated_at->equalTo($updatedAt))->toBeTrue();
    Queue::assertNotPushed(RevokeGoogleGrant::class);
    Log::shouldNotHaveReceived('error');
})->with([
    'self-hosted' => [true],
    'a paying cloud account' => [false],
]);

test('a youtube channel past its date whose account has no app access is revoked and asks to reconnect, keeping its name, handle and photo', function (): void {
    config(['trypost.self_hosted' => false]);
    Storage::fake();
    Storage::put('avatars/channel.jpg', 'image');
    $channel = youtubeChannelExpiringAt(now()->subMinute(), ['display_name' => 'My Channel', 'username' => 'mychannel', 'avatar_url' => 'avatars/channel.jpg']);

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $channel->refresh();
    Storage::assertExists('avatars/channel.jpg');
    expect($channel->getRawOriginal('avatar_url'))->toBe('avatars/channel.jpg')
        ->and($channel->display_name)->toBe('My Channel')
        ->and($channel->username)->toBe('mychannel')
        ->and($channel->status)->toBe(Status::TokenExpired)
        ->and($channel->refresh_token)->toBeNull()
        ->and($channel->access_token)->toBe('')
        ->and(data_get($channel->meta, 'google_user_id'))->toBeNull();
    Queue::assertPushed(RevokeGoogleGrant::class, fn (RevokeGoogleGrant $job): bool => $job->googleUserId === 'google-user'
        && $job->token === 'refresh-secret');
});

test('a youtube channel past its date without app access loses its data, emails nobody and has its grant revoked once the job runs', function (): void {
    config(['trypost.self_hosted' => false]);
    Queue::fake([RevokeGoogleGrant::class, SendNotification::class]);
    Http::fake([config('trypost.platforms.youtube.oauth_api').'/revoke' => Http::response()]);
    $channel = youtubeChannelExpiringAt(now()->subMinute());
    $publication = youtubePublicationOf($channel);
    $imported = Post::factory()->forAccount($channel)->imported()->create();
    $written = Post::factory()->forAccount($channel)->published()->create();

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $this->assertModelMissing($publication);
    $this->assertModelMissing($imported);
    $this->assertModelExists($written);
    Queue::assertNotPushed(SendNotification::class);
    Queue::pushed(RevokeGoogleGrant::class)->each(fn (RevokeGoogleGrant $job) => $job->handle());
    Http::assertSent(fn (Request $request): bool => $request->url() === config('trypost.platforms.youtube.oauth_api').'/revoke'
        && data_get($request->data(), 'token') === 'refresh-secret');
});

test('a youtube channel past its date without app access is marked as needing a reconnect even while its status is being written elsewhere', function (): void {
    config(['trypost.self_hosted' => false]);
    $channel = youtubeChannelExpiringAt(now()->subMinute());
    Cache::lock("social_account_status:{$channel->id}", 10)->get();

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $channel->refresh();
    expect($channel->status)->toBe(Status::TokenExpired)
        ->and($channel->refresh_token)->toBeNull()
        ->and(youtubeDataExpiresAt($channel)->isSameDay(now()->addDays(YouTubeDataLifetime::DAYS)))->toBeTrue();
});

test('an expiry without app access gives the channel a new deadline, so youtube data written after it is purged too', function (): void {
    config(['trypost.self_hosted' => false]);
    $channel = youtubeChannelExpiringAt(now()->subMinute());

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $writtenLater = youtubePublicationOf($channel->fresh());
    $this->travel(YouTubeDataLifetime::DAYS)->days();
    $this->travel(1)->minutes();
    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $this->assertModelMissing($writtenLater);
});

test('an expiry without app access of a channel already cleared only renews its deadline', function (): void {
    config(['trypost.self_hosted' => false]);
    $channel = youtubeChannelExpiringAt(now()->subMinute(), [
        'status' => Status::Disconnected,
        'access_token' => '',
        'refresh_token' => null,
        'error_message' => 'Revoked by the user',
        'meta' => [],
    ]);

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $channel->refresh();
    expect($channel->status)->toBe(Status::Disconnected)
        ->and($channel->error_message)->toBe('Revoked by the user')
        ->and(youtubeDataExpiresAt($channel)->isSameDay(now()->addDays(YouTubeDataLifetime::DAYS)))->toBeTrue();
});

test('an expiry without app access keeps a disconnected channel disconnected', function (): void {
    config(['trypost.self_hosted' => false]);
    $channel = youtubeChannelExpiringAt(now()->subMinute(), [
        'status' => Status::Disconnected,
        'error_message' => 'Revoked by the user',
    ]);

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $channel->refresh();
    expect($channel->status)->toBe(Status::Disconnected)
        ->and($channel->error_message)->toBe('Revoked by the user')
        ->and($channel->refresh_token)->toBeNull();
    Queue::assertPushed(RevokeGoogleGrant::class);
});

test('a youtube channel reconnected while the expiry runs keeps its new tokens and grant', function (): void {
    config(['trypost.self_hosted' => false]);
    $channel = youtubeChannelExpiringAt(now()->subMinute());
    $reconnected = false;
    SocialAccount::retrieved(function (SocialAccount $loaded) use (&$reconnected): void {
        if ($reconnected) {
            return;
        }

        $reconnected = true;
        SocialAccount::query()->whereKey($loaded->id)->toBase()->update(['stored_data_expires_at' => now()->addDays(YouTubeDataLifetime::DAYS)]);
    });

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $channel->refresh();
    expect($channel->status)->toBe(Status::Connected)
        ->and($channel->refresh_token)->toBe('refresh-secret')
        ->and(data_get($channel->meta, 'google_user_id'))->toBe('google-user');
    Queue::assertNotPushed(RevokeGoogleGrant::class);
});

test('a youtube channel only hours past its deadline is not reported yet', function (): void {
    config(['trypost.self_hosted' => false]);
    Log::spy();
    youtubeChannelExpiringAt(now()->subHour());
    SocialAccount::saving(fn () => throw new RuntimeException('stuck'));

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    Log::shouldNotHaveReceived('error', fn (string $message): bool => $message === 'YouTube data past its deadline');
});

test('a youtube channel left more than a day past its deadline is reported', function (): void {
    config(['trypost.self_hosted' => false]);
    Log::spy();
    youtubeChannelExpiringAt(now()->subDays(2));
    SocialAccount::saving(fn () => throw new RuntimeException('stuck'));

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    Log::shouldHaveReceived('error')->withArgs(fn (string $message): bool => $message === 'YouTube data past its deadline');
});

test('a youtube channel whose data expires this very second loses it', function (): void {
    $this->freezeTime();
    $channel = youtubeChannelExpiringAt(now()->toImmutable(), ['refresh_token' => null]);
    $publication = youtubePublicationOf($channel);

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $this->assertModelMissing($publication);
});

test('several youtube channels of different accounts expire in one run', function (): void {
    config(['trypost.self_hosted' => false]);
    $channels = collect(range(1, 2))->map(fn (): SocialAccount => youtubeChannelExpiringAt(now()->subMinute(), ['workspace_id' => Workspace::factory()->create()->id]));
    $publications = $channels->map(fn (SocialAccount $channel): AnalyticsPublication => youtubePublicationOf($channel));

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $publications->each(fn (AnalyticsPublication $publication) => $this->assertModelMissing($publication));
});

test('a channel that fails to expire leaves the other channels and the leftover sweep to run', function (): void {
    config(['trypost.self_hosted' => false]);
    Queue::fake();
    Exceptions::fake();
    $failing = youtubeChannelExpiringAt(now()->subMinute());
    $other = youtubeChannelExpiringAt(now()->subMinute(), ['workspace_id' => Workspace::factory()->create()->id]);
    $publication = youtubePublicationOf($other);
    $leftOver = AnalyticsPublication::factory()->create([
        'workspace_id' => $other->workspace_id,
        'social_account_id' => null,
        'platform' => Platform::YouTube,
        'network' => Platform::YouTube->network(),
        'platform_user_id' => 'UC-gone',
    ]);
    $kept = youtubePublicationOf($failing);
    SocialAccount::saving(function (SocialAccount $saved) use ($failing): void {
        if ($saved->is($failing)) {
            throw new RuntimeException('database down');
        }
    });

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $this->assertModelMissing($publication);
    $this->assertModelMissing($leftOver);
    $this->assertModelExists($kept);
    Exceptions::assertReported(RuntimeException::class);
});

test('a youtube channel whose date is still ahead keeps its data', function (): void {
    $channel = youtubeChannelExpiringAt(now()->addDay());
    $publication = youtubePublicationOf($channel);

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $this->assertDatabaseHas('analytics_publications', ['id' => $publication->id]);
    expect(youtubeDataExpiresAt($channel->fresh()))->not->toBeNull();
});

test('youtube data left by a channel disconnected before it was purged on disconnect is deleted, while a connected channel keeps its own', function (): void {
    $connected = youtubeChannelExpiringAt(now()->addDays(10));
    $kept = youtubePublicationOf($connected);
    $goneKey = (string) Str::uuid();
    $leftOver = AnalyticsPublication::factory()->create([
        'workspace_id' => $connected->workspace_id,
        'social_account_id' => null,
        'social_account_key' => $goneKey,
        'platform' => Platform::YouTube,
        'network' => Platform::YouTube->network(),
        'platform_user_id' => 'UC-gone',
    ]);
    $leftOverFollowers = AnalyticsAccountDailySnapshot::factory()->create([
        'workspace_id' => $connected->workspace_id,
        'social_account_id' => null,
        'social_account_key' => $goneKey,
        'platform' => Platform::YouTube,
        'network' => Platform::YouTube->network(),
        'platform_user_id' => 'UC-gone',
    ]);
    $instagramHistory = AnalyticsPublication::factory()->create([
        'workspace_id' => $connected->workspace_id,
        'social_account_id' => null,
        'platform' => Platform::Instagram,
        'network' => Platform::Instagram->network(),
    ]);

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $this->assertModelMissing($leftOver);
    $this->assertModelMissing($leftOverFollowers);
    $this->assertModelExists($kept);
    $this->assertModelExists($instagramHistory);
});

test('youtube data left in a workspace is deleted even when the same channel is still connected in another workspace', function (): void {
    $elsewhere = youtubeChannelExpiringAt(now()->addDays(10));
    $workspace = Workspace::factory()->create();
    $identity = [
        'workspace_id' => $workspace->id,
        'social_account_id' => null,
        'social_account_key' => (string) Str::uuid(),
        'platform' => Platform::YouTube,
        'network' => Platform::YouTube->network(),
        'platform_user_id' => $elsewhere->platform_user_id,
    ];
    $leftOver = AnalyticsPublication::factory()->create($identity);
    $leftOverState = AnalyticsSyncState::factory()->create(Arr::except($identity, ['social_account_key', 'platform']));
    $kept = youtubePublicationOf($elsewhere);

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $this->assertModelMissing($leftOver);
    $this->assertModelMissing($leftOverState);
    $this->assertModelExists($kept);
});

test('the youtube data expiry runs daily at 04:00 UTC without overlapping', function (): void {
    $event = scheduledEvent('analytics:expire-youtube-data');

    expect($event->expression)->toBe(cronOf(fn (Event $event): Event => $event->dailyAt('04:00')))
        ->and($event->timezone)->toBe('UTC')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue();
});

test('a youtube channel past its date loses its stored inbox comments and their copies, leaving other channels alone', function (bool $hasAppAccess): void {
    config(['trypost.self_hosted' => false]);
    Bus::fake([DeleteMediaFiles::class, RevokeGoogleGrant::class]);
    $channel = youtubeChannelExpiringAt(now()->subMinute());

    if ($hasAppAccess) {
        subscribeAccount($channel->workspace->account);
    }
    $conversation = InboxConversation::factory()->create(['social_account_id' => $channel->id, 'workspace_id' => $channel->workspace_id]);
    $comment = InboxMessage::factory()->for($conversation, 'conversation')->create();
    InboxMessage::factory()->for($conversation, 'conversation')->create(['parent_id' => $comment->id]);
    Media::factory()->ownedByInboxMessage($comment)->create(['path' => 'medias/comment.jpg']);
    Media::factory()->ownedByInboxConversation($conversation)->create(['path' => 'medias/avatar.jpg']);
    InboxPendingMessage::factory()->create(['social_account_id' => $channel->id]);
    $other = InboxMessage::factory()->create();
    $kept = Media::factory()->ownedByInboxMessage($other)->create(['path' => 'medias/other.jpg']);

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    expect(InboxConversation::query()->where('social_account_id', $channel->id)->count())->toBe(0)
        ->and(InboxMessage::query()->where('social_account_id', $channel->id)->count())->toBe(0)
        ->and(InboxPendingMessage::query()->where('social_account_id', $channel->id)->count())->toBe(0)
        ->and(InboxMessage::query()->pluck('id')->all())->toBe([$other->id])
        ->and(Media::query()->pluck('id')->all())->toBe([$kept->id]);
    Bus::assertDispatched(DeleteMediaFiles::class, fn (DeleteMediaFiles $job): bool => in_array('medias/comment.jpg', $job->paths, true)
        && in_array('medias/avatar.jpg', $job->paths, true)
        && ! in_array('medias/other.jpg', $job->paths, true));
})->with([
    'a paying account' => [true],
    'an account without app access' => [false],
]);
