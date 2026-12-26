<?php

declare(strict_types=1);

use App\Actions\Analytics\AdvanceAnalyticsSyncState;
use App\Actions\Analytics\ResolveAnalyticsAccountKey;
use App\Actions\Analytics\UpsertAnalyticsPublication;
use App\Dto\Analytics\DiscoveredPublication;
use App\Dto\Analytics\PublicationPage;
use App\Enums\Analytics\CollectionError;
use App\Enums\Analytics\PublicationContentType;
use App\Enums\Analytics\SyncCollector;
use App\Enums\Analytics\SyncStatus;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Jobs\Analytics\AbstractPublicationSync;
use App\Jobs\Analytics\BackfillAccountPublications;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Jobs\Analytics\CollectPublicationMetrics;
use App\Jobs\Analytics\DiscoverAccountPublications;
use App\Jobs\Post\ImportExternalPostMedia;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsSyncState;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Publications\AbstractPublicationHistoryCollector;
use App\Services\Analytics\Collectors\Publications\PublicationHistoryCollectorFactory;
use Carbon\CarbonImmutable;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;

beforeEach(fn () => Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]));

/** @param Closure|PromiseInterface|ResponseSequence $response */
function fakeXTimeline(SocialAccount $account, mixed $response): void
{
    Http::fake([config('trypost.platforms.x.api')."/users/{$account->platform_user_id}/tweets?*" => $response]);
}

function bindPublicationPage(PublicationPage $page): void
{
    $collector = Mockery::mock(AbstractPublicationHistoryCollector::class)->makePartial();
    $collector->shouldReceive('page')->once()->andReturn($page);

    $factory = Mockery::mock(PublicationHistoryCollectorFactory::class);
    $factory->shouldReceive('for')->once()->andReturn($collector);
    app()->instance(PublicationHistoryCollectorFactory::class, $factory);
}

test('publication jobs are provider limited and account overlap protected', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $backfill = new BackfillAccountPublications($account->id, fake()->uuid());
    $discovery = new DiscoverAccountPublications($account->id, fake()->uuid());

    expect(collect($backfill->analyticsRateLimits())->pluck('key')->all())->toBe(["instagram:account:{$account->id}"])
        ->and($backfill->tries)->toBe(0)
        ->and($backfill->maxExceptions)->toBe(6)
        ->and($backfill->middleware()[0])->toBeInstanceOf(RateLimited::class)
        ->and($backfill->middleware()[1])->toBeInstanceOf(WithoutOverlapping::class)
        ->and($discovery->tries)->toBe(0)
        ->and($discovery->maxExceptions)->toBe(6)
        ->and($discovery->middleware()[0])->toBeInstanceOf(RateLimited::class)
        ->and($discovery->middleware()[1])->toBeInstanceOf(WithoutOverlapping::class);
});

test('discovery dispatcher loads sync states once for all accounts in a page', function (): void {
    $accounts = SocialAccount::factory()->instagram()->count(3)->create();

    foreach ($accounts as $account) {
        AnalyticsSyncState::factory()->forAccount($account)->create([
            'collector' => SyncCollector::PublicationBackfill,
            'status' => SyncStatus::Complete,
        ]);
        AnalyticsSyncState::factory()->forAccount($account)->create([
            'collector' => SyncCollector::PublicationDiscovery,
        ]);
    }

    Bus::fake();
    $stateReads = [];
    DB::listen(function ($query) use (&$stateReads): void {
        if (str_starts_with(strtolower(ltrim($query->sql)), 'select')
            && str_contains($query->sql, 'analytics_sync_states')) {
            $stateReads[] = $query->sql;
        }
    });

    $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();

    Bus::assertDispatchedTimes(DiscoverAccountPublications::class, 3);
    expect($stateReads)->toHaveCount(1);
});

test('discovery dispatcher resumes failed backfill before incremental discovery', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    AnalyticsSyncState::factory()->forAccount($account)->create([
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::Failed,
        'last_error_category' => 'queue_failed',
        'checkpoint' => ['cursor' => 'saved-cursor', 'revision' => 3],
    ]);
    AnalyticsSyncState::factory()->forAccount($account)->create([
        'collector' => SyncCollector::PublicationDiscovery,
    ]);
    Bus::fake();

    $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();

    Bus::assertDispatched(BootstrapAccountAnalytics::class, fn ($job): bool => $job->socialAccountId === $account->id);
    Bus::assertNotDispatched(DiscoverAccountPublications::class);
});

test('daily discovery does not retry a backfill rejected for missing permission', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    AnalyticsSyncState::factory()->forAccount($account)->create([
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::Failed,
        'last_error_category' => 'permission',
    ]);
    AnalyticsSyncState::factory()->forAccount($account)->create([
        'collector' => SyncCollector::PublicationDiscovery,
    ]);
    Bus::fake();

    $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();

    Bus::assertNotDispatched(BootstrapAccountAnalytics::class);
    Bus::assertNotDispatched(DiscoverAccountPublications::class);
});

test('daily discovery recovers stale bootstraps, bootstraps channels never bootstrapped and leaves delayed retries alone', function (): void {
    $stalePending = SocialAccount::factory()->instagram()->create();
    $staleRunning = SocialAccount::factory()->instagram()->create();
    $publicMastodon = SocialAccount::factory()->mastodon()->create(['scopes' => ['read:accounts', 'write:statuses']]);
    $recentMastodon = SocialAccount::factory()->mastodon()->create();
    $recentPending = SocialAccount::factory()->instagram()->create();
    $rateLimited = SocialAccount::factory()->instagram()->create();
    $awaitingRollout = SocialAccount::factory()->instagram()->create();
    $readyForDiscovery = SocialAccount::factory()->instagram()->create();

    foreach ([
        [$stalePending, SyncStatus::Pending, null, 3],
        [$staleRunning, SyncStatus::Running, null, 3],
        [$publicMastodon, SyncStatus::Running, 'mastodon_reconnect_for_private_history', 3],
        [$recentMastodon, SyncStatus::Running, 'mastodon_reconnect_for_private_history', 1],
        [$recentPending, SyncStatus::Pending, null, 1],
        [$rateLimited, SyncStatus::Running, 'rate_limited', 3],
        [$readyForDiscovery, SyncStatus::Complete, null, 3],
    ] as [$account, $status, $errorCategory, $hoursAgo]) {
        $state = AnalyticsSyncState::factory()->forAccount($account)->create([
            'collector' => SyncCollector::PublicationBackfill,
            'status' => $status,
            'last_error_category' => $errorCategory,
        ]);
        $state->updated_at = now()->subHours($hoursAgo);
        $state->saveQuietly();
    }

    AnalyticsSyncState::factory()->forAccount($readyForDiscovery)->create([
        'collector' => SyncCollector::PublicationDiscovery,
    ]);

    Bus::fake();

    $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();

    expect(Bus::dispatched(BootstrapAccountAnalytics::class)->pluck('socialAccountId')->sort()->values()->all())
        ->toBe(collect([$stalePending->id, $staleRunning->id, $publicMastodon->id, $awaitingRollout->id])->sort()->values()->all());
    Bus::assertDispatched(DiscoverAccountPublications::class, fn ($job): bool => $job->socialAccountId === $readyForDiscovery->id);
    Bus::assertDispatchedTimes(DiscoverAccountPublications::class, 1);
    Bus::assertNotDispatched(BackfillAccountPublications::class);
});

test('bootstrap creates separate backfill and discovery states and dispatches the first page', function (): void {
    Bus::fake();
    CarbonImmutable::setTestNow('2026-09-23 10:00:00 UTC');
    $account = SocialAccount::factory()->instagram()->create();

    (new BootstrapAccountAnalytics($account->id))->handleFor($account->id);

    $backfill = AnalyticsSyncState::query()->where('social_account_id', $account->id)
        ->where('collector', SyncCollector::PublicationBackfill)->firstOrFail();
    $discovery = AnalyticsSyncState::query()->where('social_account_id', $account->id)
        ->where('collector', SyncCollector::PublicationDiscovery)->firstOrFail();

    expect($backfill->status)->toBe(SyncStatus::Pending)
        ->and($backfill->target_since?->toDateString())->toBe('2025-09-23')
        ->and($discovery->status)->toBe(SyncStatus::Pending);
    Bus::assertDispatched(BackfillAccountPublications::class, fn ($job): bool => $job->socialAccountId === $account->id && $job->syncStateId === $backfill->id);
});

test('discovery restarts a public-only Mastodon backfill when its existing grant can read privately again', function (): void {
    $publicScopes = ['read:accounts', 'write:statuses', 'write:media'];
    $account = SocialAccount::factory()->mastodon()->create(['scopes' => ['read', 'write']]);
    $backfill = AnalyticsSyncState::factory()->forAccount($account)->create([
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::Partial,
        'last_error_category' => 'mastodon_reconnect_for_private_history',
    ]);
    Bus::fake();

    config(['trypost.platforms.mastodon.scopes' => $publicScopes]);
    $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();
    Bus::assertNotDispatched(BootstrapAccountAnalytics::class);

    config(['trypost.platforms.mastodon.scopes' => [...$publicScopes, 'read:statuses']]);
    $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();
    Bus::assertDispatched(BootstrapAccountAnalytics::class, fn ($job): bool => $job->socialAccountId === $account->id);

    (new BootstrapAccountAnalytics($account->id))->handle();

    expect($backfill->fresh()->status)->toBe(SyncStatus::Pending);
    Bus::assertDispatched(BackfillAccountPublications::class, fn ($job): bool => $job->syncStateId === $backfill->id);
});

test('bootstrap resumes a failed backfill from its last committed cursor', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::Failed,
        'checkpoint' => ['cursor' => 'last-committed-page', 'revision' => 3, 'seen_count' => 3100],
    ]);

    (new BootstrapAccountAnalytics($account->id))->handleFor($account->id);

    expect($state->fresh()->status)->toBe(SyncStatus::Pending)
        ->and($state->fresh()->checkpoint)->toMatchArray([
            'cursor' => 'last-committed-page',
            'revision' => 3,
            'seen_count' => 3100,
        ]);
    Bus::assertDispatched(BackfillAccountPublications::class, fn ($job): bool => $job->syncStateId === $state->id);
});

test('re-authorizing the same account starts incremental discovery without restarting complete backfill', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $backfill = AnalyticsSyncState::factory()->forAccount($account)->create([
        'status' => SyncStatus::Complete,
    ]);
    $discovery = AnalyticsSyncState::factory()->forAccount($account)->create([
        'collector' => SyncCollector::PublicationDiscovery,
        'status' => SyncStatus::Complete,
        'high_watermark_at' => now('UTC')->subDays(2),
    ]);

    (new BootstrapAccountAnalytics($account->id, true))->handleFor($account->id);

    expect($backfill->fresh()->status)->toBe(SyncStatus::Complete);
    Bus::assertNotDispatched(BackfillAccountPublications::class);
    Bus::assertDispatched(DiscoverAccountPublications::class, fn ($job): bool => $job->syncStateId === $discovery->id);
});

test('x backfill completes when the provider exhausts history regardless of the row count', function (int $previousReadCount): void {
    config()->set('trypost.analytics.x_backfill_limit', 900);
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => 'last-page', 'revision' => 4, 'read_count' => $previousReadCount],
        'target_since' => now()->subYear(),
    ]);
    bindPublicationPage(new PublicationPage([
        new DiscoveredPublication('x-last', now()->subDay(), PublicationContentType::Text),
    ], null, true));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    expect($state->fresh())
        ->status->toBe(SyncStatus::Complete)
        ->last_error_category->toBeNull()
        ->checkpoint->toMatchArray(['cursor' => null, 'read_count' => $previousReadCount + 1])->not->toHaveKey('reserved_reads');
    Bus::assertNotDispatched(BackfillAccountPublications::class);
})->with([
    'well within the budget' => [25],
    'on the last page the budget allows' => [895],
]);

test('x backfill counts provider rows that the collector skips toward the read budget', function (bool $withRootPost): void {
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => 'last-page', 'revision' => 4, 'read_count' => 40],
        'target_since' => now()->subYear(),
    ]);
    $publications = [];
    if ($withRootPost) {
        $publications[] = new DiscoveredPublication('x-root', now()->subDay(), PublicationContentType::Text);
    }
    bindPublicationPage(new PublicationPage($publications, null, true, providerRowCount: 2));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    expect($state->fresh())->status->toBe(SyncStatus::Complete)->checkpoint->toMatchArray(['read_count' => 42])->not->toHaveKey('reserved_reads');
})->with([
    'a post and a skipped reply' => [true],
    'replies only' => [false],
]);

