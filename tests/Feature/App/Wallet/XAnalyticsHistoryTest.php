<?php

declare(strict_types=1);

use App\Actions\Analytics\HasPendingXHistory;
use App\Actions\Analytics\UpdateChannelXAnalytics;
use App\Enums\Analytics\SyncCollector;
use App\Enums\Analytics\SyncStatus;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Jobs\Analytics\CollectPublicationMetrics;
use App\Jobs\Analytics\QueueXReadsAfterCredit;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsPublicationDailySnapshot;
use App\Models\AnalyticsSyncState;
use App\Models\SocialAccount;
use App\Models\WalletTransaction;
use App\Models\Workspace;
use App\Support\Wallet\Micros;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

const X_HISTORY_POSTS = 20;

beforeEach(function (): void {
    Queue::fake([CollectAccountDailySnapshot::class, CheckWalletBalance::class]);
    config()->set('trypost.analytics.x_backfill_limit', 10);

    $this->owner = workspaceOwner();
    $this->account = $this->owner->currentWorkspace->account;
    subscribeAccount($this->account);
    $this->channel = SocialAccount::factory()->x()->create([
        'workspace_id' => $this->owner->current_workspace_id,
        'username' => 'example',
        'token_expires_at' => now()->addDays(30),
    ]);
    $this->toggle = function (bool $enabled): void {
        app(UpdateChannelXAnalytics::class)->execute($this->channel->fresh(), $enabled, $this->owner);
    };
    $this->credit = function (int $micros): void {
        setWalletBalanceThroughLedger($this->account->wallet->refresh(), $micros);
        QueueXReadsAfterCredit::dispatchSync($this->account->id);
    };

    $this->x = (object) [
        'posts' => Collection::range(1, X_HISTORY_POSTS)->map(fn (int $number): CarbonInterface => now('UTC')->subDays($number)),
        'listStatus' => 200,
        'timesOut' => false,
        'rejectsCursor' => false,
    ];
    $api = config('trypost.platforms.x.api');
    Http::fake(function (Request $request) use ($api) {
        if (Str::startsWith($request->url(), "{$api}/users/")) {
            $cursor = data_get($request->data(), 'pagination_token');

            if ($this->x->timesOut) {
                throw new ConnectionException('cURL error 28: Operation timed out');
            }

            if ($this->x->listStatus !== 200) {
                return Http::response(['title' => 'Refused'], $this->x->listStatus);
            }

            if ($this->x->rejectsCursor && filled($cursor)) {
                return Http::response(['errors' => [['message' => 'The `pagination_token` query parameter value is not valid', 'parameters' => ['pagination_token' => [$cursor]]]], 'title' => 'Invalid Request', 'detail' => 'One or more parameters to your request was invalid.', 'type' => 'https://api.twitter.com/2/problems/invalid-request'], 400);
            }

            $size = (int) data_get($request->data(), 'max_results');
            $before = data_get($request->data(), 'end_time', now('UTC')->toIso8601ZuluString());
            $posts = $this->x->posts
                ->map(fn (CarbonInterface $publishedAt): string => $publishedAt->toIso8601ZuluString())
                ->filter(fn (string $publishedAt): bool => $publishedAt >= data_get($request->data(), 'start_time') && $publishedAt < $before)
                ->sortDesc()
                ->values();
            $page = $posts->slice((int) $cursor, $size);

            return Http::response([
                'data' => $page->map(fn (string $publishedAt): array => [
                    'id' => (string) CarbonImmutable::parse($publishedAt)->getTimestamp(),
                    'text' => "Post of {$publishedAt}",
                    'created_at' => $publishedAt,
                ])->values()->all(),
                'meta' => (int) $cursor + $size >= $posts->count() ? [] : ['next_token' => (string) ((int) $cursor + $size)],
            ]);
        }

        $id = Str::of($request->url())->after('/tweets/')->before('?')->toString();

        return Http::response(['data' => ['id' => $id, 'public_metrics' => ['like_count' => 3, 'reply_count' => 1, 'retweet_count' => 0, 'quote_count' => 0, 'bookmark_count' => 0, 'impression_count' => 50]]]);
    });
});

function xHistorySpentMicros(): int
{
    return -(int) WalletTransaction::query()->whereIn('type', [TransactionType::Charge, TransactionType::Refund])->sum('amount_micros');
}

function xHistoryImport(SocialAccount $channel): AnalyticsSyncState
{
    return AnalyticsSyncState::query()->forIdentity($channel)->forCollector(SyncCollector::PublicationBackfill)->sole();
}

