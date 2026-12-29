<?php

declare(strict_types=1);

use App\Enums\Analytics\PublicationAvailability;
use App\Enums\Analytics\SyncCollector;
use App\Enums\Analytics\SyncStatus;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Post\PublishStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Http\Resources\App\XAnalyticsEstimateResource;
use App\Jobs\Analytics\BackfillAccountPublications;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Jobs\Analytics\CollectPublicationMetrics;
use App\Jobs\Analytics\DiscoverAccountPublications;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsSyncState;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\WalletTransaction;
use App\Services\Analytics\Collectors\Publications\XPublicationCollector;
use App\Services\Inbox\Drivers\XInboxDriver;
use App\Support\Wallet\Micros;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CheckWalletBalance::class]);

    $this->channel = SocialAccount::factory()->x()->create([
        'username' => 'example',
        'token_expires_at' => now()->addHours(2),
        'x_analytics_enabled_at' => now()->subDay(),
    ]);
    subscribeAccount($this->channel->workspace->account);
    $this->wallet = fundWalletThroughLedger($this->channel->workspace->account->wallet, 10_000_000);
});

/**
 * @return Collection<int, string>
 */
function xWalletTransactionIds(): Collection
{
    return WalletTransaction::query()->orderBy('id')->pluck('id');
}

/**
 * @return array<string, mixed>
 */
function xTimelineResponse(int $count): array
{
    return [
        'data' => collect(range(1, $count))->map(fn (int $index): array => [
            'id' => "19000000000000000{$index}",
            'text' => "Post {$index}",
            'created_at' => now('UTC')->subMinutes($index)->toIso8601ZuluString(),
        ])->all(),
        'meta' => ['result_count' => $count],
    ];
}

function xDiscoveryState(SocialAccount $channel): AnalyticsSyncState
{
    AnalyticsSyncState::factory()->forAccount($channel)->create([
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::Complete,
    ]);

    return AnalyticsSyncState::factory()->forAccount($channel)->create([
        'collector' => SyncCollector::PublicationDiscovery,
        'status' => SyncStatus::Pending,
        'checkpoint' => ['cursor' => null, 'revision' => 0],
    ]);
}