test('x backfill stops at its limit and counts the rows it skipped', function (): void {
    config()->set([
        'trypost.analytics.x_backfill_limit' => 50,
        'trypost.external_posts.import_limit' => 0,
    ]);
    Bus::fake([BackfillAccountPublications::class, CollectPublicationMetrics::class]);
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'collector' => SyncCollector::PublicationBackfill,
    ]);
    $publishedAt = now()->subDay()->toIso8601ZuluString();
    $rows = Collection::range(1, 48)
        ->map(fn (int $id): array => ['id' => (string) $id, 'created_at' => $publishedAt])
        ->push(['id' => '49'])
        ->push(['id' => '50', 'created_at' => $publishedAt, 'referenced_tweets' => [['type' => 'replied_to', 'id' => '51']]])
        ->all();
    fakeXTimeline($account, Http::response([
        'data' => $rows,
        'meta' => ['next_token' => 'older-page'],
    ]));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => Uri::of($request->url())->query()->get('max_results') === '50');
    expect($state->fresh())
        ->status->toBe(SyncStatus::Partial)
        ->last_error_category->toBe('x_backfill_limit')
        ->checkpoint->toMatchArray(['cursor' => null, 'read_count' => 50])->not->toHaveKey('reserved_reads');
    expect(AnalyticsPublication::query()->where('social_account_id', $account->id)->count())->toBe(48);
    Bus::assertDispatchedTimes(CollectPublicationMetrics::class, 48);
    Bus::assertNotDispatched(BackfillAccountPublications::class);
});

test('x backfill only requests the remaining rows when resuming a page', function (): void {
    config()->set('trypost.analytics.x_backfill_limit', 106);
    Bus::fake([BackfillAccountPublications::class, CollectPublicationMetrics::class]);
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'checkpoint' => ['cursor' => 'next-page', 'revision' => 1, 'seen_count' => 100],
    ]);
    $publishedAt = now()->subDay()->toIso8601ZuluString();
    $rows = Collection::range(101, 105)->map(fn (int $id): array => ['id' => (string) $id, 'created_at' => $publishedAt])->all();
    fakeXTimeline($account, Http::response([
        'data' => $rows,
        'meta' => ['next_token' => 'older-page'],
    ]));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request): bool {
        $query = Uri::of($request->url())->query();

        return $query->get('max_results') === '6' && $query->get('pagination_token') === 'next-page';
    });
    expect($state->fresh())
        ->status->toBe(SyncStatus::Partial)
        ->checkpoint->toMatchArray(['cursor' => null, 'read_count' => 105])->not->toHaveKey('reserved_reads');
    Bus::assertNotDispatched(BackfillAccountPublications::class);
});

test('x backfill follows another page while the budget can cover it', function (string $limit, array $pageSizes): void {
    $config = configWith('trypost', ['X_PUBLICATION_BACKFILL_LIMIT' => $limit]);
    config()->set('trypost.analytics', data_get($config, 'analytics'));
    Bus::fake([BackfillAccountPublications::class, CollectPublicationMetrics::class]);
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create();
    $endpoint = config('trypost.platforms.x.api')."/users/{$account->platform_user_id}/tweets?*";
    $publishedAt = now()->subDay()->toIso8601ZuluString();
    $rows = fn (int $first, int $last): array => Collection::range($first, $last)
        ->map(fn (int $id): array => ['id' => (string) $id, 'created_at' => $publishedAt])
        ->all();
    Http::fake([$endpoint => Http::sequence()
        ->push(['data' => $rows(1, 6), 'meta' => ['next_token' => 'next-page']])
        ->push(['data' => $rows(7, 11)])]);

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);
    app()->call([Bus::dispatched(BackfillAccountPublications::class)->sole(), 'handle']);

    Http::assertSentCount(2);
    $queries = Http::recorded()->map(fn (array $pair): array => Uri::of($pair[0]->url())->query()->all());
    expect($queries->pluck('max_results')->all())->toBe($pageSizes)
        ->and($queries->pluck('pagination_token')->all())->toBe([null, 'next-page']);
    expect($state->fresh())
        ->status->toBe(SyncStatus::Complete)
        ->last_error_category->toBeNull()
        ->checkpoint->toMatchArray(['read_count' => 11])->not->toHaveKey('reserved_reads');
})->with([
    'maximum page size and returned rows' => ['105', ['100', '99']],
    'minimum page size at the end of the timeline' => ['11', ['11', '5']],
]);

test('an X backfill keeps its read reservation when saving the page fails', function (): void {
    config()->set('trypost.analytics.x_backfill_limit', 5);
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create();
    $this->mock(UpsertAnalyticsPublication::class)
        ->shouldReceive('external')
        ->once()
        ->andThrow(new RuntimeException('Unable to persist the page'));
    fakeXTimeline($account, Http::response([
        'data' => [['id' => 'received', 'created_at' => now()->subDay()->toIso8601ZuluString()]],
    ]));

    expect(fn () => app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']))
        ->toThrow(RuntimeException::class, 'Unable to persist the page');
    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    Http::assertSentCount(1);
    expect($state->fresh())
        ->status->toBe(SyncStatus::Partial)
        ->last_error_category->toBe('x_backfill_limit')
        ->checkpoint->toMatchArray(['read_count' => 5])->not->toHaveKey('reserved_reads');
});

test('an X backfill keeps the reservation after an unconfirmed connection failure', function (): void {
    config()->set('trypost.analytics.x_backfill_limit', 12);
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'checkpoint' => ['cursor' => 'resume-here', 'revision' => 0, 'read_count' => 7],
    ]);
    fakeXTimeline($account, Http::failedConnection());

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    expect($state->fresh()->chargedBackfillReads())->toBe(12);
    app()->call([Bus::dispatched(BackfillAccountPublications::class)->sole(), 'handle']);

    expect($state->fresh())->status->toBe(SyncStatus::Partial)->checkpoint->toMatchArray(['read_count' => 12])->not->toHaveKey('reserved_reads');
    Bus::assertDispatchedTimes(BackfillAccountPublications::class, 1);
});

test('an X backfill can reuse its reservation after a rejected timeline request', function (int $status, string $category): void {
    config()->set('trypost.analytics.x_backfill_limit', 5);
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create();
    fakeXTimeline($account, Http::sequence()
        ->push([], $status)
        ->push(['data' => [['id' => 'after-retry', 'created_at' => now()->subDay()->toIso8601ZuluString()]]]));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    expect($state->fresh()->last_error_category)->toBe($category)
        ->and($state->fresh()->chargedBackfillReads())->toBe(0);
    app()->call([Bus::dispatched(BackfillAccountPublications::class)->sole(), 'handle']);

    Http::assertSentCount(2);
    expect($state->fresh())->status->toBe(SyncStatus::Complete)->checkpoint->toMatchArray(['read_count' => 1])->not->toHaveKey('reserved_reads');
})->with([
    'rate limited' => [429, 'rate_limited'],
    'provider unavailable' => [503, 'transient'],
]);

test('a late provider rejection cannot release the read reservation of another X backfill attempt', function (): void {
    config()->set('trypost.analytics.x_backfill_limit', 105);
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create();
    $sync = app(AdvanceAnalyticsSyncState::class);
    $first = $sync->begin($state->id, socialAccountId: $account->id);
    $publishedAt = now()->subDay()->toIso8601ZuluString();

    fakeXTimeline($account, function () use ($account, $state, $sync, $first, $publishedAt) {
        $sync->recordFailure($state->id, $first['revision'], 'rate_limited', false, $account->id, releaseReservedReads: true);

        expect($state->fresh())
            ->last_error_category->toBeNull()
            ->checkpoint->toMatchArray(['revision' => $first['revision'] + 1, 'read_count' => 100, 'reserved_reads' => 5]);

        return Http::response(['data' => [['id' => 'second-attempt', 'created_at' => $publishedAt]]]);
    });

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => Uri::of($request->url())->query()->integer('max_results') === 5);
    expect($state->fresh())
        ->status->toBe(SyncStatus::Complete)
        ->checkpoint->toBe(['cursor' => null, 'revision' => $first['revision'] + 1, 'read_count' => 101]);
});

test('x backfill closes without a provider call when its remaining budget is too small', function (string $limit, int $seenCount): void {
    $config = configWith('trypost', ['X_PUBLICATION_BACKFILL_LIMIT' => $limit]);
    config()->set('trypost.analytics', data_get($config, 'analytics'));
    $account = SocialAccount::factory()->x()->create();
    $lastSuccess = $seenCount > 0 ? now()->subHour()->startOfSecond() : null;
    $createdAt = now()->subHours(3)->startOfSecond();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'checkpoint' => ['cursor' => 'next-page', 'revision' => 1, 'seen_count' => $seenCount],
        'last_success_at' => $lastSuccess,
        'created_at' => $createdAt,
    ]);
    Bus::fake([BackfillAccountPublications::class, CollectPublicationMetrics::class]);
    fakeXTimeline($account, Http::response(['data' => []]));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    Http::assertNothingSent();
    expect($state->fresh())
        ->status->toBe(SyncStatus::Partial)
        ->last_error_category->toBe('x_backfill_limit')
        ->checkpoint->toMatchArray(['cursor' => null, 'read_count' => $seenCount])->not->toHaveKey('reserved_reads');
    expect($state->fresh()->last_success_at?->toIso8601String())->toBe($lastSuccess?->toIso8601String());
    $discovery = $account->analyticsSyncStates()->forCollector(SyncCollector::PublicationDiscovery)->sole();
    expect($discovery->high_watermark_at?->equalTo($createdAt))->toBeTrue()
        ->and($discovery->target_since?->equalTo($createdAt))->toBeTrue();
    Bus::assertNotDispatched(BackfillAccountPublications::class);
    Bus::assertNotDispatched(CollectPublicationMetrics::class);
})->with([
    'backfill disabled' => ['0', 0],
    'below the minimum request size' => ['50', 48],
    'limit lowered during the backfill' => ['50', 100],
]);

test('x backfill completes when its final allowed page reaches the history target', function (): void {
    config()->set('trypost.analytics.x_backfill_limit', 5);
    Bus::fake([BackfillAccountPublications::class, CollectPublicationMetrics::class]);
    $account = SocialAccount::factory()->x()->create();
    $target = now()->subDays(365)->startOfSecond();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'target_since' => $target,
    ]);
    $rows = Collection::range(5, 1)->map(fn (int $id): array => ['id' => (string) $id, 'created_at' => $target->addSeconds($id - 1)->toIso8601ZuluString()])->all();
    fakeXTimeline($account, Http::response([
        'data' => $rows,
        'meta' => ['next_token' => 'older-page'],
    ]));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    Http::assertSent(fn (Request $request): bool => Uri::of($request->url())->query()->get('max_results') === '5');
    expect($state->fresh())
        ->status->toBe(SyncStatus::Complete)
        ->last_error_category->toBeNull()
        ->checkpoint->toMatchArray(['read_count' => 5])->not->toHaveKey('reserved_reads');
    Bus::assertNotDispatched(BackfillAccountPublications::class);
});

test('x scheduled discovery keeps its overlap within the history read by a capped backfill', function (): void {
    config()->set([
        'trypost.analytics.x_backfill_limit' => 5,
        'trypost.analytics.discovery_overlap_hours' => 6,
        'trypost.external_posts.import_limit' => 0,
    ]);
    $connectedAt = now('UTC')->startOfDay()->addHours(8);
    $this->travelTo($connectedAt);
    Bus::fake([BackfillAccountPublications::class, DiscoverAccountPublications::class, CollectPublicationMetrics::class, ImportExternalPostMedia::class]);
    $account = SocialAccount::factory()->x()->create();
    (new BootstrapAccountAnalytics($account->id))->handle();
    $backfill = Bus::dispatched(BackfillAccountPublications::class)->sole();

    $oldest = $connectedAt->subHour();
    $latest = $connectedAt->addHours(8);
    $rows = Collection::range(5, 1)->map(fn (int $id): array => [
        'id' => (string) $id,
        'created_at' => $oldest->addMinutes(($id - 1) * 10)->toIso8601ZuluString(),
    ])->all();

    fakeXTimeline($account, Http::sequence()
        ->push(['data' => $rows, 'meta' => ['next_token' => 'older-page']])
        ->push(['data' => [
            ['id' => '6', 'created_at' => $latest->toIso8601ZuluString()],
            ['id' => '7', 'created_at' => $oldest->addMinutes(15)->toIso8601ZuluString()],
        ]])
        ->push(['data' => []]));

    app()->call([$backfill, 'handle']);
    $this->travelTo($connectedAt->addHours(12));
    $this->artisan('analytics:dispatch-publication-discovery', ['--platform' => 'x'])->assertSuccessful();
    $discovery = Bus::dispatched(DiscoverAccountPublications::class)->sole();
    app()->call([$discovery, 'handle']);
    app()->call([new DiscoverAccountPublications($discovery->socialAccountId, $discovery->syncStateId), 'handle']);

    $discoveryRequests = Http::recorded(fn (Request $request): bool => Uri::of($request->url())->query()->integer('max_results') === 100);
    expect($discoveryRequests->map(fn (array $pair): mixed => Uri::of($pair[0]->url())->query()->get('start_time'))->values()->all())
        ->toBe([$oldest->toIso8601ZuluString(), $latest->subHours(6)->toIso8601ZuluString()]);
    expect(AnalyticsPublication::query()->where('social_account_id', $account->id)->whereIn('remote_id', ['6', '7'])->count())->toBe(2)
        ->and(Post::query()->imported()->exists())->toBeFalse();
    Bus::assertDispatchedTimes(BackfillAccountPublications::class, 1);
    Bus::assertNotDispatched(ImportExternalPostMedia::class);
});