test('turning Insights on for the first time imports and measures the latest posts', function (): void {
    ($this->credit)(Micros::fromDollars(10));

    ($this->toggle)(true);

    expect(AnalyticsPublication::query()->count())->toBe(10)
        ->and(AnalyticsPublicationDailySnapshot::query()->count())->toBe(10)
        ->and(xHistoryImport($this->channel)->status)->toBe(SyncStatus::Partial)
        ->and(xHistorySpentMicros())->toBe(Operation::XPostRead->costMicros(10));
});

test('turning Insights off and on again never imports or charges twice', function (): void {
    ($this->credit)(Micros::fromDollars(10));
    ($this->toggle)(true);
    $spent = xHistorySpentMicros();

    ($this->toggle)(false);
    $this->travel(10)->days();
    ($this->toggle)(true);
    ($this->credit)(Micros::fromDollars(20));

    expect(xHistorySpentMicros())->toBe($spent)
        ->and(AnalyticsPublication::query()->count())->toBe(10);
});

test('turned on without a balance, the import runs once money lands', function (): void {
    ($this->toggle)(true);

    expect(AnalyticsPublication::query()->count())->toBe(0)
        ->and(xHistoryImport($this->channel)->isTerminal())->toBeFalse();
    Http::assertNothingSent();

    ($this->credit)(Micros::fromDollars(10));

    expect(AnalyticsPublicationDailySnapshot::query()->count())->toBe(10)
        ->and(xHistoryImport($this->channel)->isTerminal())->toBeTrue();
});

test('an import the balance stopped goes on from where it was, and measures the posts it left', function (): void {
    ($this->credit)(Operation::XPostRead->costMicros(7));
    ($this->toggle)(true);

    $importedBefore = AnalyticsPublication::query()->count();
    $measuredBefore = AnalyticsPublicationDailySnapshot::query()->count();

    ($this->credit)(Micros::fromDollars(10));

    expect($importedBefore)->toBe(5)
        ->and($measuredBefore)->toBe(5)
        ->and(AnalyticsPublication::query()->count())->toBe(10)
        ->and(AnalyticsPublicationDailySnapshot::query()->count())->toBe(10)
        ->and(xHistorySpentMicros())->toBe(Operation::XPostRead->costMicros(10));
});

test('an import turned off midway goes on when Insights are back on', function (): void {
    ($this->credit)(Operation::XPostRead->costMicros(5));
    ($this->toggle)(true);
    ($this->toggle)(false);
    ($this->credit)(Micros::fromDollars(10));

    expect(AnalyticsPublication::query()->count())->toBe(5)
        ->and(AnalyticsPublicationDailySnapshot::query()->count())->toBe(0)
        ->and(xHistorySpentMicros())->toBe(Operation::XPostRead->costMicros(5));

    ($this->toggle)(true);

    expect(AnalyticsPublicationDailySnapshot::query()->count())->toBe(10)
        ->and(xHistorySpentMicros())->toBe(Operation::XPostRead->costMicros(10));
});

test('a reconnected channel does not import its history again', function (): void {
    ($this->credit)(Micros::fromDollars(10));
    ($this->toggle)(true);
    $spent = xHistorySpentMicros();
    $identity = $this->channel->platform_user_id;
    $this->channel->delete();
    $this->travel(5)->days();
    $this->x->posts->push(now('UTC')->subDays(2));

    $this->channel = SocialAccount::factory()->x()->create([
        'workspace_id' => $this->owner->current_workspace_id,
        'platform_user_id' => $identity,
        'token_expires_at' => now()->addDays(30),
    ]);
    ($this->toggle)(true);

    expect(xHistoryImport($this->channel)->social_account_id)->toBe($this->channel->id)
        ->and(AnalyticsPublication::query()->count())->toBe(10)
        ->and(xHistorySpentMicros())->toBe($spent);
});

test('a post published while Insights were off is never measured after the import', function (): void {
    ($this->credit)(Micros::fromDollars(10));
    ($this->toggle)(true);
    ($this->toggle)(false);
    $this->travel(5)->days();
    $publishedWhileOff = analyticsPublicationFor($this->channel, ['provider_published_at' => now('UTC')->subDays(2)]);
    $this->travel(1)->hours();
    ($this->toggle)(true);
    $this->artisan('analytics:dispatch-publication-metrics')->assertSuccessful();

    expect($publishedWhileOff->dailySnapshots()->exists())->toBeFalse();
});

test('an import whose cursor expired while Insights were off goes on below what it read, never over the time off', function (): void {
    ($this->credit)(Operation::XPostRead->costMicros(5));
    ($this->toggle)(true);
    ($this->toggle)(false);
    $this->travel(5)->days();
    $this->x->posts->push(now('UTC')->subDays(2));
    $this->x->rejectsCursor = true;
    $publishedWhileOff = now('UTC')->subDays(2);

    ($this->credit)(Micros::fromDollars(10));
    ($this->toggle)(true);
    $this->travel(3)->hours();
    $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();

    expect(AnalyticsPublication::query()->count())->toBe(10)
        ->and(AnalyticsPublicationDailySnapshot::query()->count())->toBe(10)
        ->and(AnalyticsPublication::query()->max('provider_published_at') < $publishedWhileOff->toDateTimeString())->toBeTrue()
        ->and(xHistorySpentMicros())->toBe(Operation::XPostRead->costMicros(15));
});

