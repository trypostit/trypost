<?php

declare(strict_types=1);

use App\Actions\Analytics\UpdateChannelXAnalytics;
use App\Enums\Analytics\SyncCollector;
use App\Enums\Analytics\SyncStatus;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Jobs\Analytics\QueueXReadsAfterCredit;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\AnalyticsPublication;
use App\Models\AnalyticsPublicationDailySnapshot;
use App\Models\AnalyticsSyncState;
use App\Models\SocialAccount;
use App\Models\WalletTransaction;
use App\Support\Wallet\Micros;
use Illuminate\Http\Client\Request;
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

    $startedAt = now('UTC');
    $api = config('trypost.platforms.x.api');
    Http::fake(function (Request $request) use ($api, $startedAt) {
        if (Str::startsWith($request->url(), "{$api}/users/")) {
            $offset = (int) data_get($request->data(), 'pagination_token', 0);
            $size = (int) data_get($request->data(), 'max_results');

            return Http::response([
                'data' => collect(range($offset + 1, $offset + $size))->map(fn (int $number): array => [
                    'id' => (string) (1900000000000001000 - $number),
                    'text' => "Post {$number}",
                    'created_at' => $startedAt->subDays($number)->toIso8601ZuluString(),
                ])->filter(fn (array $post): bool => $post['created_at'] >= data_get($request->data(), 'start_time'))->values()->all(),
                'meta' => $offset + $size >= X_HISTORY_POSTS ? [] : ['next_token' => (string) ($offset + $size)],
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

test('turning Insights on for the first time imports and measures the latest posts', function () {
    ($this->credit)(Micros::fromDollars(10));

    ($this->toggle)(true);

    expect(AnalyticsPublication::query()->count())->toBe(10)
        ->and(AnalyticsPublicationDailySnapshot::query()->count())->toBe(10)
        ->and(xHistoryImport($this->channel)->status)->toBe(SyncStatus::Partial)
        ->and(xHistorySpentMicros())->toBe(Operation::XPostRead->costMicros(20));
});

test('turning Insights off and on again never imports or charges twice', function () {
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

test('turned on without a balance, the import runs once money lands', function () {
    ($this->toggle)(true);

    expect(AnalyticsPublication::query()->count())->toBe(0)
        ->and(xHistoryImport($this->channel)->isTerminal())->toBeFalse();
    Http::assertNothingSent();

    ($this->credit)(Micros::fromDollars(10));

    expect(AnalyticsPublicationDailySnapshot::query()->count())->toBe(10)
        ->and(xHistoryImport($this->channel)->isTerminal())->toBeTrue();
});

test('an import the balance stopped goes on from where it was, and measures the posts it left', function () {
    ($this->credit)(Operation::XPostRead->costMicros(7));
    ($this->toggle)(true);

    $importedBefore = AnalyticsPublication::query()->count();
    $measuredBefore = AnalyticsPublicationDailySnapshot::query()->count();

    ($this->credit)(Micros::fromDollars(10));

    expect($importedBefore)->toBe(5)
        ->and($measuredBefore)->toBe(2)
        ->and(AnalyticsPublication::query()->count())->toBe(10)
        ->and(AnalyticsPublicationDailySnapshot::query()->count())->toBe(10)
        ->and(xHistorySpentMicros())->toBe(Operation::XPostRead->costMicros(20));
});

test('an import turned off midway goes on when Insights are back on', function () {
    ($this->credit)(Operation::XPostRead->costMicros(5));
    ($this->toggle)(true);
    ($this->toggle)(false);
    ($this->credit)(Micros::fromDollars(10));

    expect(AnalyticsPublication::query()->count())->toBe(5);

    ($this->toggle)(true);

    expect(AnalyticsPublicationDailySnapshot::query()->count())->toBe(10)
        ->and(xHistorySpentMicros())->toBe(Operation::XPostRead->costMicros(20));
});

test('a reconnected channel does not import its history again', function () {
    ($this->credit)(Micros::fromDollars(10));
    ($this->toggle)(true);
    $spent = xHistorySpentMicros();
    $identity = $this->channel->platform_user_id;
    $this->channel->delete();

    $this->channel = SocialAccount::factory()->x()->create([
        'workspace_id' => $this->owner->current_workspace_id,
        'platform_user_id' => $identity,
        'token_expires_at' => now()->addDays(30),
    ]);
    ($this->toggle)(true);

    expect(xHistoryImport($this->channel)->social_account_id)->toBe($this->channel->id)
        ->and(xHistorySpentMicros())->toBe($spent);
});

test('a post published while Insights were off is never measured after the import', function () {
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