test('x scheduled discovery starts when bootstrap was queued with backfill disabled', function (int $connectionAgeDays, bool $queuedBeforeDeploy = false): void {
    config()->set([
        'trypost.analytics.x_backfill_limit' => 0,
        'trypost.external_posts.import_limit' => 1,
    ]);
    $queuedAt = now('UTC')->startOfDay()->addHours(8);
    $this->travelTo($queuedAt);
    Bus::fake([
        BootstrapAccountAnalytics::class,
        BackfillAccountPublications::class,
        DiscoverAccountPublications::class,
        CollectPublicationMetrics::class,
        ImportExternalPostMedia::class,
    ])->serializeAndRestore();
    $account = SocialAccount::factory()->x()->create(['created_at' => $queuedAt->subDays($connectionAgeDays)]);
    $bootstrap = Bus::dispatched(BootstrapAccountAnalytics::class)->sole();
    if ($queuedBeforeDeploy) {
        $queuedJob = $this->mock(Job::class);
        $queuedJob->shouldReceive('payload')->andReturn(['createdAt' => $queuedAt->getTimestamp()]);
        $bootstrap = (new ReflectionClass(BootstrapAccountAnalytics::class))->newInstanceWithoutConstructor();
        $bootstrap->socialAccountId = $account->id;
        $bootstrap->refreshOnTerminal = true;
        $bootstrap->setJob($queuedJob);
    }

    $this->travelTo($queuedAt->addHours(4));
    $bootstrap->handle();
    $backfill = Bus::dispatched(BackfillAccountPublications::class)->sole();
    $this->travelTo($queuedAt->addHours(12));

    fakeXTimeline($account, Http::response(['data' => [
        ['id' => 'newest', 'created_at' => $queuedAt->addHours(8)->toIso8601ZuluString()],
        ['id' => 'while-waiting', 'created_at' => $queuedAt->addHour()->toIso8601ZuluString()],
    ]]));

    app()->call([$backfill, 'handle']);
    Http::assertNothingSent();
    $this->artisan('analytics:dispatch-publication-discovery', ['--platform' => 'x'])->assertSuccessful();
    app()->call([Bus::dispatched(DiscoverAccountPublications::class)->sole(), 'handle']);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => Uri::of($request->url())->query()->get('start_time') === $queuedAt->toIso8601ZuluString());
    expect(AnalyticsPublication::query()->where('social_account_id', $account->id)->count())->toBe(2);
    $post = Post::query()->imported()->sole();
    expect($post->platform_post_id)->toBe('newest');
    Bus::assertDispatchedTimes(ImportExternalPostMedia::class, 1);
    Bus::assertDispatched(ImportExternalPostMedia::class, fn (ImportExternalPostMedia $job): bool => $job->postId === $post->id);
})->with([
    'new channel' => [0],
    'previously connected channel' => [30],
    'job queued before deployment' => [0, true],
]);

test('x reauthorization skips capped backfill and keeps incremental discovery independent of the cap', function (): void {
    config()->set('trypost.analytics.x_backfill_limit', 0);
    Bus::fake([BackfillAccountPublications::class, DiscoverAccountPublications::class]);
    $account = SocialAccount::factory()->x()->create();
    $backfill = AnalyticsSyncState::factory()->forAccount($account)->create([
        'status' => SyncStatus::Partial,
        'last_error_category' => 'x_backfill_limit',
        'checkpoint' => ['cursor' => null, 'revision' => 1, 'seen_count' => 50],
    ]);
    fakeXTimeline($account, Http::response(['data' => []]));

    (new BootstrapAccountAnalytics($account->id, true))->handle();

    Bus::assertNotDispatched(BackfillAccountPublications::class);
    expect($backfill->fresh()->status)->toBe(SyncStatus::Partial);

    app()->call([Bus::dispatched(DiscoverAccountPublications::class)->sole(), 'handle']);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => Uri::of($request->url())->query()->get('max_results') === '100');
});

test('scheduled discovery still paginates and imports Sent for an X channel backfilled before deployment', function (): void {
    config()->set([
        'trypost.analytics.x_backfill_limit' => 0,
        'trypost.external_posts.import_limit' => 2,
    ]);
    $this->freezeTime();
    Bus::fake([BackfillAccountPublications::class, DiscoverAccountPublications::class, CollectPublicationMetrics::class, ImportExternalPostMedia::class]);
    $account = SocialAccount::factory()->x()->create();
    $identity = AnalyticsSyncState::identityFor($account);
    $backfill = AnalyticsSyncState::factory()->create([
        ...$identity,
        'social_account_id' => $account->id,
        'status' => SyncStatus::ProviderLimited,
        'last_error_category' => 'x_timeline_limit',
        'checkpoint' => ['cursor' => null, 'revision' => 9, 'seen_count' => 800],
    ]);
    $watermark = now()->subDay()->startOfSecond();
    $discovery = AnalyticsSyncState::factory()->create([
        ...$identity,
        'social_account_id' => $account->id,
        'collector' => SyncCollector::PublicationDiscovery,
        'status' => SyncStatus::Complete,
        'high_watermark_at' => $watermark,
    ]);
    $newest = $watermark->addHours(12);

    fakeXTimeline($account, Http::sequence()
        ->push([
            'data' => [['id' => 'newest', 'created_at' => $newest->toIso8601ZuluString()]],
            'meta' => ['next_token' => 'next-new-post'],
        ])
        ->push(['data' => [['id' => 'another', 'created_at' => $newest->subHour()->toIso8601ZuluString()]]]));

    $this->artisan('analytics:dispatch-publication-discovery', ['--platform' => 'x'])->assertSuccessful();
    app()->call([Bus::dispatched(DiscoverAccountPublications::class)->sole(), 'handle']);
    app()->call([Bus::dispatched(DiscoverAccountPublications::class)->last(), 'handle']);

    Http::assertSentCount(2);
    $queries = Http::recorded()->map(fn (array $pair): array => Uri::of($pair[0]->url())->query()->all());
    expect($queries->pluck('max_results')->all())->toBe(['100', '100'])
        ->and($queries->pluck('pagination_token')->all())->toBe([null, 'next-new-post'])
        ->and(Post::query()->imported()->pluck('platform_post_id')->sort()->values()->all())->toBe(['another', 'newest'])
        ->and($discovery->fresh()->high_watermark_at?->equalTo($newest))->toBeTrue()
        ->and($backfill->fresh()->checkpoint)->toBe(['cursor' => null, 'revision' => 9, 'seen_count' => 800]);
    Bus::assertNotDispatched(BackfillAccountPublications::class);
    Bus::assertDispatchedTimes(CollectPublicationMetrics::class, 2);
    Bus::assertDispatchedTimes(ImportExternalPostMedia::class, 2);
});

test('restarting a terminal x backfill keeps the budget spent by a legacy checkpoint', function (): void {
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'status' => SyncStatus::ProviderLimited,
        'checkpoint' => ['cursor' => null, 'revision' => 4, 'seen_count' => 800],
    ]);

    $started = app(AdvanceAnalyticsSyncState::class)->begin($state->id, restartTerminal: true);

    expect($started['cursor'])->toBeNull()
        ->and($state->fresh()->status)->toBe(SyncStatus::Running)
        ->and($state->fresh()->checkpoint)->toBe(['cursor' => null, 'revision' => 5, 'read_count' => 800]);
});

test('an X backfill releases its reservation when the connection never reached X', function (int $curlError): void {
    config()->set('trypost.analytics.x_backfill_limit', 12);
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'checkpoint' => ['cursor' => 'resume-here', 'revision' => 0, 'read_count' => 7],
    ]);
    fakeXTimeline($account, fn (Request $request) => Create::rejectionFor(
        new ConnectException('Connection failed', $request->toPsrRequest(), null, ['errno' => $curlError]),
    ));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    expect($state->fresh())
        ->status->toBe(SyncStatus::Running)
        ->last_error_category->toBe('transient')
        ->and($state->fresh()->chargedBackfillReads())->toBe(7);
    Bus::assertDispatchedTimes(BackfillAccountPublications::class, 1);
})->with([
    'host not resolved' => [CURLE_COULDNT_RESOLVE_HOST],
    'connection refused' => [CURLE_COULDNT_CONNECT],
    'TLS handshake failed' => [CURLE_SSL_CONNECT_ERROR],
]);

test('pausing an X backfill mid-page charges its reservation when it resumes', function (): void {
    config()->set('trypost.analytics.x_backfill_limit', 110);
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'checkpoint' => ['cursor' => 'page-b', 'revision' => 0, 'read_count' => 5],
    ]);
    $sync = app(AdvanceAnalyticsSyncState::class);
    $inFlight = $sync->begin($state->id, socialAccountId: $account->id);

    $sync->pause($state->id, $account->id);
    $result = $sync->handle($state->id, $inFlight['revision'], $account, new PublicationPage([
        new DiscoveredPublication('read-before-pause', now('UTC')->subDay(), PublicationContentType::Text),
    ], 'page-c', false, providerRowCount: 2));
    $resumed = $sync->begin($state->id, socialAccountId: $account->id);

    expect($inFlight['page_size'])->toBe(100)
        ->and($result['advanced'])->toBeFalse()
        ->and($resumed)->toMatchArray(['cursor' => 'page-b', 'page_size' => 5])
        ->and($state->fresh()->checkpoint)->toMatchArray(['read_count' => 105, 'reserved_reads' => 5])
        ->and(AnalyticsPublication::query()->where('remote_id', 'read-before-pause')->exists())->toBeTrue();
});

test('an X backfill at the transient retry cap fails and releases only a reservation X never received', function (mixed $response, int $chargedReads): void {
    config()->set('trypost.analytics.x_backfill_limit', 12);
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'checkpoint' => ['cursor' => 'resume-here', 'revision' => 0, 'read_count' => 7],
    ]);
    fakeXTimeline($account, $response);

    app()->call([new BackfillAccountPublications($account->id, $state->id, transientRetries: maxTransientAnalyticsRetries()), 'handle']);

    Bus::assertNotDispatched(BackfillAccountPublications::class);
    expect($state->fresh())
        ->status->toBe(SyncStatus::Failed)
        ->last_error_category->toBe('queue_failed')
        ->and($state->fresh()->chargedBackfillReads())->toBe($chargedReads);
})->with([
    'connection never reached X' => [fn () => fn (Request $request) => Create::rejectionFor(
        new ConnectException('Connection failed', $request->toPsrRequest(), null, ['errno' => CURLE_COULDNT_CONNECT]),
    ), 7],
    'connection lost after the request was sent' => [fn () => Http::failedConnection(), 12],
]);

test('the X backfill limit leaves other networks reading their history', function (): void {
    config()->set('trypost.analytics.x_backfill_limit', 0);
    Bus::fake();
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create();
    bindPublicationPage(new PublicationPage([
        new DiscoveredPublication('instagram-post', now('UTC')->subDay(), PublicationContentType::Image),
    ], 'next-page', false));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    expect($state->fresh())
        ->status->toBe(SyncStatus::Running)
        ->checkpoint->toMatchArray(['cursor' => 'next-page'])->not->toHaveKeys(['read_count', 'reserved_reads'])
        ->and(AnalyticsPublication::query()->where('remote_id', 'instagram-post')->exists())->toBeTrue();
    Bus::assertDispatched(BackfillAccountPublications::class);
});

test('an X backfill releases its reservation when X refuses the timeline for good', function (): void {
    config()->set('trypost.analytics.x_backfill_limit', 50);
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'checkpoint' => ['cursor' => null, 'revision' => 0, 'read_count' => 10],
    ]);
    fakeXTimeline($account, Http::response([], 403));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    expect($state->fresh())
        ->status->toBe(SyncStatus::Failed)
        ->last_error_category->toBe('permission')
        ->and($state->fresh()->chargedBackfillReads())->toBe(10);
    Bus::assertNotDispatched(BackfillAccountPublications::class);
});

test('a capped X backfill keeps its discovery floor until it closes', function (?string $cursor, array $responses): void {
    config()->set([
        'trypost.analytics.x_backfill_limit' => 10,
        'trypost.external_posts.import_limit' => 0,
    ]);
    Bus::fake([BackfillAccountPublications::class, CollectPublicationMetrics::class]);
    $account = SocialAccount::factory()->x()->create();
    $floor = now('UTC')->subHours(2)->startOfSecond();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'checkpoint' => ['cursor' => $cursor, 'revision' => 0, 'discovery_floor_at' => $floor->toIso8601String()],
        'created_at' => $floor->subDay(),
    ]);
    $replies = fn (int $count): array => Collection::range(1, $count)->map(fn (int $id): array => [
        'id' => "reply-{$id}",
        'created_at' => $floor->addMinutes($id)->toIso8601ZuluString(),
        'referenced_tweets' => [['type' => 'replied_to', 'id' => "parent-{$id}"]],
    ])->all();
    $sequence = Http::sequence();
    foreach ($responses as $replyCount) {
        if ($replyCount === 0) {
            $sequence->push(['detail' => 'The pagination_token is invalid'], 400);

            continue;
        }

        $sequence->push(['data' => $replies($replyCount), 'meta' => ['next_token' => 'older-page']]);
    }
    fakeXTimeline($account, $sequence);

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);
    app()->call([Bus::dispatched(BackfillAccountPublications::class)->last(), 'handle']);

    $discovery = $account->analyticsSyncStates()->forCollector(SyncCollector::PublicationDiscovery)->sole();
    expect($state->fresh())
        ->status->toBe(SyncStatus::Partial)
        ->last_error_category->toBe('x_backfill_limit')
        ->and($discovery->target_since?->equalTo($floor))->toBeTrue()
        ->and($discovery->high_watermark_at?->equalTo($floor))->toBeTrue();
})->with([
    'after another page' => [null, [5, 5]],
    'after an invalid cursor reset' => ['expired-cursor', [0, 10]],
]);