test('an import X refused is refunded, and goes on when Insights are turned on again', function (int $status): void {
    ($this->credit)(Micros::fromDollars(10));
    $this->x->listStatus = $status;
    ($this->toggle)(true);

    expect(xHistorySpentMicros())->toBe(0)
        ->and(AnalyticsPublication::query()->count())->toBe(0);

    $this->x->listStatus = 200;
    ($this->toggle)(false);
    $this->travel(5)->minutes();
    ($this->toggle)(true);

    expect(AnalyticsPublicationDailySnapshot::query()->count())->toBe(10)
        ->and(xHistorySpentMicros())->toBe(Operation::XPostRead->costMicros(10));
})->with([402, 403, 503]);

test('the nightly discovery retries an import X refused', function (): void {
    ($this->credit)(Micros::fromDollars(10));
    $this->x->listStatus = 403;
    ($this->toggle)(true);
    $this->x->listStatus = 200;
    $this->travel(5)->minutes();

    $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();

    expect(AnalyticsPublicationDailySnapshot::query()->count())->toBe(10);
});

test('a timeout gives the import its reads back', function (): void {
    ($this->credit)(Micros::fromDollars(10));
    $this->x->timesOut = true;
    ($this->toggle)(true);
    $this->x->timesOut = false;
    ($this->toggle)(false);
    $this->travel(5)->minutes();
    ($this->toggle)(true);

    expect(AnalyticsPublicationDailySnapshot::query()->count())->toBe(10)
        ->and(xHistorySpentMicros())->toBe(Operation::XPostRead->costMicros(10));
});

test('a refunded read queues no further X reads', function (): void {
    ($this->credit)(Micros::fromDollars(10));
    Queue::fake([CollectAccountDailySnapshot::class, CheckWalletBalance::class, QueueXReadsAfterCredit::class]);
    $this->x->listStatus = 403;

    ($this->toggle)(true);

    expect(WalletTransaction::query()->where('type', TransactionType::Refund)->exists())->toBeTrue();
    Queue::assertNotPushed(QueueXReadsAfterCredit::class);
});

test('the imported posts are read once, and a post published afterwards at every scheduled age', function (): void {
    ($this->credit)(Micros::fromDollars(10));
    ($this->toggle)(true);
    $this->x->posts = collect();
    $publishedAfter = analyticsPublicationFor($this->channel, ['remote_id' => '2117330256323379666', 'provider_published_at' => now('UTC')->addMinute()]);

    Collection::range(1, 29)->each(function (): void {
        $this->travel(1)->days();
        $this->artisan('analytics:dispatch-publication-metrics')->assertSuccessful();
    });

    expect(AnalyticsPublicationDailySnapshot::query()->whereNot('publication_id', $publishedAfter->id)->count())->toBe(10)
        ->and($publishedAfter->dailySnapshots()->count())->toBe(6)
        ->and(xHistorySpentMicros())->toBe(Operation::XPostRead->costMicros(16));
});

test('a channel that publishes nothing new pays nothing for the nightly discovery', function (): void {
    ($this->credit)(Micros::fromDollars(10));
    ($this->toggle)(true);
    $spent = xHistorySpentMicros();

    Collection::range(1, 5)->each(function (): void {
        $this->travel(1)->days();
        $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();
    });

    expect(xHistorySpentMicros())->toBe($spent);

    $this->x->posts->push(now('UTC')->subHour());
    $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();

    expect(AnalyticsPublication::query()->count())->toBe(11)
        ->and(xHistorySpentMicros())->toBe($spent + Operation::XPostRead->costMicros(1));
});

test('the nightly runs finish the import and measure the posts the balance left', function (): void {
    ($this->credit)(Operation::XPostRead->costMicros(5));
    ($this->toggle)(true);
    setWalletBalanceThroughLedger($this->account->wallet->refresh(), Micros::fromDollars(10));

    $this->artisan('analytics:dispatch-publication-metrics')->assertSuccessful();

    expect(AnalyticsPublicationDailySnapshot::query()->count())->toBe(5);

    $this->travel(3)->hours();
    $this->artisan('analytics:dispatch-publication-discovery')->assertSuccessful();

    expect(AnalyticsPublicationDailySnapshot::query()->count())->toBe(10)
        ->and(xHistorySpentMicros())->toBe(Operation::XPostRead->costMicros(10));
});

