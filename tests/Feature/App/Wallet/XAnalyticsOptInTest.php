<?php

declare(strict_types=1);

use App\Actions\Analytics\DispatchAccountAnalytics;
use App\Actions\Analytics\QueueFirstPublicationReads;
use App\Actions\Analytics\UpsertAnalyticsPublication;
use App\Actions\Analytics\WriteAccountDailySnapshot;
use App\Dto\Analytics\AccountDailyObservation;
use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Analytics\PublicationPage;
use App\Enums\Analytics\MetricPrecision;
use App\Enums\Analytics\ObservationProvenance;
use App\Enums\Analytics\PublicationAvailability;
use App\Enums\Analytics\PublicationContentType;
use App\Enums\Analytics\SyncCollector;
use App\Enums\Analytics\SyncStatus;
use App\Enums\Post\PublishStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Jobs\Analytics\BackfillAccountPublications;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Jobs\Analytics\CollectPublicationMetrics;
use App\Jobs\Analytics\DiscoverAccountPublications;
use App\Jobs\Analytics\FinalizeAccountDailySnapshot;
use App\Jobs\Analytics\FinalizeAccountDailySnapshots;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsPublicationDailySnapshot;
use App\Models\AnalyticsSyncState;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Workspace;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake([
        BootstrapAccountAnalytics::class,
        BackfillAccountPublications::class,
        DiscoverAccountPublications::class,
        CollectAccountDailySnapshot::class,
        CollectPublicationMetrics::class,
        FinalizeAccountDailySnapshot::class,
    ]);

    $this->workspace = Workspace::factory()->create();
    subscribeAccount($this->workspace->account);
    $this->x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    $this->bluesky = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Bluesky]);
});

test('the daily metrics run queues nothing for an x channel whose analytics is off', function (): void {
    $xPublication = analyticsPublicationFor($this->x);
    $blueskyPublication = analyticsPublicationFor($this->bluesky);

    $this->artisan('analytics:dispatch-publication-metrics')->assertSuccessful();

    Queue::assertNotPushed(CollectPublicationMetrics::class, fn (CollectPublicationMetrics $job): bool => $job->publicationId === $xPublication->id);
    Queue::assertPushed(CollectPublicationMetrics::class, fn (CollectPublicationMetrics $job): bool => $job->publicationId === $blueskyPublication->id);
});

test('the daily metrics run queues an x channel whose analytics is on', function (): void {
    $this->x->forceFill(['x_analytics_enabled_at' => now()->subDay()])->save();
    $xPublication = analyticsPublicationFor($this->x);

    $this->artisan('analytics:dispatch-publication-metrics')->assertSuccessful();

    Queue::assertPushed(CollectPublicationMetrics::class, fn (CollectPublicationMetrics $job): bool => $job->publicationId === $xPublication->id);
});

test('turning x analytics on never reads the posts published while it was off', function (): void {
    $publishedWhileOff = analyticsPublicationFor($this->x, ['provider_published_at' => now('UTC')->subDays(40)]);
    $this->x->forceFill(['x_analytics_enabled_at' => now('UTC')->subHours(6)])->save();
    $publishedSince = analyticsPublicationFor($this->x);

    $this->artisan('analytics:dispatch-publication-metrics')->assertSuccessful();

    Queue::assertNotPushed(CollectPublicationMetrics::class, fn (CollectPublicationMetrics $job): bool => $job->publicationId === $publishedWhileOff->id);
    Queue::assertPushed(CollectPublicationMetrics::class, fn (CollectPublicationMetrics $job): bool => $job->publicationId === $publishedSince->id);
});