test('retrying a partial X backfill keeps the discovery floor of its first run', function (): void {
    Bus::fake([BackfillAccountPublications::class]);
    $account = SocialAccount::factory()->x()->create();
    $floor = now('UTC')->subDays(2)->startOfSecond()->toIso8601String();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'status' => SyncStatus::Partial,
        'last_error_category' => 'invalid_cursor_repeated',
        'checkpoint' => ['cursor' => 'expired', 'revision' => 4, 'read_count' => 10, 'discovery_floor_at' => $floor],
    ]);

    (new BootstrapAccountAnalytics($account->id))->handle();

    expect($state->fresh()->checkpoint)->toBe(['cursor' => null, 'revision' => 4, 'read_count' => 10, 'discovery_floor_at' => $floor]);
    Bus::assertDispatched(BackfillAccountPublications::class);
});

test('a capped X backfill resumed long after it was first queued discovers only from the resume', function (): void {
    config()->set('trypost.analytics.x_backfill_limit', 0);
    $this->freezeTime();
    Bus::fake([BackfillAccountPublications::class, DiscoverAccountPublications::class]);
    $account = SocialAccount::factory()->x()->create();
    $firstQueuedAt = now('UTC')->subDays(90)->startOfSecond();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'status' => SyncStatus::Paused,
        'checkpoint' => ['cursor' => null, 'revision' => 2, 'discovery_floor_at' => $firstQueuedAt->toIso8601String()],
        'created_at' => $firstQueuedAt,
    ]);
    Http::fake();

    (new BootstrapAccountAnalytics($account->id))->handle();
    app()->call([Bus::dispatched(BackfillAccountPublications::class)->sole(), 'handle']);

    Http::assertNothingSent();
    $discovery = $account->analyticsSyncStates()->forCollector(SyncCollector::PublicationDiscovery)->sole();
    expect($state->fresh()->last_error_category)->toBe('x_backfill_limit')
        ->and($discovery->target_since?->equalTo(now()->startOfSecond()))->toBeTrue()
        ->and($discovery->high_watermark_at?->equalTo(now()->startOfSecond()))->toBeTrue();
});

test('a capped X backfill keeps the start of a discovery that already has one', function (): void {
    config()->set('trypost.analytics.x_backfill_limit', 0);
    Bus::fake([BackfillAccountPublications::class]);
    $account = SocialAccount::factory()->x()->create();
    $identity = AnalyticsSyncState::identityFor($account);
    $discoveryStart = now('UTC')->subDays(5)->startOfSecond();
    $discovery = AnalyticsSyncState::factory()->create([
        ...$identity,
        'social_account_id' => $account->id,
        'collector' => SyncCollector::PublicationDiscovery,
        'status' => SyncStatus::Pending,
        'target_since' => $discoveryStart,
    ]);
    $state = AnalyticsSyncState::factory()->create([
        ...$identity,
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => null, 'revision' => 0, 'discovery_floor_at' => now('UTC')->subHour()->toIso8601String()],
    ]);

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    expect($state->fresh()->last_error_category)->toBe('x_backfill_limit')
        ->and($discovery->fresh()->target_since?->equalTo($discoveryStart))->toBeTrue();
});

test('an invalid cursor reset keeps the provider limit and the private history markers', function (): void {
    $account = SocialAccount::factory()->mastodon()->create();
    $watermark = now('UTC')->subDays(3)->startOfSecond()->toIso8601String();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'checkpoint' => [
            'cursor' => 'expired',
            'revision' => 2,
            'had_provider_limit' => true,
            'public_history_only' => true,
            'private_history_watermark_at' => $watermark,
            'run_high_watermark_at' => $watermark,
        ],
    ]);

    expect(app(AdvanceAnalyticsSyncState::class)->resetInvalidCursor($state->id, 2, $account->id))->toBeTrue()
        ->and($state->fresh()->checkpoint)->toEqual([
            'cursor' => null,
            'revision' => 2,
            'had_provider_limit' => true,
            'private_history_watermark_at' => $watermark,
            'public_history_only' => true,
            'invalid_cursor_resets' => 1,
        ]);
});

test('bootstrapping a backfill outside X writes no discovery floor', function (): void {
    Bus::fake([BackfillAccountPublications::class]);
    $account = SocialAccount::factory()->instagram()->create();

    (new BootstrapAccountAnalytics($account->id))->handle();

    expect($account->analyticsSyncStates()->forCollector(SyncCollector::PublicationBackfill)->sole()->checkpoint)
        ->toEqual(['cursor' => null, 'revision' => 0]);
    Bus::assertDispatched(BackfillAccountPublications::class);
});

test('bootstrap leaves the checkpoint of a finished X backfill untouched', function (): void {
    Bus::fake([BackfillAccountPublications::class, DiscoverAccountPublications::class]);
    $account = SocialAccount::factory()->x()->create();
    $checkpoint = ['cursor' => null, 'revision' => 3];
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'status' => SyncStatus::Complete,
        'checkpoint' => $checkpoint,
    ]);

    (new BootstrapAccountAnalytics($account->id))->handle();

    expect($state->fresh()->checkpoint)->toEqual($checkpoint);
    Bus::assertNotDispatched(BackfillAccountPublications::class);
});

test('a finished backfill gives a legacy discovery row its identity', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->instagram()->create();
    $discovery = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'collector' => SyncCollector::PublicationDiscovery,
    ]);
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'checkpoint' => ['cursor' => 'last-page', 'revision' => 0],
    ]);
    bindPublicationPage(new PublicationPage([], null, true));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    expect($discovery->fresh()->toArray())->toMatchArray(AnalyticsSyncState::identityFor($account));
});

test('a stored cursor that is not a provider token starts the backfill from the first page', function (mixed $cursor): void {
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'checkpoint' => ['cursor' => $cursor, 'revision' => 0],
    ]);

    expect(app(AdvanceAnalyticsSyncState::class)->begin($state->id)['cursor'])->toBeNull();
})->with([
    'empty' => [''],
    'numeric' => [1234],
]);

test('an X page started before read counts existed adds its rows to the legacy count', function (): void {
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'checkpoint' => ['cursor' => 'next-page', 'revision' => 1, 'seen_count' => 40],
    ]);

    app(AdvanceAnalyticsSyncState::class)->handle($state->id, 1, $account, new PublicationPage([], 'older-page', false, providerRowCount: 2));

    expect($state->fresh())
        ->status->toBe(SyncStatus::Running)
        ->checkpoint->toMatchArray(['cursor' => 'older-page', 'read_count' => 42]);
});

test('a backfill job persists one page then advances its cursor and dispatches continuation', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => null, 'revision' => 0],
        'target_since' => CarbonImmutable::parse('2025-09-23', 'UTC'),
    ]);
    bindPublicationPage(new PublicationPage([
        new DiscoveredPublication(
            providerPostId: 'native-1',
            publishedAt: CarbonImmutable::parse('2026-08-01', 'UTC'),
            contentType: PublicationContentType::Image,
        ),
    ], 'next-page', false));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    expect(AnalyticsPublication::query()->where('remote_id', 'native-1')->exists())->toBeTrue()
        ->and($state->fresh()->checkpoint)->toMatchArray(['cursor' => 'next-page', 'revision' => 1])
        ->and($state->fresh()->status)->toBe(SyncStatus::Running);
    Bus::assertDispatched(BackfillAccountPublications::class, fn ($job): bool => $job->socialAccountId === $account->id && $job->syncStateId === $state->id);
});

test('a paused history backfill retains its cursor and resumes once the scope is available', function (): void {
    Http::fake([
        config('trypost.platforms.tiktok.api').'/video/list/*' => Http::response([
            'data' => [
                'videos' => [['id' => 'older-post', 'create_time' => now()->subMonth()->timestamp]],
                'has_more' => false,
            ],
            'error' => ['code' => 'ok'],
        ]),
    ]);
    $scopes = ['user.info.basic', 'video.publish', 'video.upload'];
    $account = SocialAccount::factory()->create([
        'platform' => Platform::TikTok,
        'scopes' => [...$scopes, 'video.list'],
        'token_expires_at' => now()->addDay(),
    ]);
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::Running,
        'checkpoint' => ['cursor' => '1234', 'revision' => 2],
        'last_success_at' => null,
        'last_error_category' => 'rate_limited',
    ]);
    $job = new BackfillAccountPublications($account->id, $state->id);
    Bus::fake();

    config(['trypost.platforms.tiktok.scopes' => $scopes]);
    app()->call([$job, 'handle']);
    Http::assertNothingSent();
    $job->failed(new RuntimeException('Late queue failure'));
    expect($state->fresh())
        ->status->toBe(SyncStatus::Paused)
        ->checkpoint->toBe(['cursor' => '1234', 'revision' => 3])
        ->last_error_category->toBeNull()
        ->last_success_at->toBeNull();

    $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();
    Bus::assertNotDispatched(BootstrapAccountAnalytics::class);

    config(['trypost.platforms.tiktok.scopes' => [...$scopes, 'video.list']]);
    $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();
    Bus::assertDispatched(BootstrapAccountAnalytics::class, fn ($job): bool => $job->socialAccountId === $account->id);
    (new BootstrapAccountAnalytics($account->id))->handle();
    Bus::assertDispatched(BackfillAccountPublications::class, fn ($job): bool => $job->syncStateId === $state->id);

    app()->call([$job, 'handle']);

    expect($state->fresh()->status)->toBe(SyncStatus::Complete)
        ->and(AnalyticsPublication::query()->where('remote_id', 'older-post')->exists())->toBeTrue();
    Http::assertSentCount(1);
    Http::assertSent(fn ($request): bool => data_get($request->data(), 'cursor') === 1234);
});

test('bootstrapping an account without history permissions leaves its backfill paused without dispatching it', function (): void {
    config(['trypost.platforms.tiktok.scopes' => ['user.info.basic', 'video.publish', 'video.upload']]);
    $account = SocialAccount::factory()->tiktok()->create();
    Bus::fake();

    (new BootstrapAccountAnalytics($account->id))->handle();

    $backfill = $account->analyticsSyncStates()->forCollector(SyncCollector::PublicationBackfill)->sole();
    expect($backfill->status)->toBe(SyncStatus::Paused);
    Bus::assertNotDispatched(BackfillAccountPublications::class);
});

test('a publication page resolves the account identity once for every post', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'target_since' => CarbonImmutable::parse('2025-09-23', 'UTC'),
    ]);
    $page = new PublicationPage([
        new DiscoveredPublication('native-1', CarbonImmutable::parse('2026-08-01', 'UTC'), PublicationContentType::Image),
        new DiscoveredPublication('native-2', CarbonImmutable::parse('2026-08-02', 'UTC'), PublicationContentType::Image),
    ], null, true);

    $keys = Mockery::mock(ResolveAnalyticsAccountKey::class);
    $keys->shouldReceive('for')->once()->with(Mockery::on(fn (SocialAccount $model): bool => $model->id === $account->id))
        ->andReturn($account->id);
    app()->instance(ResolveAnalyticsAccountKey::class, $keys);

    $sync = app(AdvanceAnalyticsSyncState::class);
    $capture = $sync->begin($state->id);
    $sync->handle($state->id, $capture['revision'], $account, $page);

    expect(AnalyticsPublication::query()->where('social_account_key', $account->id)->count())->toBe(2);
});

test('backfill records truthful terminal coverage and initializes discovery high water', function (PublicationPage $page, SyncStatus $expectedStatus, ?string $reason): void {
    Bus::fake();
    $account = SocialAccount::factory()->mastodon()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => null, 'revision' => 0],
        'target_since' => CarbonImmutable::parse('2025-09-23', 'UTC'),
    ]);
    bindPublicationPage($page);

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    expect($state->fresh()->status)->toBe($expectedStatus)
        ->and($state->fresh()->last_error_category)->toBe($reason);
    $discovery = AnalyticsSyncState::query()->where('social_account_id', $account->id)
        ->where('collector', SyncCollector::PublicationDiscovery)->firstOrFail();
    expect($discovery->high_watermark_at)->not->toBeNull();
    Bus::assertNotDispatched(BackfillAccountPublications::class);
})->with([
    'exhausted' => [new PublicationPage([], null, true), SyncStatus::Complete, null],
    'provider limited' => [new PublicationPage([], null, true, true), SyncStatus::ProviderLimited, 'provider_limited'],
    'partial permission' => [new PublicationPage([], null, true, false, 'mastodon_reconnect_for_private_history'), SyncStatus::Partial, 'mastodon_reconnect_for_private_history'],
]);

test('reaching the 365 day target stops pagination even when the provider has another cursor', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->instagram()->create();
    $target = CarbonImmutable::parse('2025-09-23', 'UTC');
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => 'older', 'revision' => 0],
        'target_since' => $target,
    ]);
    bindPublicationPage(new PublicationPage([
        new DiscoveredPublication('boundary-post', $target, PublicationContentType::Image),
    ], 'even-older', false));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    expect($state->fresh()->status)->toBe(SyncStatus::Complete)
        ->and(data_get($state->fresh()->checkpoint, 'cursor'))->toBeNull();
    Bus::assertNotDispatched(BackfillAccountPublications::class);
});