test('a metrics read of a post with two reply polls charges three posts and refunds the one x leaves out', function (): void {
    $post = Post::factory()->forAccount($this->channel, ContentType::XPost)->published()->create([
        'meta' => ['thread_replies' => [
            ['text' => 'First?', 'media' => [], 'poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]],
            ['text' => 'Second?', 'media' => [], 'poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]],
        ]],
    ]);
    $post->forceFill(['thread_reply_ids' => ['2117330256323379667', '2117330256323379668']])->save();
    $publication = analyticsPublicationFor($this->channel, ['remote_id' => '2117330256323379666', 'post_id' => $post->id]);
    Http::fake([config('trypost.platforms.x.api').'/tweets*' => Http::response([
        'data' => [
            ['id' => '2117330256323379666', 'public_metrics' => ['impression_count' => 200, 'like_count' => 4]],
            ['id' => '2117330256323379667', 'public_metrics' => ['impression_count' => 9]],
        ],
    ])]);

    CollectPublicationMetrics::dispatchSync($publication->id, now('UTC')->toDateString());

    $charge = walletCharges()->sole();
    expect($charge->operation)->toBe(Operation::XPostRead)
        ->and($charge->quantity)->toBe(3)
        ->and($charge->amount_micros)->toBe(-15_000)
        ->and($charge->chargeable->is($publication))->toBeTrue()
        ->and($charge->workspace_id)->toBe($this->channel->workspace_id)
        ->and($charge->meta)->toEqual(['x_resources' => ['type' => 'post', 'ids' => ['2117330256323379666', '2117330256323379667'], 'day' => now('UTC')->toDateString()]])
        ->and($charge->fresh()->settled_at)->not->toBeNull()
        ->and(walletRefundedMicros())->toBe(5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a metrics read of a single post charges one post read and refunds it when X returns no post', function (Closure $answer, int $refundedMicros, ?array $meta): void {
    $post = Post::factory()->forAccount($this->channel, ContentType::XPost)->published()->create();
    $publication = analyticsPublicationFor($this->channel, ['remote_id' => '2117330256323379666', 'post_id' => $post->id]);
    Http::fake([config('trypost.platforms.x.api').'/tweets/2117330256323379666*' => $answer()]);

    rescue(fn () => CollectPublicationMetrics::dispatchSync($publication->id, now('UTC')->toDateString()), report: false);

    $charge = walletCharges()->sole();
    expect($charge->operation)->toBe(Operation::XPostRead)
        ->and($charge->quantity)->toBe(1)
        ->and($charge->amount_micros)->toBe(-5_000)
        ->and($charge->meta)->toEqual($meta)
        ->and($charge->fresh()->settled_at)->not->toBeNull()
        ->and(walletRefundedMicros())->toBe($refundedMicros)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'returned' => [fn () => Http::response(['data' => ['id' => '2117330256323379666', 'public_metrics' => ['impression_count' => 200, 'like_count' => 4]]]), 0, fn (): array => ['x_resources' => ['type' => 'post', 'ids' => ['2117330256323379666'], 'day' => now('UTC')->toDateString()]]],
    'deleted' => [fn () => Http::response(['errors' => [['type' => 'https://api.twitter.com/2/problems/resource-not-found', 'resource_id' => '2117330256323379666']]]), 5_000, fn (): array => ['x_resources' => ['type' => 'post', 'ids' => [], 'day' => now('UTC')->toDateString()]]],
    'X error' => [fn () => Http::response([], 503), 5_000, null],
]);

test('a follower read charges one user read', function (): void {
    Http::fake([config('trypost.platforms.x.api')."/users/{$this->channel->platform_user_id}*" => Http::response([
        'data' => ['public_metrics' => ['followers_count' => 42]],
    ])]);

    CollectAccountDailySnapshot::dispatchSync($this->channel->id, now('UTC')->toDateString());

    $charge = walletCharges()->sole();
    expect($charge->operation)->toBe(Operation::XUserRead)
        ->and($charge->amount_micros)->toBe(-10_000)
        ->and($charge->chargeable->is($this->channel))->toBeTrue()
        ->and(walletRefundedMicros())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10_000)
        ->and(AnalyticsAccountDailySnapshot::query()->where('followers_count', 42)->exists())->toBeTrue()
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a follower read with an empty wallet sends nothing and records no failure', function (): void {
    setWalletBalanceThroughLedger($this->wallet, 0);
    Http::fake();
    Log::spy();

    $transactionIds = xWalletTransactionIds();
    CollectAccountDailySnapshot::dispatchSync($this->channel->id, now('UTC')->toDateString());

    Http::assertNothingSent();
    Log::shouldNotHaveReceived('info', ['analytics.collection', Mockery::any()]);
    expect(xWalletTransactionIds())->toEqual($transactionIds)
        ->and(AnalyticsAccountDailySnapshot::query()->count())->toBe(0);
});

test('a follower read x answers with an error is refunded', function (): void {
    Http::fake([config('trypost.platforms.x.api')."/users/{$this->channel->platform_user_id}*" => Http::response([], 503)]);

    CollectAccountDailySnapshot::dispatchSync($this->channel->id, now('UTC')->toDateString());

    expect(walletCharges()->sole()->amount_micros)->toBe(-10_000)
        ->and(walletRefundedMicros())->toBe(10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a follower read x answers without a user is refunded and stores no snapshot', function (): void {
    Http::fake([config('trypost.platforms.x.api')."/users/{$this->channel->platform_user_id}*" => Http::response(['errors' => [['title' => 'Not Found Error']]])]);

    CollectAccountDailySnapshot::dispatchSync($this->channel->id, now('UTC')->toDateString());

    expect(walletCharges()->sole()->amount_micros)->toBe(-10_000)
        ->and(walletRefundedMicros())->toBe(10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(AnalyticsAccountDailySnapshot::query()->count())->toBe(0)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a follower job already queued for a channel whose analytics is off reads and charges nothing', function (): void {
    $this->channel->forceFill(['x_analytics_enabled_at' => null])->save();
    Http::fake();

    $transactionIds = xWalletTransactionIds();
    CollectAccountDailySnapshot::dispatchSync($this->channel->id, now('UTC')->toDateString());

    Http::assertNothingSent();
    expect(xWalletTransactionIds())->toEqual($transactionIds)
        ->and(AnalyticsAccountDailySnapshot::query()->count())->toBe(0);
});

test('a publication whose channel is gone keeps its analytics enabled', function (): void {
    $publication = analyticsPublicationFor($this->channel, ['remote_id' => '2117330256323379666']);
    $publication->forceFill(['social_account_id' => null])->save();

    expect($publication->fresh()->isAnalyticsEnabled())->toBeTrue();
});

test('a discovery page charges the page size and refunds the posts x did not return', function (): void {
    Queue::fake([CollectPublicationMetrics::class, BootstrapAccountAnalytics::class, CheckWalletBalance::class]);
    $state = xDiscoveryState($this->channel);
    Http::fake([config('trypost.platforms.x.api')."/users/{$this->channel->platform_user_id}/tweets*" => Http::response(xTimelineResponse(40))]);

    DiscoverAccountPublications::dispatchSync($this->channel->id, $state->id);

    $charge = walletCharges()->sole();
    expect($charge->quantity)->toBe(100)
        ->and($charge->amount_micros)->toBe(-500_000)
        ->and($charge->chargeable->is($this->channel))->toBeTrue()
        ->and(walletRefundedMicros())->toBe(300_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 200_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a discovery page shrinks to what the balance covers', function (): void {
    setWalletBalanceThroughLedger($this->wallet, 60_000);
    Http::fake([config('trypost.platforms.x.api')."/users/{$this->channel->platform_user_id}/tweets*" => Http::response(xTimelineResponse(10))]);

    $page = app(XPublicationCollector::class)->page($this->channel, null, now('UTC')->subDays(7)->toImmutable());

    expect($page->publications)->toHaveCount(10)
        ->and(walletCharges()->sole()->quantity)->toBe(10)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSent(fn (Request $request): bool => (int) $request['max_results'] === 10);
});

test('a discovery the balance cannot cover even at five posts is skipped quietly', function (): void {
    setWalletBalanceThroughLedger($this->wallet, 20_000);
    $state = xDiscoveryState($this->channel);
    Http::fake();

    $transactionIds = xWalletTransactionIds();
    DiscoverAccountPublications::dispatchSync($this->channel->id, $state->id);

    Http::assertNothingSent();
    $state->refresh();
    expect(xWalletTransactionIds())->toEqual($transactionIds)
        ->and($state->status)->toBe(SyncStatus::Running)
        ->and($state->last_error_category)->toBeNull()
        ->and(data_get($state->checkpoint, 'reserved_reads'))->toBeNull();
});

test('a backfill the balance cannot cover keeps its reserved reads free', function (): void {
    setWalletBalanceThroughLedger($this->wallet, 0);
    $state = AnalyticsSyncState::factory()->forAccount($this->channel)->create([
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::Pending,
        'checkpoint' => ['cursor' => null, 'revision' => 0],
    ]);
    Http::fake();

    BackfillAccountPublications::dispatchSync($this->channel->id, $state->id);

    Http::assertNothingSent();
    $state->refresh();
    expect($state->status)->toBe(SyncStatus::Running)
        ->and($state->chargedBackfillReads())->toBe(0);
});

test('a metrics read with an empty wallet leaves the publication as it was', function (): void {
    setWalletBalanceThroughLedger($this->wallet, 0);
    $post = Post::factory()->forAccount($this->channel, ContentType::XPost)->published()->create();
    $publication = analyticsPublicationFor($this->channel, ['remote_id' => '2117330256323379666', 'post_id' => $post->id]);
    Http::fake();

    $transactionIds = xWalletTransactionIds();
    CollectPublicationMetrics::dispatchSync($publication->id, now('UTC')->toDateString(), baseline: true);

    Http::assertNothingSent();
    $publication->refresh();
    expect($publication->availability)->toBe(PublicationAvailability::Available)
        ->and($publication->metric_failures)->toBe(0)
        ->and($post->fresh()->publish_status)->not->toBe(PublishStatus::Deleted)
        ->and(xWalletTransactionIds())->toEqual($transactionIds);
});

test('a metrics job already queued for a channel whose analytics is off reads and charges nothing', function (): void {
    $this->channel->forceFill(['x_analytics_enabled_at' => null])->save();
    $publication = analyticsPublicationFor($this->channel, ['remote_id' => '2117330256323379666']);
    Http::fake();
    Queue::fake([CollectPublicationMetrics::class, CheckWalletBalance::class]);

    $transactionIds = xWalletTransactionIds();
    app()->call([new CollectPublicationMetrics($publication->id, now('UTC')->toDateString()), 'handle']);

    Http::assertNothingSent();
    Queue::assertNotPushed(CollectPublicationMetrics::class);
    expect(xWalletTransactionIds())->toEqual($transactionIds)
        ->and($publication->fresh()->metric_failures)->toBe(0);
});

test('the x collector refuses to read for a channel whose analytics is off', function (): void {
    $this->channel->forceFill(['x_analytics_enabled_at' => null])->save();
    Http::fake();

    expect(fn () => app(XPublicationCollector::class)->page($this->channel, null, CarbonImmutable::now('UTC')->subDays(7)))
        ->toThrow(fn (AnalyticsCollectionException $exception) => expect($exception->skipped)->toBeTrue());
    Http::assertNothingSent();
});

test('with the wallet off x analytics is read without the opt-in and nothing is charged', function (): void {
    config()->set('trypost.wallet.enabled', false);
    $this->channel->forceFill(['x_analytics_enabled_at' => null])->save();
    Http::fake([config('trypost.platforms.x.api')."/users/{$this->channel->platform_user_id}*" => Http::response([
        'data' => ['public_metrics' => ['followers_count' => 42]],
    ])]);

    $transactionIds = xWalletTransactionIds();
    CollectAccountDailySnapshot::dispatchSync($this->channel->id, now('UTC')->toDateString());

    Http::assertSentCount(1);
    expect(xWalletTransactionIds())->toEqual($transactionIds);
});

test('a follower read that fails on the way to X or back is refunded in full', function (Closure $answer): void {
    Sleep::fake();
    Http::fake([config('trypost.platforms.x.api')."/users/{$this->channel->platform_user_id}*" => $answer]);

    rescue(fn () => CollectAccountDailySnapshot::dispatchSync($this->channel->id, now('UTC')->toDateString()), report: false);

    expect(walletCharges()->sole()->fresh()->settled_at)->not->toBeNull()
        ->and(walletRefundedMicros())->toBe(10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(AnalyticsAccountDailySnapshot::query()->count())->toBe(0)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'no answer' => [fn () => fn () => throw new ConnectionException('Timed out')],
    'rate limited' => [fn () => Http::response(['title' => 'Too Many Requests'], 429)],
    'a body that cannot be read' => [fn () => Http::response('<html>Bad gateway</html>', 200, ['Content-Type' => 'text/html'])],
]);

test('a balance of exactly one read pays it down to zero, and the next read is skipped without a charge', function (): void {
    setWalletBalanceThroughLedger($this->wallet, Operation::XUserRead->priceMicros());
    Http::fake([config('trypost.platforms.x.api')."/users/{$this->channel->platform_user_id}*" => Http::response([
        'data' => ['public_metrics' => ['followers_count' => 42]],
    ])]);

    CollectAccountDailySnapshot::dispatchSync($this->channel->id, now('UTC')->toDateString());
    CollectAccountDailySnapshot::dispatchSync($this->channel->id, now('UTC')->addDay()->toDateString());

    expect(walletCharges()->sole()->refundedMicros())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(0)
        ->and(Http::recorded())->toHaveCount(1)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a post the inbox already paid for today is not charged again by its metrics read', function (): void {
    enableInboxOnlyFor(Platform::X);
    $this->channel->forceFill(['x_inbox_enabled_at' => now()->subHour()])->save();
    $tweet = ['id' => '2117330256323379666', 'text' => '@example hi', 'author_id' => '9', 'conversation_id' => '2117330256323379666', 'created_at' => now()->subMinutes(5)->toIso8601ZuluString()];
    Http::fake([
        config('trypost.platforms.x.api')."/users/{$this->channel->platform_user_id}/mentions*" => Http::response(['data' => [$tweet], 'meta' => ['result_count' => 1, 'newest_id' => $tweet['id']]]),
        config('trypost.platforms.x.api').'/tweets/2117330256323379666*' => Http::response(['data' => ['id' => '2117330256323379666', 'public_metrics' => ['impression_count' => 200]]]),
    ]);
    $publication = analyticsPublicationFor($this->channel, ['remote_id' => '2117330256323379666']);

    app(XInboxDriver::class)->poll($this->channel, ConversationKind::Comment, '1', now()->subDays(7)->toImmutable());
    CollectPublicationMetrics::dispatchSync($publication->id, now('UTC')->toDateString());

    $metricsCharge = WalletTransaction::query()->where('type', TransactionType::Charge)->where('chargeable_type', 'analyticsPublication')->sole();
    expect($metricsCharge->fresh()->settled_at)->not->toBeNull()
        ->and($metricsCharge->refundableMicrosFromLedger())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a post its metrics read already paid for today is not charged again by the inbox', function (): void {
    enableInboxOnlyFor(Platform::X);
    $this->channel->forceFill(['x_inbox_enabled_at' => now()->subHour()])->save();
    $tweet = ['id' => '2117330256323379666', 'text' => '@example hi', 'author_id' => '9', 'conversation_id' => '2117330256323379666', 'created_at' => now()->subMinutes(5)->toIso8601ZuluString()];
    Http::fake([
        config('trypost.platforms.x.api')."/users/{$this->channel->platform_user_id}/mentions*" => Http::response(['data' => [$tweet], 'meta' => ['result_count' => 1, 'newest_id' => $tweet['id']]]),
        config('trypost.platforms.x.api').'/tweets/2117330256323379666*' => Http::response(['data' => ['id' => '2117330256323379666', 'public_metrics' => ['impression_count' => 200]]]),
    ]);
    $publication = analyticsPublicationFor($this->channel, ['remote_id' => '2117330256323379666']);

    CollectPublicationMetrics::dispatchSync($publication->id, now('UTC')->toDateString());
    app(XInboxDriver::class)->poll($this->channel, ConversationKind::Comment, '1', now()->subDays(7)->toImmutable());

    expect(walletCharges()->count())->toBe(2)
        ->and(walletRefundedMicros())->toBe(100 * 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('importing the history costs what the estimate names', function (): void {
    Queue::fake([CollectPublicationMetrics::class, DiscoverAccountPublications::class, BootstrapAccountAnalytics::class, CheckWalletBalance::class]);
    config()->set('trypost.analytics.x_backfill_limit', 5);
    $state = AnalyticsSyncState::factory()->forAccount($this->channel)->create([
        'collector' => SyncCollector::PublicationBackfill,
        'status' => SyncStatus::Pending,
        'checkpoint' => ['cursor' => null, 'revision' => 0],
    ]);
    $timeline = xTimelineResponse(5);
    Http::fake([
        config('trypost.platforms.x.api')."/users/{$this->channel->platform_user_id}/tweets*" => Http::response($timeline),
        config('trypost.platforms.x.api').'/tweets*' => function (Request $request) use ($timeline): array {
            $id = Str::afterLast(Str::before($request->url(), '?'), '/');

            return ['data' => collect($timeline['data'])->firstWhere('id', $id) + ['public_metrics' => ['impression_count' => 10]]];
        },
    ]);

    BackfillAccountPublications::dispatchSync($this->channel->id, $state->id);
    $firstReads = Queue::pushed(CollectPublicationMetrics::class);
    $firstReads->each(fn (CollectPublicationMetrics $job) => dispatch_sync($job));

    $estimate = (new XAnalyticsEstimateResource($this->channel, true))->resolve(HttpRequest::create('/'));
    expect($firstReads)->toHaveCount(5)
        ->and(Micros::format(10_000_000 - $this->wallet->fresh()->balance_micros))->toBe($estimate['history']['cost'])
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a post the inbox read as a root today is refunded when discovery returns it', function (): void {
    Queue::fake([CollectPublicationMetrics::class, BootstrapAccountAnalytics::class, CheckWalletBalance::class]);
    $root = xTimelineResponse(1)['data'][0];
    xInboxReadsRootAndDiscoveryReturnsIt($this->channel, $root);
    $state = xDiscoveryState($this->channel);

    app(XInboxDriver::class)->poll($this->channel, ConversationKind::Comment, '1', now()->subDays(7)->toImmutable());
    DiscoverAccountPublications::dispatchSync($this->channel->id, $state->id);

    expect(walletCharges()->pluck('quantity')->all())->toBe([100, 1, 100])
        ->and(walletRefundedMicros())->toBe(99 * 5_000 + 100 * 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a post discovery returned today is not charged again when the inbox reads it as a root', function (): void {
    Queue::fake([CollectPublicationMetrics::class, BootstrapAccountAnalytics::class, CheckWalletBalance::class]);
    $root = xTimelineResponse(1)['data'][0];
    xInboxReadsRootAndDiscoveryReturnsIt($this->channel, $root);
    $state = xDiscoveryState($this->channel);

    DiscoverAccountPublications::dispatchSync($this->channel->id, $state->id);
    AnalyticsPublication::query()->where('social_account_id', $this->channel->id)->delete();
    app(XInboxDriver::class)->poll($this->channel, ConversationKind::Comment, '1', now()->subDays(7)->toImmutable());

    expect(walletCharges()->pluck('quantity')->all())->toBe([100, 100, 1])
        ->and(walletRefundedMicros())->toBe(99 * 5_000 + 99 * 5_000 + 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    expect(recordedRequests("/tweets/{$root['id']}"))->not->toBeEmpty();
});

/**
 * @param  array<string, mixed>  $root
 */
function xInboxReadsRootAndDiscoveryReturnsIt(SocialAccount $channel, array $root): void
{
    enableInboxOnlyFor(Platform::X);
    $channel->forceFill(['x_inbox_enabled_at' => now()->subHour()])->save();
    $reply = ['id' => '2900000000000000001', 'text' => '@example nice', 'author_id' => '9', 'conversation_id' => $root['id'], 'in_reply_to_user_id' => $channel->platform_user_id, 'created_at' => now()->subMinute()->toIso8601ZuluString()];
    Http::fake([
        config('trypost.platforms.x.api')."/users/{$channel->platform_user_id}/mentions*" => Http::response(['data' => [$reply], 'meta' => ['result_count' => 1, 'newest_id' => $reply['id']]]),
        config('trypost.platforms.x.api')."/users/{$channel->platform_user_id}/tweets*" => Http::response(['data' => [$root], 'meta' => ['result_count' => 1]]),
        config('trypost.platforms.x.api')."/tweets/{$root['id']}*" => Http::response(['data' => $root + ['author_id' => $channel->platform_user_id]]),
    ]);
}