test('the first discovery after turning x analytics on never reads the posts published while it was off', function (): void {
    $this->x->forceFill(['x_analytics_enabled_at' => now('UTC')->subHour()])->save();
    $publishedWhileOff = analyticsPublicationFor($this->x, ['remote_id' => '1900000000000000001', 'provider_published_at' => now('UTC')->subHours(3)]);
    $publishedSince = analyticsPublicationFor($this->x, ['remote_id' => '1900000000000000002', 'provider_published_at' => now('UTC')->subMinutes(30)]);

    app(QueueFirstPublicationReads::class)->forPage($this->x, new PublicationPage([
        new DiscoveredPublication(providerPostId: $publishedWhileOff->remote_id, publishedAt: now('UTC')->subHours(3)->toImmutable(), contentType: PublicationContentType::Text),
        new DiscoveredPublication(providerPostId: $publishedSince->remote_id, publishedAt: now('UTC')->subMinutes(30)->toImmutable(), contentType: PublicationContentType::Text),
    ], null, true));
    app(QueueFirstPublicationReads::class)->forPublication($publishedWhileOff->fresh());

    Queue::assertNotPushed(CollectPublicationMetrics::class, fn (CollectPublicationMetrics $job): bool => $job->publicationId === $publishedWhileOff->id);
    Queue::assertPushed(CollectPublicationMetrics::class, fn (CollectPublicationMetrics $job): bool => $job->publicationId === $publishedSince->id);
});

test('an x post already measured before analytics was turned off is read again on its schedule once it is back on', function (): void {
    $measured = analyticsPublicationFor($this->x, ['provider_published_at' => now('UTC')->subDays(7)]);
    AnalyticsPublicationDailySnapshot::factory()->create(['publication_id' => $measured->id]);
    $this->x->forceFill(['x_analytics_enabled_at' => now('UTC')->subHours(6)])->save();

    $this->artisan('analytics:dispatch-publication-metrics')->assertSuccessful();

    Queue::assertPushed(CollectPublicationMetrics::class, fn (CollectPublicationMetrics $job): bool => $job->publicationId === $measured->id);
});

test('the discovery run queues nothing for an x channel whose analytics is off', function (): void {
    $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();

    Queue::assertNotPushed(BootstrapAccountAnalytics::class, fn (BootstrapAccountAnalytics $job): bool => $job->socialAccountId === $this->x->id);
    Queue::assertPushed(BootstrapAccountAnalytics::class, fn (BootstrapAccountAnalytics $job): bool => $job->socialAccountId === $this->bluesky->id);
});

test('the daily follower run queues nothing for an x channel whose analytics is off', function (): void {
    $this->artisan('analytics:dispatch-account-daily')->assertSuccessful();

    Queue::assertNotPushed(CollectAccountDailySnapshot::class, fn (CollectAccountDailySnapshot $job): bool => $job->socialAccountId === $this->x->id);
    Queue::assertPushed(CollectAccountDailySnapshot::class, fn (CollectAccountDailySnapshot $job): bool => $job->socialAccountId === $this->bluesky->id);
});

test('the follower finalization run queues nothing for an x channel whose analytics is off', function (): void {
    app()->call([new FinalizeAccountDailySnapshots, 'handle']);

    Queue::assertNotPushed(FinalizeAccountDailySnapshot::class, fn (FinalizeAccountDailySnapshot $job): bool => $job->socialAccountId === $this->x->id);
    Queue::assertPushed(FinalizeAccountDailySnapshot::class, fn (FinalizeAccountDailySnapshot $job): bool => $job->socialAccountId === $this->bluesky->id);
});

test('an x channel whose analytics was turned off gets no carried forward follower count', function (): void {
    $yesterday = now('UTC')->subDay()->toImmutable();
    app(WriteAccountDailySnapshot::class)->handle($this->x, new AccountDailyObservation(
        date: $yesterday->startOfDay(),
        followers: 50,
        provenance: ObservationProvenance::Actual,
        precision: MetricPrecision::Exact,
        providerObservedAt: $yesterday,
    ));

    app()->call([new FinalizeAccountDailySnapshot($this->x->id, now('UTC')->toDateString()), 'handle']);

    expect(AnalyticsAccountDailySnapshot::query()->where('social_account_id', $this->x->id)->count())->toBe(1);
});

test('connecting an x channel whose analytics is off queues no analytics', function (): void {
    app(DispatchAccountAnalytics::class)->handle($this->x);
    app(DispatchAccountAnalytics::class)->handle($this->bluesky);

    Queue::assertNotPushed(CollectAccountDailySnapshot::class, fn (CollectAccountDailySnapshot $job): bool => $job->socialAccountId === $this->x->id);
    Queue::assertNotPushed(BootstrapAccountAnalytics::class, fn (BootstrapAccountAnalytics $job): bool => $job->socialAccountId === $this->x->id);
    Queue::assertPushed(BootstrapAccountAnalytics::class, fn (BootstrapAccountAnalytics $job): bool => $job->socialAccountId === $this->bluesky->id);
});