test('a limited page still advances to older pages and preserves its coverage warning', function (): void {
    $account = SocialAccount::factory()->mastodon()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'target_since' => CarbonImmutable::parse('2025-09-23', 'UTC'),
    ]);
    $sync = app(AdvanceAnalyticsSyncState::class);
    $first = $sync->begin($state->id);

    $result = $sync->handle($state->id, $first['revision'], $account, new PublicationPage([], 'older', false, true));

    expect($result)->toBe(['advanced' => true, 'terminal' => false])
        ->and($state->fresh()->status)->toBe(SyncStatus::Running)
        ->and($state->fresh()->checkpoint)->toMatchArray(['cursor' => 'older', 'had_provider_limit' => true]);

    $second = $sync->begin($state->id);
    expect($second['cursor'])->toBe('older');
    $sync->handle($state->id, $second['revision'], $account, new PublicationPage([
        new DiscoveredPublication('older-post', CarbonImmutable::parse('2026-01-01', 'UTC'), PublicationContentType::Image),
    ], null, true));

    expect($state->fresh()->status)->toBe(SyncStatus::ProviderLimited)
        ->and(AnalyticsPublication::query()->where('remote_id', 'older-post')->exists())->toBeTrue();
});

test('an unordered provider keeps paging even when a publication lands on the cutoff', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->create(['platform' => Platform::Pinterest]);
    $target = CarbonImmutable::parse('2025-09-23', 'UTC');
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => null, 'revision' => 0],
        'target_since' => $target,
    ]);
    bindPublicationPage(new PublicationPage(
        [new DiscoveredPublication('boundary-pin', $target, PublicationContentType::Image)],
        'pin-next',
        false,
        canStopAtTarget: false,
    ));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    expect($state->fresh()->status)->toBe(SyncStatus::Running)
        ->and(data_get($state->fresh()->checkpoint, 'cursor'))->toBe('pin-next');
    Bus::assertDispatched(BackfillAccountPublications::class);
});

test('a stale page can reconcile facts but cannot move the current cursor backwards', function (): void {
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => 'page-a', 'revision' => 0, 'seen_count' => 100],
    ]);
    $sync = app(AdvanceAnalyticsSyncState::class);
    $first = $sync->begin($state->id);
    $second = $sync->begin($state->id);

    $result = $sync->handle($state->id, $first['revision'], $account, new PublicationPage([
        new DiscoveredPublication(
            'stale-fact',
            now('UTC')->subMonth(),
            PublicationContentType::Text,
        ),
    ], 'stale-next', false));

    expect($result['advanced'])->toBeFalse()
        ->and($state->fresh()->checkpoint)->toMatchArray([
            'cursor' => 'page-a',
            'revision' => $second['revision'],
            'read_count' => 100,
        ])
        ->and(AnalyticsPublication::query()->where('remote_id', 'stale-fact')->exists())->toBeTrue();
});

function bindFailingPublicationPage(SocialAccount $account, Throwable $failure): void
{
    $collector = Mockery::mock(AbstractPublicationHistoryCollector::class);
    $collector->shouldReceive('page')->once()->withArgs(
        fn (SocialAccount $received, ?string $cursor): bool => $received->is($account) && $cursor === 'resume-here',
    )->andThrow($failure);
    $factory = Mockery::mock(PublicationHistoryCollectorFactory::class);
    $factory->shouldReceive('for')->once()->andReturn($collector);
    app()->instance(PublicationHistoryCollectorFactory::class, $factory);
}

test('a transient failure dispatches a delayed retry and preserves the cursor', function (Throwable $failure): void {
    Bus::fake();
    Exceptions::fake();
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => 'resume-here', 'revision' => 0],
    ]);
    bindFailingPublicationPage($account, $failure);

    expect($state->fresh()->status)->toBe(SyncStatus::Pending);

    $job = (new BackfillAccountPublications($account->id, $state->id))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    $job->assertNotReleased();
    Bus::assertDispatched(BackfillAccountPublications::class, fn (BackfillAccountPublications $retry): bool => $retry->syncStateId === $state->id
        && $retry->transientRetries === 1
        && $retry->delay === 300);
    Exceptions::assertNothingReported();
    expect(data_get($state->fresh()->checkpoint, 'cursor'))->toBe('resume-here')
        ->and($state->fresh()->status)->toBe(SyncStatus::Running)
        ->and($state->fresh()->last_error_category)->toBe('transient');
})->with([
    'provider 5xx' => fn () => new AnalyticsCollectionException(CollectionError::Transient, 'publication history collection failed with HTTP 503'),
    'connection reset' => fn () => new ConnectionException('cURL error 56: Recv failure: Connection reset by peer'),
]);

test('a rate limited failure waits for the provider retry time when it is later than the backoff', function (): void {
    Bus::fake();
    $this->travelTo(CarbonImmutable::parse('2026-10-07 12:00:00', 'UTC'));
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => 'resume-here', 'revision' => 0],
    ]);
    bindFailingPublicationPage($account, new AnalyticsCollectionException(CollectionError::RateLimited, 'slow down', CarbonImmutable::now()->addMinutes(20)));

    Log::spy();

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    Bus::assertDispatched(BackfillAccountPublications::class, fn (BackfillAccountPublications $retry): bool => $retry->delay === 1200);
    expect($state->fresh()->last_error_category)->toBe('rate_limited');
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $message === 'analytics.collection'
        && data_get($context, 'category') === 'rate_limited'
        && data_get($context, 'retry_at') === CarbonImmutable::now('UTC')->addSeconds(1200)->toIso8601String())->once();
});

test('a provider retry time beyond the end of the day is capped at the end of the day', function (): void {
    Bus::fake();
    $this->travelTo(CarbonImmutable::parse('2026-10-07 12:00:00', 'UTC'));
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => 'resume-here', 'revision' => 0],
    ]);
    bindFailingPublicationPage($account, new AnalyticsCollectionException(CollectionError::RateLimited, 'slow down', CarbonImmutable::now('UTC')->addDays(30)));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    Bus::assertDispatched(BackfillAccountPublications::class, fn (BackfillAccountPublications $retry): bool => $retry->delay === 43200);
});

test('a provider retry time later than the backoff but within the day is honoured', function (): void {
    Bus::fake();
    $this->travelTo(CarbonImmutable::parse('2026-10-07 12:00:00', 'UTC'));
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => 'resume-here', 'revision' => 0],
    ]);
    bindFailingPublicationPage($account, new AnalyticsCollectionException(CollectionError::RateLimited, 'slow down', CarbonImmutable::now('UTC')->addHours(6)));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    Bus::assertDispatched(BackfillAccountPublications::class, fn (BackfillAccountPublications $retry): bool => $retry->delay === 21600);
});

test('a job queued before the retry counter existed still retries a transient failure', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => 'resume-here', 'revision' => 0],
    ]);
    bindFailingPublicationPage($account, new AnalyticsCollectionException(CollectionError::Transient, 'temporary'));

    $queuedBeforeDeploy = (new ReflectionClass(BackfillAccountPublications::class))->newInstanceWithoutConstructor();
    $queuedBeforeDeploy->socialAccountId = $account->id;
    $queuedBeforeDeploy->syncStateId = $state->id;

    app()->call([$queuedBeforeDeploy, 'handle']);

    Bus::assertDispatched(BackfillAccountPublications::class, fn (BackfillAccountPublications $retry): bool => $retry->transientRetries === 1);
});

test('the transient backoff follows our own retry counter', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => 'resume-here', 'revision' => 0],
    ]);
    bindFailingPublicationPage($account, new AnalyticsCollectionException(CollectionError::Transient, 'temporary'));

    app()->call([new BackfillAccountPublications($account->id, $state->id, transientRetries: 2), 'handle']);

    Bus::assertDispatched(BackfillAccountPublications::class, fn (BackfillAccountPublications $retry): bool => $retry->transientRetries === 3
        && $retry->delay === 7200);
});

test('middleware releases do not consume the transient retry cap', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => 'resume-here', 'revision' => 0],
    ]);
    bindFailingPublicationPage($account, new AnalyticsCollectionException(CollectionError::Transient, 'temporary'));

    $job = (new BackfillAccountPublications($account->id, $state->id))->withFakeQueueInteractions();
    $job->job->attempts = 9;
    app()->call([$job, 'handle']);

    Bus::assertDispatched(BackfillAccountPublications::class, fn (BackfillAccountPublications $retry): bool => $retry->transientRetries === 1
        && $retry->delay === 300);
    expect($state->fresh()->status)->toBe(SyncStatus::Running);
});

function maxTransientAnalyticsRetries(): int
{
    return (new ReflectionClassConstant(AbstractPublicationSync::class, 'MAX_TRANSIENT_RETRIES'))->getValue();
}

test('the last transient retry below the cap is still dispatched', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => 'resume-here', 'revision' => 0],
    ]);
    bindFailingPublicationPage($account, new AnalyticsCollectionException(CollectionError::Transient, 'temporary'));

    app()->call([new BackfillAccountPublications($account->id, $state->id, transientRetries: maxTransientAnalyticsRetries() - 1), 'handle']);

    Bus::assertDispatched(BackfillAccountPublications::class, fn (BackfillAccountPublications $retry): bool => $retry->transientRetries === maxTransientAnalyticsRetries());
    expect($state->fresh()->status)->toBe(SyncStatus::Running);
});

test('a transient failure at the retry cap fails the sync so the scheduler restarts it', function (): void {
    Bus::fake();
    Exceptions::fake();
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => 'resume-here', 'revision' => 0],
    ]);
    bindFailingPublicationPage($account, new AnalyticsCollectionException(CollectionError::Transient, 'temporary'));

    $job = (new BackfillAccountPublications($account->id, $state->id, transientRetries: maxTransientAnalyticsRetries()))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    $job->assertNotReleased();
    Bus::assertNotDispatched(BackfillAccountPublications::class);
    Exceptions::assertNothingReported();
    expect(data_get($state->fresh()->checkpoint, 'cursor'))->toBe('resume-here')
        ->and($state->fresh()->status)->toBe(SyncStatus::Failed)
        ->and($state->fresh()->last_error_category)->toBe('queue_failed');

    $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();

    Bus::assertDispatched(BootstrapAccountAnalytics::class, fn (BootstrapAccountAnalytics $job): bool => $job->socialAccountId === $account->id);
});

test('an invalid X cursor resets pagination without restoring spent reads', function (): void {
    config()->set('trypost.analytics.x_backfill_limit', 850);
    Bus::fake([BackfillAccountPublications::class, CollectPublicationMetrics::class]);
    $account = SocialAccount::factory()->x()->create();
    $target = now('UTC')->subYear()->startOfSecond();
    $oldest = $target->addMonthNoOverflow();
    $publishedAt = $oldest->addMonthNoOverflow()->toIso8601ZuluString();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => 'expired-cursor', 'revision' => 4, 'seen_count' => 15, 'read_count' => 795],
        'target_since' => $target,
        'oldest_reached_at' => $oldest,
    ]);
    $rows = Collection::range(1, 5)->map(fn (int $id): array => ['id' => (string) $id, 'created_at' => $publishedAt])->all();
    fakeXTimeline($account, Http::sequence()
        ->push(['detail' => 'The pagination_token is invalid'], 400)
        ->push(['data' => $rows]));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);
    app()->call([Bus::dispatched(BackfillAccountPublications::class)->sole(), 'handle']);

    Http::assertSentCount(2);
    $queries = Http::recorded()->map(fn (array $pair): array => Uri::of($pair[0]->url())->query()->all());
    expect($queries->pluck('max_results')->all())->toBe(['55', '55'])
        ->and($queries->pluck('pagination_token')->all())->toBe(['expired-cursor', null]);
    $completed = $state->fresh();
    expect($completed->status)->toBe(SyncStatus::Complete)
        ->and($completed->target_since?->equalTo($target))->toBeTrue()
        ->and($completed->oldest_reached_at?->equalTo($oldest))->toBeTrue()
        ->and($completed->checkpoint)->toMatchArray(['cursor' => null, 'read_count' => 800])->not->toHaveKey('reserved_reads');
});

test('a second invalid cursor stops the same backfill instead of looping forever', function (): void {
    config()->set('trypost.analytics.x_backfill_limit', 50);
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => 'bad-page', 'revision' => 0, 'invalid_cursor_resets' => 1],
    ]);
    $sync = app(AdvanceAnalyticsSyncState::class);
    $capture = $sync->begin($state->id);

    expect($capture['page_size'])->toBe(50)
        ->and($sync->resetInvalidCursor($state->id, $capture['revision'], $account->id))->toBeFalse()
        ->and($state->fresh()->status)->toBe(SyncStatus::Partial)
        ->and($state->fresh()->last_error_category)->toBe('invalid_cursor_repeated')
        ->and($state->fresh()->chargedBackfillReads())->toBe(0);
});

test('retrying an interrupted X backfill preserves the rows already read', function (): void {
    Bus::fake([BackfillAccountPublications::class]);
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'status' => SyncStatus::Partial,
        'last_error_category' => 'invalid_cursor_repeated',
        'checkpoint' => ['cursor' => 'expired', 'revision' => 4, 'seen_count' => 35],
    ]);

    (new BootstrapAccountAnalytics($account->id))->handle();

    expect($state->fresh()->checkpoint)->toMatchArray(['cursor' => null, 'read_count' => 35]);
    Bus::assertDispatched(BackfillAccountPublications::class);
});

