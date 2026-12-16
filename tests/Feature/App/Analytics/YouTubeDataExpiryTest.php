<?php

declare(strict_types=1);

use App\Dto\Analytics\AccountDailyObservation;
use App\Dto\Analytics\PublicationMetricObservation;
use App\Enums\Analytics\MetricPrecision;
use App\Enums\Analytics\ObservationProvenance;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Jobs\Analytics\CollectPublicationMetrics;
use App\Jobs\RevokeGoogleGrant;
use App\Jobs\SendNotification;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsPublication;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Workspace;
use App\Services\Analytics\Collectors\Followers\AbstractFollowerCollector;
use App\Services\Analytics\Collectors\Followers\FollowerCollectorFactory;
use App\Services\Analytics\Collectors\Metrics\PublicationMetricsCollectorFactory;
use App\Services\Analytics\Collectors\Metrics\YouTubePublicationMetricsCollector;
use App\Support\Analytics\YouTubeDataLifetime;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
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

test('connecting or reconnecting a youtube channel gives it 29 days', function () {
    Http::fake();
    $workspace = Workspace::factory()->create();

    $channel = SocialAccount::connectIdentity($workspace, Platform::YouTube, 'UC-channel', [
        'workspace_id' => $workspace->id,
        'status' => Status::Connected,
        'access_token' => 'token',
        'meta' => ['google_user_id' => 'google-user'],
    ]);
    $channel->forceFill(['stored_data_expires_at' => now()->addDay()])->saveQuietly();
    SocialAccount::connectIdentity($workspace, Platform::YouTube, 'UC-channel', ['access_token' => 'new-token'], $channel);

    expect(youtubeDataExpiresAt($channel->fresh())->isSameDay(now()->addDays(YouTubeDataLifetime::DAYS)))->toBeTrue();
});

test('connecting a channel of another network gives it no date', function () {
    $workspace = Workspace::factory()->create();

    $channel = SocialAccount::connectIdentity($workspace, Platform::LinkedIn, 'li-user', [
        'workspace_id' => $workspace->id,
        'status' => Status::Connected,
        'access_token' => 'token',
    ]);

    expect(youtubeDataExpiresAt($channel->fresh()))->toBeNull();
});

test('a successful youtube follower read leaves the date to the video verification', function () {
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

test('a successful youtube metrics read leaves the date to the video verification', function () {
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

test('a failed youtube read does not move the date', function () {
    $expiresAt = CarbonImmutable::now()->addDay()->startOfSecond();
    $channel = youtubeChannelExpiringAt($expiresAt);
    $collector = Mockery::mock(AbstractFollowerCollector::class);
    $collector->shouldReceive('collect')->andThrow(new AnalyticsCollectionException('authentication', 'revoked'));
    $factory = Mockery::mock(FollowerCollectorFactory::class);
    $factory->shouldReceive('supports')->andReturnTrue();
    $factory->shouldReceive('for')->andReturn($collector);

    app()->call([new CollectAccountDailySnapshot($channel->id, now('UTC')->toDateString()), 'handle'], ['collectors' => $factory]);

    expect(youtubeDataExpiresAt($channel->fresh())->equalTo($expiresAt))->toBeTrue();
});

test('a youtube channel past its date loses its stored youtube data and keeps its posts written in TryPost but not those imported from youtube', function () {
    config(['trypost.self_hosted' => true]);
    Http::fake();
    Log::spy();
    Storage::fake();
    Storage::put('avatars/channel.jpg', 'image');
    $channel = youtubeChannelExpiringAt(now()->subMinute(), ['avatar_url' => 'avatars/channel.jpg']);
    $publication = youtubePublicationOf($channel);
    $written = Post::factory()->forAccount($channel)->published()->create();
    $imported = Post::factory()->forAccount($channel)->imported()->create();

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $this->assertDatabaseMissing('analytics_publications', ['id' => $publication->id]);
    $this->assertDatabaseMissing('posts', ['id' => $imported->id]);
    $this->assertDatabaseHas('posts', ['id' => $written->id, 'platform_avatar' => null]);
    Storage::assertMissing('avatars/channel.jpg');
    $channel->refresh();
    expect($channel->getRawOriginal('avatar_url'))->toBeNull()
        ->and(youtubeDataExpiresAt($channel)->isSameDay(now()->addDays(YouTubeDataLifetime::DAYS)))->toBeTrue()
        ->and($channel->status)->toBe(Status::Connected);
    Queue::assertNotPushed(RevokeGoogleGrant::class);
    Log::shouldNotHaveReceived('error');
});

test('a youtube channel past its date whose account has no app access is revoked and asks to reconnect', function () {
    config(['trypost.self_hosted' => false]);
    $channel = youtubeChannelExpiringAt(now()->subMinute());

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $channel->refresh();
    expect($channel->status)->toBe(Status::TokenExpired)
        ->and($channel->refresh_token)->toBeNull()
        ->and($channel->access_token)->toBe('')
        ->and(data_get($channel->meta, 'google_user_id'))->toBeNull();
    Queue::assertPushed(RevokeGoogleGrant::class, fn (RevokeGoogleGrant $job): bool => $job->googleUserId === 'google-user'
        && $job->token === 'refresh-secret');
});

test('a youtube channel past its date without app access loses its data, emails nobody and has its grant revoked once the job runs', function () {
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

test('a youtube channel whose date is still ahead keeps its data', function () {
    $channel = youtubeChannelExpiringAt(now()->addDay());
    $publication = youtubePublicationOf($channel);

    $this->artisan('analytics:expire-youtube-data')->assertSuccessful();

    $this->assertDatabaseHas('analytics_publications', ['id' => $publication->id]);
    expect(youtubeDataExpiresAt($channel->fresh()))->not->toBeNull();
});

test('youtube data left by a channel disconnected before it was purged on disconnect is deleted, while a connected channel keeps its own', function () {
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

test('the youtube data expiry runs daily at 04:00 UTC without overlapping', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'analytics:expire-youtube-data'));

    expect($event->expression)->toBe('0 4 * * *')
        ->and($event->timezone)->toBe('UTC')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->onOneServer)->toBeTrue();
});