test('the posts a disconnected channel left unmeasured are read when it comes back', function (): void {
    ($this->credit)(Operation::XPostRead->costMicros(5));
    ($this->toggle)(true);
    $identity = $this->channel->platform_user_id;
    $this->channel->delete();
    $this->channel = SocialAccount::factory()->x()->create([
        'workspace_id' => $this->owner->current_workspace_id,
        'platform_user_id' => $identity,
        'token_expires_at' => now()->addDays(30),
    ]);

    ($this->credit)(Micros::fromDollars(10));
    ($this->toggle)(true);

    expect(AnalyticsPublicationDailySnapshot::query()->count())->toBe(10)
        ->and(xHistorySpentMicros())->toBe(Operation::XPostRead->costMicros(10));
});

test('the same X account in two workspaces of one account imports once in each and pays for each post once a day', function (): void {
    ($this->credit)(Micros::fromDollars(10));
    $otherWorkspace = Workspace::factory()->create(['account_id' => $this->account->id, 'user_id' => $this->owner->id]);
    $otherChannel = SocialAccount::factory()->x()->create([
        'workspace_id' => $otherWorkspace->id,
        'platform_user_id' => $this->channel->platform_user_id,
        'token_expires_at' => now()->addDays(30),
    ]);
    ($this->toggle)(true);

    expect(app(HasPendingXHistory::class)->execute($this->channel))->toBeFalse()
        ->and(app(HasPendingXHistory::class)->execute($otherChannel))->toBeTrue();

    app(UpdateChannelXAnalytics::class)->execute($otherChannel, true, $this->owner);

    expect(AnalyticsPublication::query()->where('social_account_id', $otherChannel->id)->count())->toBe(10)
        ->and(xHistorySpentMicros())->toBe(Operation::XPostRead->costMicros(10))
        ->and($this->account->wallet->fresh()->balance_micros)->toBe(Micros::fromDollars(10) - Operation::XPostRead->costMicros(10))
        ->and(walletLedgerFailedChecks($this->account->wallet))->toBe([]);
});

test('an account with fewer posts than the limit pays only for those it has, once', function (int $count): void {
    $this->x->posts = $this->x->posts->take($count);
    ($this->credit)(Micros::fromDollars(10));

    ($this->toggle)(true);
    ($this->toggle)(false);
    $this->travel(5)->minutes();
    ($this->toggle)(true);

    expect(AnalyticsPublicationDailySnapshot::query()->count())->toBe($count)
        ->and(xHistoryImport($this->channel)->status)->toBe(SyncStatus::Complete)
        ->and(xHistorySpentMicros())->toBe(Operation::XPostRead->costMicros($count));
})->with([0, 3]);

test('a limit too small for one page imports and charges nothing', function (int $limit): void {
    config()->set('trypost.analytics.x_backfill_limit', $limit);
    ($this->credit)(Micros::fromDollars(10));

    ($this->toggle)(true);

    expect(app(HasPendingXHistory::class)->execute($this->channel))->toBeFalse()
        ->and(xHistorySpentMicros())->toBe(0);
})->with([0, 3]);

test('a first read queued twice charges once even when the second runs the next day', function (): void {
    ($this->credit)(Micros::fromDollars(10));
    $this->channel->forceFill(['x_analytics_enabled_at' => now()->subDay()])->save();
    $publication = analyticsPublicationFor($this->channel, ['remote_id' => '2117330256323379666', 'provider_published_at' => now('UTC')->subHour()]);
    $today = now('UTC')->toDateString();

    CollectPublicationMetrics::dispatchSync($publication->id, $today, true);
    $this->travel(1)->days();
    CollectPublicationMetrics::dispatchSync($publication->id, $today, true);

    expect($publication->dailySnapshots()->count())->toBe(1)
        ->and(xHistorySpentMicros())->toBe(Operation::XPostRead->costMicros(1));
});

test('an import the balance or the switch stopped is not reported as running', function (): void {
    $importStatus = fn (): string => collect($this->actingAs($this->owner->fresh())
        ->get(route('app.channels.insights', $this->channel))
        ->inertiaProps('report.coverage'))
        ->firstWhere('collector', SyncCollector::PublicationBackfill->value)['status'];
    ($this->toggle)(true);

    expect($importStatus())->toBe(SyncStatus::Paused->value);

    setWalletBalanceThroughLedger($this->account->wallet->refresh(), Micros::fromDollars(10));

    expect($importStatus())->toBe(xHistoryImport($this->channel)->status->value)->not->toBe(SyncStatus::Paused->value);

    ($this->toggle)(false);

    expect($importStatus())->toBe(SyncStatus::Paused->value);
});