test('an expired cursor after reconnect preserves imported history instead of rereading it', function (): void {
    config()->set('trypost.analytics.x_backfill_limit', 200);
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $newest = now('UTC')->subDay()->startOfSecond();
    $oldest = $newest->subDays(20);
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'status' => SyncStatus::Running,
        'checkpoint' => ['cursor' => 'expired-after-disconnect', 'revision' => 4, 'seen_count' => 100, 'read_count' => 175],
        'oldest_reached_at' => $oldest,
        'high_watermark_at' => $newest,
    ]);
    $account->delete();
    $replacement = SocialAccount::factory()->x()->create([
        'workspace_id' => $account->workspace_id,
        'platform_user_id' => $account->platform_user_id,
    ]);
    (new BootstrapAccountAnalytics($replacement->id))->handleFor($replacement->id);
    Bus::fake();

    fakeXTimeline($replacement, Http::response([
        'detail' => 'The pagination_token is invalid',
    ], 400));

    app()->call([new BackfillAccountPublications($replacement->id, $state->id), 'handle']);

    $discovery = AnalyticsSyncState::query()->where('social_account_id', $replacement->id)
        ->forCollector(SyncCollector::PublicationDiscovery)->firstOrFail();

    Http::assertSent(function (Request $request): bool {
        $query = Uri::of($request->url())->query();

        return $query->integer('max_results') === 25 && $query->get('pagination_token') === 'expired-after-disconnect';
    });
    expect($state->fresh()->status)->toBe(SyncStatus::Partial)
        ->and($state->fresh()->last_error_category)->toBe('reconnect_cursor_expired')
        ->and($state->fresh()->oldest_reached_at?->equalTo($oldest))->toBeTrue()
        ->and($state->fresh()->checkpoint)->toMatchArray(['cursor' => null, 'read_count' => 175])
        ->and($state->fresh()->chargedBackfillReads())->toBe(175)
        ->and($discovery->high_watermark_at?->equalTo($newest))->toBeTrue();
    Bus::assertNotDispatched(BackfillAccountPublications::class);
    Bus::assertDispatched(DiscoverAccountPublications::class, fn ($job): bool => $job->syncStateId === $discovery->id);
});

test('daily discovery is suppressed during backfill and resumes after terminal state', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->instagram()->create();
    AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::Running,
    ]);
    $discovery = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'collector' => SyncCollector::PublicationDiscovery,
        'status' => SyncStatus::Pending,
        'high_watermark_at' => CarbonImmutable::parse('2026-09-20 12:00:00', 'UTC'),
    ]);

    $job = new DiscoverAccountPublications($account->id, $discovery->id);
    app()->call([$job, 'handle']);
    expect($discovery->fresh()->status)->toBe(SyncStatus::Pending);

    AnalyticsSyncState::query()->where('social_account_id', $account->id)
        ->where('collector', SyncCollector::PublicationBackfill)
        ->update(['status' => SyncStatus::Complete]);
    $collector = Mockery::mock(AbstractPublicationHistoryCollector::class);
    $collector->shouldReceive('page')->once()->withArgs(
        fn (SocialAccount $received, ?string $cursor, CarbonImmutable $cutoff): bool => $received->is($account)
            && $cursor === null
            && $cutoff->equalTo(CarbonImmutable::parse('2026-09-20 06:00:00', 'UTC')),
    )->andReturn(new PublicationPage([], null, true));
    $factory = Mockery::mock(PublicationHistoryCollectorFactory::class);
    $factory->shouldReceive('for')->once()->andReturn($collector);
    app()->instance(PublicationHistoryCollectorFactory::class, $factory);
    app()->call([$job, 'handle']);

    expect($discovery->fresh()->status)->toBe(SyncStatus::Complete)
        ->and($discovery->fresh()->last_success_at)->not->toBeNull();
});

test('deleting an account detaches its sync state and retains publication history', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create(['social_account_id' => $account->id]);
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
    ]);

    $account->delete();

    expect($state->fresh())->not->toBeNull()
        ->and($state->fresh()->social_account_id)->toBeNull()
        ->and($publication->fresh())->not->toBeNull()
        ->and($publication->fresh()->social_account_id)->toBeNull();
});

test('reconnecting the same identity reuses completed history and discovers only newer posts', function (Platform $platform, Platform $reconnectedPlatform): void {
    Bus::fake();
    $account = SocialAccount::factory()->create(['platform' => $platform]);
    $backfill = AnalyticsSyncState::factory()->forAccount($account)->create([
        'status' => SyncStatus::Complete,
        'high_watermark_at' => CarbonImmutable::parse('2026-09-20 12:00:00', 'UTC'),
    ]);
    $discovery = AnalyticsSyncState::factory()->forAccount($account)->create([
        'collector' => SyncCollector::PublicationDiscovery,
        'status' => SyncStatus::Complete,
        'high_watermark_at' => CarbonImmutable::parse('2026-09-20 12:00:00', 'UTC'),
    ]);
    $oldPublication = AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => $account->id,
        'social_account_key' => $account->id,
        'network' => $platform->network(),
        'platform_user_id' => $account->platform_user_id,
        'platform' => $platform,
        'remote_id' => 'before-disconnect',
    ]);

    $account->delete();
    $replacement = SocialAccount::factory()->create([
        'workspace_id' => $account->workspace_id,
        'platform' => $reconnectedPlatform,
        'platform_user_id' => $account->platform_user_id,
    ]);

    (new BootstrapAccountAnalytics($replacement->id))->handleFor($replacement->id);

    expect($backfill->fresh()->social_account_id)->toBe($replacement->id)
        ->and($backfill->fresh()->status)->toBe(SyncStatus::Complete)
        ->and($discovery->fresh()->social_account_id)->toBe($replacement->id)
        ->and($oldPublication->fresh()->social_account_id)->toBe(
            $platform === $reconnectedPlatform ? $replacement->id : null,
        );
    Bus::assertNotDispatched(BackfillAccountPublications::class);
    Bus::assertDispatched(DiscoverAccountPublications::class, fn ($job): bool => $job->socialAccountId === $replacement->id && $job->syncStateId === $discovery->id);

    $collector = Mockery::mock(AbstractPublicationHistoryCollector::class);
    $collector->shouldReceive('page')->once()->withArgs(
        fn (SocialAccount $received, ?string $cursor, CarbonImmutable $cutoff): bool => $received->is($replacement)
            && $cursor === null
            && $cutoff->equalTo(CarbonImmutable::parse('2026-09-20 06:00:00', 'UTC')),
    )->andReturn(new PublicationPage([
        new DiscoveredPublication('after-reconnect', CarbonImmutable::parse('2026-09-22 12:00:00', 'UTC'), PublicationContentType::Text),
    ], null, true));
    $factory = Mockery::mock(PublicationHistoryCollectorFactory::class);
    $factory->shouldReceive('for')->once()->andReturn($collector);
    app()->instance(PublicationHistoryCollectorFactory::class, $factory);
    app()->call([new DiscoverAccountPublications($replacement->id, $discovery->id), 'handle']);

    expect(AnalyticsPublication::query()->where('workspace_id', $replacement->workspace_id)->count())->toBe(2)
        ->and(AnalyticsPublication::query()->where('remote_id', 'after-reconnect')->value('social_account_key'))->toBe($account->id);
})->with([
    'x' => [Platform::X, Platform::X],
    'instagram' => [Platform::Instagram, Platform::Instagram],
    'instagram via facebook' => [Platform::Instagram, Platform::InstagramFacebook],
]);

test('reconnecting during backfill resumes its cursor instead of starting from the first page', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'status' => SyncStatus::Running,
        'checkpoint' => ['cursor' => 'next-page', 'revision' => 4, 'seen_count' => 200],
    ]);

    $account->delete();
    $replacement = SocialAccount::factory()->x()->create([
        'workspace_id' => $account->workspace_id,
        'platform_user_id' => $account->platform_user_id,
    ]);

    (new BootstrapAccountAnalytics($replacement->id))->handleFor($replacement->id);

    expect($state->fresh()->social_account_id)->toBe($replacement->id)
        ->and($state->fresh()->status)->toBe(SyncStatus::Pending)
        ->and($state->fresh()->checkpoint)->toMatchArray(['cursor' => 'next-page', 'revision' => 5, 'seen_count' => 200]);
    Bus::assertDispatched(BackfillAccountPublications::class, fn ($job): bool => $job->socialAccountId === $replacement->id && $job->syncStateId === $state->id);
    expect(app(AdvanceAnalyticsSyncState::class)->begin($state->id, socialAccountId: $account->id))->toBeNull();
});

test('reconnecting during an X page charges the pending reservation before the next page', function (): void {
    config()->set('trypost.analytics.x_backfill_limit', 60);
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'status' => SyncStatus::Running,
        'checkpoint' => ['cursor' => 'next-page', 'revision' => 4, 'read_count' => 20, 'reserved_reads' => 30],
    ]);
    $account->delete();
    $replacement = SocialAccount::factory()->x()->create([
        'workspace_id' => $account->workspace_id,
        'platform_user_id' => $account->platform_user_id,
    ]);

    (new BootstrapAccountAnalytics($replacement->id))->handleFor($replacement->id);
    $capture = app(AdvanceAnalyticsSyncState::class)->begin($state->id, socialAccountId: $replacement->id);

    expect($capture)->toMatchArray(['cursor' => 'next-page', 'page_size' => 10])
        ->and($state->fresh()->checkpoint)->toMatchArray(['read_count' => 50, 'reserved_reads' => 10])->not->toHaveKey('discovery_floor_at');
});

test('a page fetched by the disconnected account cannot advance the rebound checkpoint', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'status' => SyncStatus::Running,
        'checkpoint' => ['cursor' => 'next-page', 'revision' => 4, 'seen_count' => 100],
    ]);
    $account->delete();
    $replacement = SocialAccount::factory()->x()->create([
        'workspace_id' => $account->workspace_id,
        'platform_user_id' => $account->platform_user_id,
    ]);
    (new BootstrapAccountAnalytics($replacement->id))->handleFor($replacement->id);

    $result = app(AdvanceAnalyticsSyncState::class)->handle(
        $state->id,
        4,
        $account,
        new PublicationPage([
            new DiscoveredPublication('stale-post', CarbonImmutable::parse('2026-09-01', 'UTC'), PublicationContentType::Text),
        ], null, true),
    );

    expect($result)->toBe(['advanced' => false, 'terminal' => true])
        ->and($state->fresh()->checkpoint)->toMatchArray(['cursor' => 'next-page', 'revision' => 5, 'seen_count' => 100])
        ->and(AnalyticsPublication::query()->where('remote_id', 'stale-post')->exists())->toBeFalse();
});

test('a different account identity cannot inherit another accounts checkpoint', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'status' => SyncStatus::Complete,
    ]);
    $account->delete();
    $other = SocialAccount::factory()->x()->create([
        'workspace_id' => $account->workspace_id,
        'platform_user_id' => 'different-x-user',
    ]);

    (new BootstrapAccountAnalytics($other->id))->handleFor($other->id);

    $otherBackfill = AnalyticsSyncState::query()
        ->where('social_account_id', $other->id)
        ->forCollector(SyncCollector::PublicationBackfill)
        ->firstOrFail();

    expect($state->fresh()->social_account_id)->toBeNull()
        ->and($otherBackfill->id)->not->toBe($state->id)
        ->and($otherBackfill->status)->toBe(SyncStatus::Pending);
    Bus::assertDispatched(BackfillAccountPublications::class, fn ($job): bool => $job->socialAccountId === $other->id);
});

test('history without a surviving checkpoint is marked partial and only new posts are discovered', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->instagram()->create();
    AnalyticsPublication::factory()->create([
        'workspace_id' => $account->workspace_id,
        'social_account_id' => null,
        'social_account_key' => fake()->uuid(),
        'network' => $account->platform->network(),
        'platform_user_id' => $account->platform_user_id,
        'platform' => $account->platform,
        'provider_published_at' => CarbonImmutable::parse('2026-09-10 10:00:00', 'UTC'),
    ]);

    (new BootstrapAccountAnalytics($account->id))->handleFor($account->id);

    $backfill = AnalyticsSyncState::query()->where('social_account_id', $account->id)
        ->forCollector(SyncCollector::PublicationBackfill)->firstOrFail();
    $discovery = AnalyticsSyncState::query()->where('social_account_id', $account->id)
        ->forCollector(SyncCollector::PublicationDiscovery)->firstOrFail();

    expect($backfill->status)->toBe(SyncStatus::Partial)
        ->and($backfill->last_error_category)->toBe('prior_checkpoint_unavailable')
        ->and($discovery->high_watermark_at?->toDateString())->toBe('2026-09-10');
    Bus::assertNotDispatched(BackfillAccountPublications::class);
    Bus::assertDispatched(DiscoverAccountPublications::class, fn ($job): bool => $job->syncStateId === $discovery->id);

    (new BootstrapAccountAnalytics($account->id))->handleFor($account->id);

    expect($backfill->fresh()->status)->toBe(SyncStatus::Partial);
    Bus::assertNotDispatched(BackfillAccountPublications::class);
});