test('bootstrapping an x channel whose analytics is off queues no backfill', function (): void {
    (new BootstrapAccountAnalytics($this->x->id))->handle();

    Queue::assertNotPushed(BackfillAccountPublications::class);
    Queue::assertNotPushed(DiscoverAccountPublications::class);
    expect(AnalyticsSyncState::query()->where('social_account_id', $this->x->id)->exists())->toBeFalse();
});

test('publishing on an x channel whose analytics is off queues no metrics read', function (): void {
    $post = Post::factory()->forAccount($this->x, ContentType::XPost)->create([
        'publish_status' => PublishStatus::Publishing,
    ]);

    $post->forceFill(['publish_status' => PublishStatus::Published, 'platform_post_id' => '1900000000000000001'])->save();

    expect(AnalyticsPublication::query()->where('post_id', $post->id)->exists())->toBeTrue();
    Queue::assertNotPushed(CollectPublicationMetrics::class);
});

test('a discovered page of an x channel whose analytics is off queues no metrics read', function (): void {
    $publication = analyticsPublicationFor($this->x, ['remote_id' => '1900000000000000001']);

    app(QueueFirstPublicationReads::class)->forPage($this->x, new PublicationPage([
        new DiscoveredPublication(providerPostId: $publication->remote_id, publishedAt: now('UTC')->subHours(3)->toImmutable(), contentType: PublicationContentType::Text),
    ], null, true));

    Queue::assertNotPushed(CollectPublicationMetrics::class);
});

test('a post restored on an x channel whose analytics is off is not read again', function (): void {
    $post = Post::factory()->forAccount($this->x, ContentType::XPost)->published()->create([
        'platform_post_id' => '1900000000000000001',
        'publish_status' => PublishStatus::Deleted,
    ]);
    analyticsPublicationFor($this->x, [
        'post_id' => $post->id,
        'remote_id' => '1900000000000000001',
        'availability' => PublicationAvailability::Deleted,
    ]);

    app(UpsertAnalyticsPublication::class)->external($this->x, new DiscoveredPublication(
        providerPostId: '1900000000000000001',
        publishedAt: now('UTC')->subHours(3)->toImmutable(),
        contentType: PublicationContentType::Text,
    ));

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Published);
    Queue::assertNotPushed(CollectPublicationMetrics::class);
});

test('with the wallet off x analytics is queued without the opt-in', function (): void {
    config()->set('trypost.wallet.enabled', false);
    $xPublication = analyticsPublicationFor($this->x);

    $this->artisan('analytics:dispatch-publication-metrics')->assertSuccessful();
    $this->artisan('analytics:dispatch-account-daily')->assertSuccessful();

    Queue::assertPushed(CollectPublicationMetrics::class, fn (CollectPublicationMetrics $job): bool => $job->publicationId === $xPublication->id);
    Queue::assertPushed(CollectAccountDailySnapshot::class, fn (CollectAccountDailySnapshot $job): bool => $job->socialAccountId === $this->x->id);
});

test('a sync state of an x channel whose analytics is off is never started', function (): void {
    $state = AnalyticsSyncState::factory()->forAccount($this->x)->create([
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::Pending,
        'checkpoint' => ['cursor' => null, 'revision' => 0],
    ]);

    Http::fake();

    app()->call([new BackfillAccountPublications($this->x->id, $state->id), 'handle']);

    Http::assertNothingSent();

    expect($state->fresh()->status)->toBe(SyncStatus::Pending)
        ->and(data_get($state->fresh()->checkpoint, 'revision'))->toBe(0);
});

test('a post published with x analytics on queues its first read an hour later', function (): void {
    $this->freezeSecond();
    $this->x->forceFill(['x_analytics_enabled_at' => now('UTC')->subDay()])->save();
    $publication = analyticsPublicationFor($this->x, ['provider_published_at' => now('UTC')]);

    app(QueueFirstPublicationReads::class)->forPublication($publication->fresh());

    Queue::assertPushed(CollectPublicationMetrics::class, fn (CollectPublicationMetrics $job): bool => $job->publicationId === $publication->id
        && now('UTC')->addHour()->equalTo($job->delay));
});
