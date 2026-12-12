<?php

declare(strict_types=1);

use App\Actions\Analytics\DispatchAccountAnalytics;
use App\Actions\Analytics\QueuePublicationMetricsForPage;
use App\Actions\Analytics\UpsertAnalyticsPublication;
use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Analytics\PublicationPage;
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
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsSyncState;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Workspace;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    config()->set('trypost.self_hosted', false);
    Queue::fake([
        BootstrapAccountAnalytics::class,
        BackfillAccountPublications::class,
        DiscoverAccountPublications::class,
        CollectAccountDailySnapshot::class,
        CollectPublicationMetrics::class,
    ]);

    $this->workspace = Workspace::factory()->create();
    subscribeAccount($this->workspace->account);
    $this->x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    $this->bluesky = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Bluesky]);
});

function optInPublication(SocialAccount $channel, array $attributes = []): AnalyticsPublication
{
    return AnalyticsPublication::factory()->create([
        'workspace_id' => $channel->workspace_id,
        'social_account_id' => $channel->id,
        'social_account_key' => $channel->id,
        'platform' => $channel->platform,
        'network' => $channel->platform->network(),
        'platform_user_id' => $channel->platform_user_id,
        'provider_published_at' => now('UTC')->subHours(3),
        ...$attributes,
    ]);
}

function jobWasPushedFor(string $job, string $property, string $id): bool
{
    return Queue::pushed($job, fn (object $queued): bool => $queued->{$property} === $id)->isNotEmpty();
}

test('the daily metrics run queues nothing for an x channel whose analytics is off', function (): void {
    $xPublication = optInPublication($this->x);
    $blueskyPublication = optInPublication($this->bluesky);

    $this->artisan('analytics:dispatch-publication-metrics')->assertSuccessful();

    expect(jobWasPushedFor(CollectPublicationMetrics::class, 'publicationId', $xPublication->id))->toBeFalse()
        ->and(jobWasPushedFor(CollectPublicationMetrics::class, 'publicationId', $blueskyPublication->id))->toBeTrue();
});

test('the daily metrics run queues an x channel whose analytics is on', function (): void {
    $this->x->forceFill(['x_analytics_enabled_at' => now()])->save();
    $xPublication = optInPublication($this->x);

    $this->artisan('analytics:dispatch-publication-metrics')->assertSuccessful();

    expect(jobWasPushedFor(CollectPublicationMetrics::class, 'publicationId', $xPublication->id))->toBeTrue();
});

test('the discovery run queues nothing for an x channel whose analytics is off', function (): void {
    $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();

    expect(jobWasPushedFor(BootstrapAccountAnalytics::class, 'socialAccountId', $this->x->id))->toBeFalse()
        ->and(jobWasPushedFor(BootstrapAccountAnalytics::class, 'socialAccountId', $this->bluesky->id))->toBeTrue();
});

test('the daily follower run queues nothing for an x channel whose analytics is off', function (): void {
    $this->artisan('analytics:dispatch-account-daily')->assertSuccessful();

    expect(jobWasPushedFor(CollectAccountDailySnapshot::class, 'socialAccountId', $this->x->id))->toBeFalse()
        ->and(jobWasPushedFor(CollectAccountDailySnapshot::class, 'socialAccountId', $this->bluesky->id))->toBeTrue();
});

test('connecting an x channel whose analytics is off queues no analytics', function (): void {
    app(DispatchAccountAnalytics::class)->handle($this->x);
    app(DispatchAccountAnalytics::class)->handle($this->bluesky);

    expect(jobWasPushedFor(CollectAccountDailySnapshot::class, 'socialAccountId', $this->x->id))->toBeFalse()
        ->and(jobWasPushedFor(BootstrapAccountAnalytics::class, 'socialAccountId', $this->x->id))->toBeFalse()
        ->and(jobWasPushedFor(BootstrapAccountAnalytics::class, 'socialAccountId', $this->bluesky->id))->toBeTrue();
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
    $publication = optInPublication($this->x, ['remote_id' => '1900000000000000001']);

    app(QueuePublicationMetricsForPage::class)->handle($this->x, new PublicationPage([
        new DiscoveredPublication(providerPostId: $publication->remote_id, publishedAt: now('UTC')->subHours(3)->toImmutable(), contentType: PublicationContentType::Text),
    ], null, true));

    Queue::assertNotPushed(CollectPublicationMetrics::class);
});

test('a post restored on an x channel whose analytics is off is not read again', function (): void {
    $post = Post::factory()->forAccount($this->x, ContentType::XPost)->published()->create([
        'platform_post_id' => '1900000000000000001',
        'publish_status' => PublishStatus::Deleted,
    ]);
    optInPublication($this->x, [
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

test('self-hosted queues x analytics without the opt-in', function (): void {
    config()->set('trypost.self_hosted', true);
    $xPublication = optInPublication($this->x);

    $this->artisan('analytics:dispatch-publication-metrics')->assertSuccessful();
    $this->artisan('analytics:dispatch-account-daily')->assertSuccessful();

    expect(jobWasPushedFor(CollectPublicationMetrics::class, 'publicationId', $xPublication->id))->toBeTrue()
        ->and(jobWasPushedFor(CollectAccountDailySnapshot::class, 'socialAccountId', $this->x->id))->toBeTrue();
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