test('a backfill page imports its publications as network posts', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => null, 'revision' => 0],
        'target_since' => CarbonImmutable::parse('2025-09-23', 'UTC'),
    ]);
    bindPublicationPage(new PublicationPage([
        new DiscoveredPublication('native-1', CarbonImmutable::now('UTC')->subDay(), PublicationContentType::Image, excerpt: 'From the app'),
    ], null, true));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    $post = Post::query()->imported()->sole();

    expect($post->content)->toBe('From the app')
        ->and($post->platform_post_id)->toBe('native-1');
});

test('discovery imports a post published since the last run', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->instagram()->create();
    AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::Complete,
    ]);
    $discovery = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'collector' => SyncCollector::PublicationDiscovery,
        'status' => SyncStatus::Complete,
        'high_watermark_at' => CarbonImmutable::now('UTC')->subHours(3),
    ]);
    bindPublicationPage(new PublicationPage([
        new DiscoveredPublication('fresh-1', CarbonImmutable::now('UTC')->subHour(), PublicationContentType::Image),
    ], null, true));

    app()->call([new DiscoverAccountPublications($account->id, $discovery->id), 'handle']);

    expect(Post::query()->imported()->sole()->platform_post_id)->toBe('fresh-1');
});

test('a page dispatches one media import per imported post', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => null, 'revision' => 0],
        'target_since' => CarbonImmutable::parse('2025-09-23', 'UTC'),
    ]);
    bindPublicationPage(new PublicationPage([
        new DiscoveredPublication('native-1', CarbonImmutable::now('UTC')->subDay(), PublicationContentType::Image),
    ], null, true));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    $post = Post::query()->imported()->sole();
    Bus::assertDispatched(ImportExternalPostMedia::class, fn (ImportExternalPostMedia $job): bool => $job->postId === $post->id);
});

test('a failing import is reported and the page still queues its metrics', function (): void {
    Bus::fake();
    Exceptions::fake();
    config()->set('trypost.posts.history_retention_days', 'broken');
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'checkpoint' => ['cursor' => null, 'revision' => 0],
        'target_since' => CarbonImmutable::parse('2025-09-23', 'UTC'),
    ]);
    bindPublicationPage(new PublicationPage([
        new DiscoveredPublication('native-1', CarbonImmutable::now('UTC')->subDay(), PublicationContentType::Image),
    ], 'next-page', false));

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    expect(Post::query()->imported()->exists())->toBeFalse();
    Exceptions::assertReported(InvalidArgumentException::class);
    Bus::assertDispatched(CollectPublicationMetrics::class);
    Bus::assertDispatched(BackfillAccountPublications::class, fn ($job): bool => $job->syncStateId === $state->id);
});

test('discovery reads back the configured overlap from the high watermark', function (): void {
    config()->set('trypost.analytics.discovery_overlap_hours', 1);
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'collector' => SyncCollector::PublicationDiscovery,
        'status' => SyncStatus::Complete,
        'high_watermark_at' => CarbonImmutable::parse('2026-09-20 12:00:00', 'UTC'),
    ]);

    $capture = app(AdvanceAnalyticsSyncState::class)->begin($state->id, restartTerminal: true);

    expect($capture['cutoff']->toIso8601String())->toBe('2026-09-20T11:00:00+00:00');
});

test('a failed discovery run keeps the watermark so the next run starts from the same point', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'collector' => SyncCollector::PublicationDiscovery,
        'status' => SyncStatus::Pending,
        'high_watermark_at' => CarbonImmutable::parse('2026-09-20 12:00:00', 'UTC'),
    ]);
    $sync = app(AdvanceAnalyticsSyncState::class);

    $first = $sync->begin($state->id);
    $sync->recordFailure($state->id, $first['revision'], 'transient', false, $account->id);
    $second = $sync->begin($state->id);

    expect($state->fresh()->high_watermark_at->toIso8601String())->toBe('2026-09-20T12:00:00+00:00')
        ->and($second['cutoff']->equalTo($first['cutoff']))->toBeTrue();
});

test('a discovery run failing on a later page keeps the previous watermark', function (): void {
    config()->set('trypost.analytics.discovery_overlap_hours', 6);
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'collector' => SyncCollector::PublicationDiscovery,
        'status' => SyncStatus::Complete,
        'high_watermark_at' => CarbonImmutable::parse('2026-09-20 12:00:00', 'UTC'),
    ]);
    $sync = app(AdvanceAnalyticsSyncState::class);

    $first = $sync->begin($state->id, restartTerminal: true, socialAccountId: $account->id);
    $sync->handle($state->id, $first['revision'], $account, new PublicationPage([
        new DiscoveredPublication('newest', CarbonImmutable::parse('2026-09-21 10:00:00', 'UTC'), PublicationContentType::Image),
    ], 'page-2', false));
    $second = $sync->begin($state->id, socialAccountId: $account->id);
    $sync->recordFailure($state->id, $second['revision'], 'permission_denied', true, $account->id);
    $next = $sync->begin($state->id, restartTerminal: true, socialAccountId: $account->id);

    expect($second['cursor'])->toBe('page-2')
        ->and($second['cutoff']->toIso8601String())->toBe('2026-09-20T06:00:00+00:00')
        ->and($state->fresh()->high_watermark_at->toIso8601String())->toBe('2026-09-20T12:00:00+00:00')
        ->and($next['cursor'])->toBeNull()
        ->and($next['cutoff']->toIso8601String())->toBe('2026-09-20T06:00:00+00:00');
});

test('a discovery run advances the watermark once it reaches its last page', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $state = AnalyticsSyncState::factory()->create([
        'social_account_id' => $account->id,
        'collector' => SyncCollector::PublicationDiscovery,
        'status' => SyncStatus::Complete,
        'high_watermark_at' => CarbonImmutable::parse('2026-09-20 12:00:00', 'UTC'),
    ]);
    $sync = app(AdvanceAnalyticsSyncState::class);

    $first = $sync->begin($state->id, restartTerminal: true, socialAccountId: $account->id);
    $sync->handle($state->id, $first['revision'], $account, new PublicationPage([
        new DiscoveredPublication('newest', CarbonImmutable::parse('2026-09-21 10:00:00', 'UTC'), PublicationContentType::Image),
    ], 'page-2', false));
    $second = $sync->begin($state->id, socialAccountId: $account->id);
    $result = $sync->handle($state->id, $second['revision'], $account, new PublicationPage([
        new DiscoveredPublication('older', CarbonImmutable::parse('2026-09-20 13:00:00', 'UTC'), PublicationContentType::Image),
    ], null, true));

    expect($result['terminal'])->toBeTrue()
        ->and($state->fresh()->status)->toBe(SyncStatus::Complete)
        ->and($state->fresh()->high_watermark_at->toIso8601String())->toBe('2026-09-21T10:00:00+00:00')
        ->and($state->fresh()->checkpoint)->not->toHaveKey('run_high_watermark_at');
});

test('the discovery command can run only x or everything but x', function (): void {
    $x = SocialAccount::factory()->x()->create();
    $instagram = SocialAccount::factory()->instagram()->create();

    foreach ([$x, $instagram] as $account) {
        AnalyticsSyncState::factory()->forAccount($account)->create([
            'collector' => SyncCollector::PublicationBackfill,
            'status' => SyncStatus::Complete,
        ]);
        AnalyticsSyncState::factory()->forAccount($account)->create([
            'collector' => SyncCollector::PublicationDiscovery,
        ]);
    }

    Bus::fake();
    $this->artisan('analytics:dispatch-publication-discovery', ['--platform' => ['x']])->assertSuccessful();
    expect(Bus::dispatched(DiscoverAccountPublications::class)->pluck('socialAccountId')->all())->toBe([$x->id]);

    Bus::fake();
    $this->artisan('analytics:dispatch-publication-discovery', ['--except-platform' => ['x']])->assertSuccessful();
    expect(Bus::dispatched(DiscoverAccountPublications::class)->pluck('socialAccountId')->all())->toBe([$instagram->id]);
});

test('a reconnect resumes a legacy provider-limited backfill only when it restores the history grant', function (array $oldScopes, array $newScopes, bool $resumes): void {
    Bus::fake();
    $account = SocialAccount::factory()->tiktok()->create(['scopes' => $oldScopes]);
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::ProviderLimited,
        'last_error_category' => 'provider_limited',
    ]);

    $account->update(['scopes' => $newScopes]);
    (new BootstrapAccountAnalytics($account->id, refreshOnTerminal: true))->handle();

    expect($state->fresh()->status)->toBe($resumes ? SyncStatus::Pending : SyncStatus::ProviderLimited);
    Bus::assertDispatchedTimes(BackfillAccountPublications::class, $resumes ? 1 : 0);
})->with([
    'history restored' => [['video.publish'], ['video.publish', 'video.list'], true],
    'only an unrelated permission added' => [['video.list'], ['video.list', 'video.publish'], false],
    'reported grant cleared' => [['video.publish'], [], false],
]);

test('a restored X history grant keeps the budget spent before the grant was restored', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->x()->create(['scopes' => ['tweet.write']]);
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::ProviderLimited,
        'last_error_category' => 'provider_limited',
        'checkpoint' => ['cursor' => null, 'revision' => 3, 'seen_count' => 243],
    ]);

    $account->update(['scopes' => ['tweet.write', 'tweet.read', 'users.read']]);

    expect($state->fresh()->chargedBackfillReads())->toBe(243)
        ->and(data_get($state->fresh()->checkpoint, 'revision'))->toBe(3);
});

test('restoring private history during a Mastodon backfill recovers earlier private posts', function (bool $legacyRateLimit): void {
    Bus::fake();
    $account = SocialAccount::factory()->mastodon()->create(['scopes' => ['read:accounts', 'write:statuses']]);
    $state = AnalyticsSyncState::factory()->create([...AnalyticsSyncState::identityFor($account), 'social_account_id' => $account->id]);
    $endpoint = $account->mastodon_instance.'/api/v1/accounts/'.$account->platform_user_id.'/statuses';
    $status = fn (string $id, int $days): array => ['id' => $id, 'created_at' => now()->subDays($days)->toIso8601String()];
    Http::preventStrayRequests();
    Http::fake([$endpoint.'*' => function (Request $request) use ($endpoint, $status) {
        if (filled(data_get($request->data(), 'max_id'))) {
            return Http::response([$status('100', 60)]);
        }

        $statuses = [$status('400', 1)];
        if ($request->hasHeader('Authorization')) {
            $statuses[] = [...$status('300', 25), 'visibility' => 'private'];
        }
        $statuses[] = $status('200', 50);

        return Http::response($statuses, 200, ['Link' => '<'.$endpoint.'?max_id=200>; rel="next"']);
    }]);

    $job = new BackfillAccountPublications($account->id, $state->id);
    app()->call([$job, 'handle']);
    expect($state->fresh()->status)->toBe(SyncStatus::Running);

    if ($legacyRateLimit) {
        AnalyticsPublication::whereBelongsTo($account, 'socialAccount')->update(['provider_metadata' => null]);
        $state->update([
            'checkpoint' => ['cursor' => '200', 'revision' => 2],
            'last_error_category' => 'rate_limited',
        ]);
    }

    $account->update(['scopes' => ['read:accounts', 'read:statuses', 'write:statuses']]);
    (new BootstrapAccountAnalytics($account->id, refreshOnTerminal: true))->handle();
    for ($page = 0; $page < 3 && ! $state->fresh()->isTerminal(); $page++) {
        app()->call([$job, 'handle']);
    }

    expect($state->fresh()->status)->toBe(SyncStatus::Complete)
        ->and(AnalyticsPublication::whereBelongsTo($account, 'socialAccount')->pluck('remote_id')->all())
        ->toEqualCanonicalizing(['100', '200', '300', '400']);
})->with(['current checkpoint' => false, 'rate-limited checkpoint before upgrade' => true]);

test('reconnecting a deleted channel retries a legacy scope refusal and preserves a known provider limit', function (string $platform, array $oldScopes, bool $retries): void {
    Bus::fake();
    $old = SocialAccount::factory()->{$platform}()->create(['scopes' => $oldScopes]);
    $state = AnalyticsSyncState::factory()->forAccount($old)->create([
        'status' => SyncStatus::ProviderLimited,
        'last_error_category' => 'provider_limited',
    ]);
    $old->delete();
    $account = SocialAccount::factory()->{$platform}()->create(['workspace_id' => $old->workspace_id, 'platform_user_id' => $old->platform_user_id]);

    (new BootstrapAccountAnalytics($account->id))->handle();

    expect($state->fresh()->social_account_id)->toBe($account->id);
    Bus::assertDispatchedTimes(BackfillAccountPublications::class, $retries ? 1 : 0);
    Bus::assertDispatchedTimes(DiscoverAccountPublications::class, $retries ? 0 : 1);
})->with([
    'TikTok history was denied' => ['tiktok', ['video.publish'], true],
    'TikTok history was granted' => ['tiktok', ['video.list'], false],
    'Pinterest history was granted' => ['pinterest', ['boards:read', 'pins:read'], false],
]);

test('a legacy orphaned TikTok limit without a saved grant is retried only for an empty history', function (bool $imported): void {
    Bus::fake();
    $account = SocialAccount::factory()->tiktok()->create();
    $state = AnalyticsSyncState::factory()->create([
        ...AnalyticsSyncState::identityFor($account),
        'social_account_id' => null,
        'status' => SyncStatus::ProviderLimited,
        'last_error_category' => 'provider_limited',
        'oldest_reached_at' => $imported ? now()->subMonth() : null,
    ]);

    (new BootstrapAccountAnalytics($account->id))->handle();

    expect($state->fresh()->social_account_id)->toBe($account->id);
    Bus::assertDispatchedTimes(BackfillAccountPublications::class, $imported ? 0 : 1);
    Bus::assertDispatchedTimes(DiscoverAccountPublications::class, $imported ? 1 : 0);
})->with(['empty history' => false, 'previously imported history' => true]);

test('restoring Mastodon private discovery imports a status older than the newest public post', function (?string $legacyStatus): void {
    Bus::fake();
    $this->freezeTime();
    $account = SocialAccount::factory()->mastodon()->create();
    $originalScopes = $account->scopes;
    $safeWatermark = now()->subDays(5);
    $publicPost = ['id' => '400', 'created_at' => now()->subDay()->toIso8601String(), 'visibility' => 'public'];
    $privatePost = ['id' => '300', 'created_at' => now()->subDays(3)->toIso8601String(), 'visibility' => 'private'];
    AnalyticsSyncState::factory()->forAccount($account)->create([
        'status' => SyncStatus::Complete,
        'high_watermark_at' => $safeWatermark,
    ]);
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'collector' => SyncCollector::PublicationDiscovery,
        'status' => SyncStatus::Complete,
        'high_watermark_at' => $safeWatermark,
    ]);
    $endpoint = $account->mastodon_instance.'/api/v1/accounts/'.$account->platform_user_id.'/statuses';
    Http::preventStrayRequests();
    Http::fake([$endpoint.'*' => function (Request $request) use ($endpoint, $publicPost, $privatePost) {
        if (! $request->hasHeader('Authorization')) {
            return Http::response([$publicPost]);
        }

        if (data_get($request->data(), 'max_id') === '400') {
            return Http::response([$privatePost]);
        }

        return Http::response([$publicPost], 200, ['Link' => '<'.$endpoint.'?max_id=400>; rel="next"']);
    }]);

    $account->update(['scopes' => ['read:accounts', 'write:statuses']]);
    $job = new DiscoverAccountPublications($account->id, $state->id);
    app()->call([$job, 'handle']);
    expect($state->fresh()->status)->toBe(SyncStatus::Partial)
        ->and(Post::query()->imported()->pluck('platform_post_id')->all())->toBe(['400']);

    if ($legacyStatus === 'partial') {
        $state->update(['checkpoint' => ['cursor' => null, 'revision' => 1], 'high_watermark_at' => $publicPost['created_at']]);
    }

    if ($legacyStatus === 'rate_limited') {
        $state->update([
            'checkpoint' => ['cursor' => '250', 'revision' => 2, 'run_high_watermark_at' => $publicPost['created_at']],
            'high_watermark_at' => $publicPost['created_at'],
            'status' => SyncStatus::Running,
            'last_error_category' => 'rate_limited',
        ]);
    }

    if ($legacyStatus !== 'rate_limited') {
        app()->call([$job, 'handle']);
    }
    $account->update(['scopes' => $originalScopes]);
    (new BootstrapAccountAnalytics($account->id, refreshOnTerminal: true))->handle();
    app()->call([Bus::dispatched(DiscoverAccountPublications::class)->sole(), 'handle']);
    expect($state->fresh()->status)->toBe(SyncStatus::Running);
    app()->call([Bus::dispatched(DiscoverAccountPublications::class)->last(), 'handle']);

    expect($state->fresh()->status)->toBe(SyncStatus::Complete)
        ->and($state->fresh()->high_watermark_at->equalTo($publicPost['created_at']))->toBeTrue()
        ->and(Post::query()->imported()->pluck('platform_post_id')->all())->toEqualCanonicalizing(['400', '300']);
})->with([
    'public discovery' => [null],
    'completed public run before upgrade' => ['partial'],
    'rate-limited public page before upgrade' => ['rate_limited'],
]);

test('a reconnected Pinterest channel imports older pins after a legacy history refusal', function (bool $delete, bool $deletedBeforeUpgrade): void {
    Bus::fake();
    $this->freezeTime();
    $old = SocialAccount::factory()->pinterest()->create(['scopes' => ['pins:write', 'boards:read']]);
    $state = AnalyticsSyncState::factory()->forAccount($old)->create([
        'status' => SyncStatus::ProviderLimited,
        'last_error_category' => 'provider_limited',
        'oldest_reached_at' => $deletedBeforeUpgrade ? null : now()->subDays(2),
    ]);
    AnalyticsSyncState::factory()->forAccount($old)->create([
        'collector' => SyncCollector::PublicationDiscovery,
        'high_watermark_at' => now()->subDay(),
    ]);
    $account = $old;
    if ($delete) {
        $old->delete();
        if ($deletedBeforeUpgrade) {
            $state->update(['checkpoint' => ['cursor' => null, 'revision' => 1]]);
        }
        $account = SocialAccount::factory()->pinterest()->create(['workspace_id' => $old->workspace_id, 'platform_user_id' => $old->platform_user_id]);
    } else {
        $account->update(['scopes' => [...$account->scopes, 'pins:read']]);
    }

    Http::preventStrayRequests();
    Http::fake([config('trypost.platforms.pinterest.api').'/pins?*' => Http::response(['items' => [
        ['id' => '123', 'created_at' => now()->subDays(7)->toIso8601String(), 'media' => ['media_type' => 'image']],
    ]])]);

    (new BootstrapAccountAnalytics($account->id))->handle();
    app()->call([Bus::dispatched(BackfillAccountPublications::class)->sole(), 'handle']);

    expect($state->fresh()->status)->toBe(SyncStatus::Complete)
        ->and(Post::query()->imported()->sole()->platform_post_id)->toBe('123');
})->with([
    'same channel' => [false, false],
    'grant saved at disconnect' => [true, false],
    'deleted before upgrade' => [true, true],
]);

test('Pinterest keeps a confirmed provider limit after losing its history scope and reconnecting', function (bool $legacy, bool $recreate): void {
    Bus::fake();
    $account = SocialAccount::factory()->pinterest()->create();
    $scopes = $account->scopes;
    $state = AnalyticsSyncState::factory()->create([...AnalyticsSyncState::identityFor($account), 'social_account_id' => $account->id]);
    Http::preventStrayRequests();
    Http::fake([config('trypost.platforms.pinterest.api').'/pins?*' => Http::response(['items' => [['id' => 'undated']]])]);

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);
    expect($state->fresh()->status)->toBe(SyncStatus::ProviderLimited);

    if ($legacy) {
        // Main kept the cursor and revision but dropped the provider limit on its final page.
        $state->update(['checkpoint' => ['cursor' => null, 'revision' => $state->fresh()->checkpoint['revision']]]);
    }

    $account->update(['scopes' => ['pins:write']]);
    (new BootstrapAccountAnalytics($account->id, refreshOnTerminal: true))->handle();

    if ($recreate) {
        $account->delete();
        $account = SocialAccount::factory()->pinterest()->create(['workspace_id' => $account->workspace_id, 'platform_user_id' => $account->platform_user_id]);
    } else {
        $account->update(['scopes' => $scopes]);
    }

    (new BootstrapAccountAnalytics($account->id, refreshOnTerminal: true))->handle();

    expect($state->fresh()->status)->toBe(SyncStatus::ProviderLimited);
    Bus::assertNotDispatched(BackfillAccountPublications::class);
    Bus::assertDispatched(DiscoverAccountPublications::class);
})->with(['current checkpoint' => false, 'pre-deploy checkpoint' => true])
    ->with(['same channel' => false, 'deleted and reconnected' => true]);

test('a reconnected X channel keeps spent reads when retrying a legacy history refusal', function (bool $missingGrant): void {
    Bus::fake();
    $account = SocialAccount::factory()->x()->create();
    $checkpoint = ['cursor' => null, 'revision' => 1, 'seen_count' => 230];
    if ($missingGrant) {
        $checkpoint['missing_history_grant'] = true;
    }
    $state = AnalyticsSyncState::factory()->create([
        ...AnalyticsSyncState::identityFor($account),
        'social_account_id' => null,
        'status' => SyncStatus::ProviderLimited,
        'last_error_category' => 'provider_limited',
        'checkpoint' => $checkpoint,
    ]);

    (new BootstrapAccountAnalytics($account->id))->handle();

    expect($state->fresh()->chargedBackfillReads())->toBe(230);
    Bus::assertDispatchedTimes(BackfillAccountPublications::class, $missingGrant ? 1 : 0);
})->with(['known history refusal' => true, 'timeline rows already read' => false]);

test('a legacy Pinterest provider limit survives reconnecting without history and later granting it', function (bool $deleteAgain): void {
    Bus::fake();
    $old = SocialAccount::factory()->pinterest()->create();
    $fullGrant = $old->scopes;
    $identity = ['workspace_id' => $old->workspace_id, 'platform_user_id' => $old->platform_user_id];
    $state = AnalyticsSyncState::factory()->forAccount($old)->create([
        'status' => SyncStatus::ProviderLimited,
        'last_error_category' => 'provider_limited',
        'checkpoint' => ['cursor' => null, 'revision' => 1],
    ]);

    $old->delete();
    $account = SocialAccount::factory()->pinterest()->create([...$identity, 'scopes' => ['pins:write', 'boards:read']]);
    (new BootstrapAccountAnalytics($account->id))->handle();

    if ($deleteAgain) {
        $account->delete();
        $account = SocialAccount::factory()->pinterest()->create($identity);
    } else {
        $account->update(['scopes' => $fullGrant]);
    }
    (new BootstrapAccountAnalytics($account->id, refreshOnTerminal: true))->handle();

    expect($state->fresh()->status)->toBe(SyncStatus::ProviderLimited);
    Bus::assertNotDispatched(BackfillAccountPublications::class);
    Bus::assertDispatched(DiscoverAccountPublications::class);
})->with(['reauthorized' => false, 'deleted and recreated again' => true]);

test('a Pinterest limit on an earlier page survives a failed page and bootstrap retry', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->pinterest()->create();
    $state = AnalyticsSyncState::factory()->create([...AnalyticsSyncState::identityFor($account), 'social_account_id' => $account->id]);
    $endpoint = config('trypost.platforms.pinterest.api').'/pins?*';
    Http::preventStrayRequests();
    Http::fake([$endpoint => Http::sequence()
        ->push(['items' => [['id' => 'undated']], 'bookmark' => 'page-two'])
        ->pushStatus(503)
        ->push(['items' => [['id' => '123', 'created_at' => now()->subDay()->toIso8601String()]]])]);

    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);
    app()->call([new BackfillAccountPublications($account->id, $state->id, transientRetries: maxTransientAnalyticsRetries()), 'handle']);
    expect($state->fresh()->last_error_category)->toBe('queue_failed');

    (new BootstrapAccountAnalytics($account->id))->handle();
    app()->call([new BackfillAccountPublications($account->id, $state->id), 'handle']);

    expect($state->fresh()->status)->toBe(SyncStatus::ProviderLimited)
        ->and(Post::query()->imported()->sole()->platform_post_id)->toBe('123');
});

test('retrying a partial Pinterest backfill starts at the first page and measures the provider limit again', function (): void {
    Bus::fake();
    $account = SocialAccount::factory()->pinterest()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create([
        'status' => SyncStatus::Partial,
        'last_error_category' => 'invalid_cursor_repeated',
        'checkpoint' => ['cursor' => 'expired', 'revision' => 4, 'had_provider_limit' => true, 'invalid_cursor_resets' => 1],
    ]);
    Http::preventStrayRequests();
    Http::fake([config('trypost.platforms.pinterest.api').'/pins?*' => Http::response(['items' => [
        ['id' => '123', 'created_at' => now()->subDay()->toIso8601String()],
    ]])]);

    (new BootstrapAccountAnalytics($account->id))->handle();
    app()->call([Bus::dispatched(BackfillAccountPublications::class)->sole(), 'handle']);

    Http::assertSent(fn (Request $request): bool => ! array_key_exists('bookmark', $request->data()));
    expect($state->fresh()->status)->toBe(SyncStatus::Complete)
        ->and(Post::query()->imported()->sole()->platform_post_id)->toBe('123');
});

test('reserved reads are released only for the channel and attempt that reserved them', function (): void {
    $account = SocialAccount::factory()->x()->create();
    $other = SocialAccount::factory()->x()->create();
    $state = AnalyticsSyncState::factory()->forAccount($account)->create(['checkpoint' => ['revision' => 3, 'reserved_reads' => 5]]);
    $sync = app(AdvanceAnalyticsSyncState::class);

    $sync->releaseReservedReads($state->id, 3, $other->id);
    $sync->releaseReservedReads($state->id, 2, $account->id);
    $sync->releaseReservedReads((string) Str::uuid(), 3, $account->id);

    expect($state->fresh()->checkpoint)->toEqual(['revision' => 3, 'reserved_reads' => 5]);

    $sync->releaseReservedReads($state->id, 3, $account->id);

    expect($state->fresh()->checkpoint)->toEqual(['revision' => 3]);
});
