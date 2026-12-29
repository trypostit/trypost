<?php

declare(strict_types=1);

use App\Actions\Analytics\QueueXReads;
use App\Actions\Inbox\RetryInboxSync;
use App\Actions\Inbox\UpdateChannelXInbox;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\SyncError;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Exceptions\Inbox\XInboxReadFailedException;
use App\Jobs\Analytics\QueueXReadsAfterCredit;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\InboxMessage;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    enableInboxOnlyFor(Platform::X);
    Queue::fake([CheckWalletBalance::class]);
    Notification::fake();
    Exceptions::fake();
    Sleep::fake();
    $this->freezeSecond();

    $this->account = SocialAccount::factory()->x()->withDirectMessageScopes()->create([
        'platform_user_id' => '1',
        'username' => 'brand',
        'x_inbox_enabled_at' => now()->subHour(),
    ]);
    subscribeAccount($this->account->workspace->account);
    $this->account->inboxSyncStates()->delete();
    $this->wallet = fundWalletThroughLedger($this->account->workspace->account->wallet, 10_000_000);
    $this->api = config('trypost.platforms.x.api');
});

function xSyncMention(string $id, array $overrides = []): array
{
    return [...['id' => $id, 'text' => '@brand hi', 'author_id' => '9', 'conversation_id' => $id, 'created_at' => now()->subMinute()->toIso8601ZuluString()], ...$overrides];
}

function xSyncReplyMention(string $id, string $rootId): array
{
    return xSyncMention($id, ['conversation_id' => $rootId, 'in_reply_to_user_id' => '1', 'referenced_tweets' => [['type' => 'replied_to', 'id' => $rootId]]]);
}

function xSyncMentionsPage(array $tweets, ?string $nextToken = null): array
{
    return [
        'data' => $tweets,
        'includes' => ['users' => [['id' => '9', 'name' => 'Fan', 'username' => 'fan']]],
        'meta' => Arr::whereNotNull(['result_count' => collect($tweets)->count(), 'newest_id' => data_get($tweets, '0.id'), 'next_token' => $nextToken]),
    ];
}

function xSyncDirectMessageEvent(string $id): array
{
    return ['id' => $id, 'event_type' => 'MessageCreate', 'text' => "Hello {$id}", 'sender_id' => '9', 'dm_conversation_id' => '1-9', 'participant_ids' => ['1', '9'], 'created_at' => now()->subMinute()->toIso8601ZuluString()];
}

function xSyncDirectMessagePage(array $events, array $meta = []): array
{
    return [
        'data' => $events,
        'includes' => ['users' => [['id' => '9', 'name' => 'Fan', 'username' => 'fan']]],
        'meta' => ['result_count' => collect($events)->count(), ...$meta],
    ];
}

function xSyncState(SocialAccount $account, ConversationKind $kind): InboxSyncState
{
    return InboxSyncState::query()->where('social_account_id', $account->id)->where('kind', $kind)->sole();
}

test('a mentions poll moves its cursor to the newest post and the next poll reads from there', function (): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Comment, 'cursor' => '900']);
    Http::fake(["{$this->api}/users/1/mentions*" => Http::sequence()
        ->push(xSyncMentionsPage([xSyncMention('1002'), xSyncMention('1001')]))
        ->push(xSyncMentionsPage([]))]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    expect(xSyncState($this->account, ConversationKind::Comment)->cursor)->toBe('1002');

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    expect(recordedRequests('/users/1/mentions')->pluck('since_id')->all())->toBe(['900', '1002'])
        ->and(xSyncState($this->account, ConversationKind::Comment)->cursor)->toBe('1002')
        ->and(InboxMessage::query()->where('social_account_id', $this->account->id)->count())->toBe(2)
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 100])
        ->and(walletRefundedMicros())->toBe(98 * 5_000 + 100 * 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a direct message poll moves its cursor to the newest event', function (): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::DirectMessage, 'cursor' => '5000']);
    Http::fake(["{$this->api}/dm_events*" => Http::sequence()
        ->push(xSyncDirectMessagePage([xSyncDirectMessageEvent('5003')]))
        ->push(xSyncDirectMessagePage([xSyncDirectMessageEvent('5003'), xSyncDirectMessageEvent('5002'), xSyncDirectMessageEvent('5001'), xSyncDirectMessageEvent('5000')]))]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::DirectMessage);

    expect(xSyncState($this->account, ConversationKind::DirectMessage)->cursor)->toBe('5003')
        ->and(InboxMessage::query()->where('social_account_id', $this->account->id)->orderBy('platform_message_id')->pluck('platform_message_id')->all())->toBe(['5001', '5002', '5003'])
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1, 10])
        ->and(walletRefundedMicros())->toBe(7 * 10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 4 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a poll the balance cannot cover is marked as waiting for funds', function (): void {
    setWalletBalanceThroughLedger($this->wallet, 1_000);
    Http::fake();

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    $state = xSyncState($this->account, ConversationKind::Comment);
    expect($state->sync_error)->toBe(SyncError::Unfunded)
        ->and($state->last_error)->toBeNull()
        ->and($state->syncError())->toBeNull()
        ->and($state->consecutive_failures)->toBe(0)
        ->and($state->next_sync_at->equalTo(now()->addMinutes(5)))->toBeTrue()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertNothingSent();
});

test('a poll that reads again clears the waiting for funds mark', function (): void {
    InboxSyncState::factory()->create([
        'social_account_id' => $this->account->id,
        'kind' => ConversationKind::Comment,
        'cursor' => '900',
        'sync_error' => SyncError::Unfunded,
    ]);
    Http::fake(["{$this->api}/users/1/mentions*" => Http::response(['meta' => ['result_count' => 0]])]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    expect(xSyncState($this->account, ConversationKind::Comment)->sync_error)->toBeNull()
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('x refusing direct messages for good shows messages as unavailable without reporting it', function (): void {
    Http::fake(["{$this->api}/dm_events*" => Http::response(['title' => 'Forbidden'], 403)]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::DirectMessage);

    $state = xSyncState($this->account, ConversationKind::DirectMessage);
    expect($state->syncError())->toBe(SyncError::MessagesUnavailable)
        ->and($state->consecutive_failures)->toBe(0)
        ->and($state->next_sync_at->equalTo(now()->addMinutes(5)))->toBeTrue()
        ->and(walletRefundedMicros())->toBe(10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Exceptions::assertNothingReported();
});

test('a read x refuses with 401 is refunded and expires the channel', function (): void {
    Http::fake(["{$this->api}/users/1/mentions*" => Http::response(['title' => 'Unauthorized'], 401)]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    expect($this->account->fresh()->status)->toBe(Status::TokenExpired)
        ->and(walletRefundedMicros())->toBe(500_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a mentions read x limits is refunded and comes back when the limit resets without counting a failure', function (): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Comment, 'cursor' => '900']);
    $resetAt = now()->addMinutes(40);
    $limited = ['x-rate-limit-reset' => (string) $resetAt->getTimestamp()];
    Http::fake(["{$this->api}/users/1/mentions*" => Http::response(['title' => 'Too Many Requests'], 429, $limited)]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    $state = xSyncState($this->account, ConversationKind::Comment);
    expect($state->next_sync_at->getTimestamp())->toBe($resetAt->getTimestamp())
        ->and($state->cursor)->toBe('900')
        ->and($state->consecutive_failures)->toBe(0)
        ->and($state->last_error)->toBeNull()
        ->and(walletRefundedMicros())->toBe(500_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Exceptions::assertNothingReported();
});

test('a later mentions page that fails stores the posts already paid for and records the failure', function (Closure $fail): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Comment, 'cursor' => '900']);
    Http::fake(["{$this->api}/users/1/mentions*" => $fail(Http::sequence()->push(xSyncMentionsPage([xSyncMention('1002'), xSyncMention('1001')], 'page-2')))]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    $state = xSyncState($this->account, ConversationKind::Comment);
    expect(InboxMessage::query()->where('social_account_id', $this->account->id)->orderBy('platform_message_id')->pluck('platform_message_id')->all())->toBe(['1001', '1002'])
        ->and($state->cursor)->toBe('900')
        ->and($state->consecutive_failures)->toBe(1)
        ->and($state->last_error)->not->toBeNull()
        ->and($state->sync_error)->not->toBe(SyncError::Unfunded)
        ->and($state->next_sync_at->equalTo(now()->addMinutes(2)))->toBeTrue()
        ->and(walletRefundedMicros())->toBe(98 * 5_000 + 100 * 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'a server error' => [fn (ResponseSequence $pages): ResponseSequence => $pages->push(['title' => 'Service Unavailable'], 503)],
    'a lost connection' => [fn (ResponseSequence $pages): ResponseSequence => $pages->pushFailedConnection()],
]);

test('a first page that fails is refunded in full, keeps the cursor and records the failure', function (ConversationKind $kind, string $path, string $cursor, int $hold, int $unitMicros, Closure $fail): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => $kind, 'cursor' => $cursor]);
    Http::fake(["{$this->api}{$path}*" => $fail(Http::sequence())]);

    SyncInboxAccount::dispatchSync($this->account->id, $kind);

    $state = xSyncState($this->account, $kind);
    expect(InboxMessage::query()->where('social_account_id', $this->account->id)->count())->toBe(0)
        ->and($state->cursor)->toBe($cursor)
        ->and($state->consecutive_failures)->toBe(1)
        ->and($state->last_error)->not->toBeNull()
        ->and($state->sync_error)->not->toBe(SyncError::Unfunded)
        ->and(walletCharges()->pluck('quantity')->all())->toBe([$hold])
        ->and(walletRefundedMicros())->toBe($hold * $unitMicros)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'mentions, a server error' => [ConversationKind::Comment, '/users/1/mentions', '900', 100, 5_000, fn (ResponseSequence $pages): ResponseSequence => $pages->push(['title' => 'Service Unavailable'], 503)],
    'mentions, a lost connection' => [ConversationKind::Comment, '/users/1/mentions', '900', 100, 5_000, fn (ResponseSequence $pages): ResponseSequence => $pages->pushFailedConnection()],
    'mentions, a bad request' => [ConversationKind::Comment, '/users/1/mentions', '900', 100, 5_000, fn (ResponseSequence $pages): ResponseSequence => $pages->push(['title' => 'Invalid Request'], 400)],
    'direct messages, a server error' => [ConversationKind::DirectMessage, '/dm_events', '{"newest_id":"500"}', 1, 10_000, fn (ResponseSequence $pages): ResponseSequence => $pages->push(['title' => 'Service Unavailable'], 503)],
]);

test('a first page that fails leaves the sync as it was, never synced and on its own cursor', function (): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Comment, 'cursor' => '900']);
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Mention, 'cursor' => '950']);
    Http::fake(["{$this->api}/users/1/mentions*" => Http::response(['title' => 'Service Unavailable'], 503)]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    $state = xSyncState($this->account, ConversationKind::Comment);
    expect($state->cursor)->toBe('900')
        ->and($state->last_synced_at)->toBeNull()
        ->and($state->consecutive_failures)->toBe(1);
});

test('a poll whose root read waited for funds and whose later page failed records the failure and is brought forward by a credit', function (): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Comment, 'cursor' => '900']);
    Http::fake(["{$this->api}/users/1/mentions*" => Http::sequence()
        ->push(xSyncMentionsPage([xSyncReplyMention('1002', '850'), xSyncMention('1001')], 'page-2'))
        ->whenEmpty(function () {
            setWalletBalanceThroughLedger($this->wallet, -496_000);

            return Http::response(['title' => 'Service Unavailable'], 503);
        })]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    $state = xSyncState($this->account, ConversationKind::Comment);
    expect(InboxMessage::query()->where('social_account_id', $this->account->id)->pluck('platform_message_id')->all())->toBe(['1001'])
        ->and($state->cursor)->toBe('900')
        ->and($state->consecutive_failures)->toBe(1)
        ->and($state->sync_error)->toBe(SyncError::Unfunded)
        ->and($state->last_error)->not->toBeNull()
        ->and($state->next_sync_at->equalTo(now()->addMinutes(2)))->toBeTrue()
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 100])
        ->and($this->wallet->fresh()->balance_micros)->toBe(4_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Exceptions::assertReported(XInboxReadFailedException::class);

    (new QueueXReadsAfterCredit($this->account->workspace->account_id))->handle(app(QueueXReads::class));

    expect(xSyncState($this->account, ConversationKind::Comment)->next_sync_at->equalTo(now()))->toBeTrue();
});

test('turning the inbox off during a poll stops the next page and does not wait for funds', function (): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Comment, 'cursor' => '900']);
    Http::fake(["{$this->api}/users/1/mentions*" => function () {
        SocialAccount::query()->findOrFail($this->account->id)->forceFill(['x_inbox_enabled_at' => null])->save();

        return Http::response(xSyncMentionsPage([xSyncMention('1002'), xSyncMention('1001')], 'page-2'));
    }]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    $state = xSyncState($this->account, ConversationKind::Comment);
    expect(recordedRequests('/users/1/mentions'))->toHaveCount(1)
        ->and(InboxMessage::query()->where('social_account_id', $this->account->id)->orderBy('platform_message_id')->pluck('platform_message_id')->all())->toBe(['1001', '1002'])
        ->and($state->cursor)->toBe('900')
        ->and($state->last_error)->toBeNull()
        ->and($state->consecutive_failures)->toBe(0)
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('turning the inbox off before a root read holds the reply back without buying the root or waiting for funds', function (): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Comment, 'cursor' => '900']);
    Http::fake([
        "{$this->api}/users/1/mentions*" => function () {
            SocialAccount::query()->findOrFail($this->account->id)->forceFill(['x_inbox_enabled_at' => null])->save();

            return Http::response(xSyncMentionsPage([xSyncReplyMention('1002', '850'), xSyncMention('1001')]));
        },
        "{$this->api}/tweets/850*" => Http::response(['data' => ['id' => '850', 'author_id' => '1', 'text' => 'Root', 'created_at' => now()->subHour()->toIso8601ZuluString()]]),
    ]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    $state = xSyncState($this->account, ConversationKind::Comment);
    expect(recordedRequests('/tweets/850'))->toHaveCount(0)
        ->and(InboxMessage::query()->where('social_account_id', $this->account->id)->pluck('platform_message_id')->all())->toBe(['1001'])
        ->and($state->cursor)->toBe('900')
        ->and($state->last_error)->toBeNull()
        ->and($state->consecutive_failures)->toBe(0)
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('turning the inbox off and on during a poll keeps the cursor it cleared, so the next poll starts when it was turned on', function (): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Comment, 'cursor' => '900']);
    $owner = $this->account->workspace->account->owner;
    Http::fake(["{$this->api}/users/1/mentions*" => function () use ($owner) {
        if (recordedRequests('/users/1/mentions')->isEmpty()) {
            app(UpdateChannelXInbox::class)->execute(SocialAccount::query()->findOrFail($this->account->id), false, $owner);
            $this->travel(1)->minute();
            app(UpdateChannelXInbox::class)->execute(SocialAccount::query()->findOrFail($this->account->id), true, $owner);

            return Http::response(xSyncMentionsPage([xSyncMention('1002'), xSyncMention('1001')], 'page-2'));
        }

        return Http::response(xSyncMentionsPage([]));
    }]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    expect(xSyncState($this->account, ConversationKind::Comment)->cursor)->toBeNull()
        ->and(xSyncState($this->account, ConversationKind::Comment)->next_sync_at)->toBeNull()
        ->and(recordedRequests('/users/1/mentions'))->toHaveCount(1);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    $request = recordedRequests('/users/1/mentions')->last();
    expect($request->data())->not->toHaveKey('since_id')
        ->and($request['start_time'])->toBe($this->account->fresh()->x_inbox_enabled_at->toIso8601ZuluString())
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('turning the inbox off and on within the same second during a poll keeps the cursor and the next sync it cleared', function (): void {
    $this->account->forceFill(['x_inbox_enabled_at' => now()])->save();
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Comment, 'cursor' => '900', 'next_sync_at' => now()->subMinute()]);
    $owner = $this->account->workspace->account->owner;
    Http::fake(["{$this->api}/users/1/mentions*" => function () use ($owner) {
        app(UpdateChannelXInbox::class)->execute(SocialAccount::query()->findOrFail($this->account->id), false, $owner);
        app(UpdateChannelXInbox::class)->execute(SocialAccount::query()->findOrFail($this->account->id), true, $owner);

        return Http::response(xSyncMentionsPage([
            xSyncMention('1002', ['created_at' => now()->toIso8601ZuluString()]),
            xSyncMention('1001', ['created_at' => now()->toIso8601ZuluString()]),
        ]));
    }]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    $state = xSyncState($this->account, ConversationKind::Comment);
    expect($this->account->fresh()->x_inbox_enabled_at->equalTo(now()))->toBeTrue()
        ->and($state->cursor)->toBeNull()
        ->and($state->next_sync_at)->toBeNull()
        ->and(InboxMessage::query()->where('social_account_id', $this->account->id)->count())->toBe(2)
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('turning the inbox off and on while a later page of a poll fails keeps the next sync it cleared, counts no failure and still reports the error', function (): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Comment, 'cursor' => '900', 'consecutive_failures' => 4]);
    $owner = $this->account->workspace->account->owner;
    Http::fake(["{$this->api}/users/1/mentions*" => function () use ($owner) {
        if (recordedRequests('/users/1/mentions')->isEmpty()) {
            return Http::response(xSyncMentionsPage([xSyncMention('1002'), xSyncMention('1001')], 'page-2'));
        }

        app(UpdateChannelXInbox::class)->execute(SocialAccount::query()->findOrFail($this->account->id), false, $owner);
        $this->travel(1)->minute();
        app(UpdateChannelXInbox::class)->execute(SocialAccount::query()->findOrFail($this->account->id), true, $owner);

        return Http::response(['title' => 'Service Unavailable'], 503);
    }]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    $state = xSyncState($this->account, ConversationKind::Comment);
    expect($state->cursor)->toBeNull()
        ->and($state->next_sync_at)->toBeNull()
        ->and($state->consecutive_failures)->toBe(4)
        ->and(InboxMessage::query()->where('social_account_id', $this->account->id)->orderBy('platform_message_id')->pluck('platform_message_id')->all())->toBe(['1001', '1002'])
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 100])
        ->and(walletRefundedMicros())->toBe(98 * 5_000 + 100 * 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Exceptions::assertReported(XInboxReadFailedException::class);
});

test('a try again or a reconnect during the first direct message poll keeps the cursor and the next sync it found', function (Closure $makeDue): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::DirectMessage, 'cursor' => null, 'next_sync_at' => now()->addMinutes(15)]);
    Http::fake(["{$this->api}/dm_events*" => function () use ($makeDue) {
        if (recordedRequests('/dm_events')->isEmpty()) {
            $makeDue($this->account);

            return Http::response(xSyncDirectMessagePage([xSyncDirectMessageEvent('5003')]));
        }

        return Http::response(xSyncDirectMessagePage([xSyncDirectMessageEvent('5003'), xSyncDirectMessageEvent('5002'), xSyncDirectMessageEvent('5001')]));
    }]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::DirectMessage);

    $state = xSyncState($this->account, ConversationKind::DirectMessage);
    expect($state->cursor)->toBe('5003')
        ->and($state->next_sync_at->equalTo(now()->addMinutes(SyncInboxAccount::pollMinutes($this->account, ConversationKind::DirectMessage, null))))->toBeTrue()
        ->and(InboxMessage::query()->where('social_account_id', $this->account->id)->orderBy('platform_message_id')->pluck('platform_message_id')->all())->toBe(['5001', '5002', '5003'])
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1, 10])
        ->and(walletRefundedMicros())->toBe(8 * 10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'try again' => [function (SocialAccount $account): void {
        Queue::fake([CheckWalletBalance::class, SyncInboxAccount::class]);
        RetryInboxSync::execute($account, ConversationKind::DirectMessage);
    }],
    'a reconnect' => [fn (SocialAccount $account) => InboxSyncState::makeDue($account->id)],
]);

test('an x backfill whose second page fails stays unfinished and keeps the posts already paid for', function (): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Comment, 'cursor' => '900', 'backfilled_at' => null]);
    Http::fake(["{$this->api}/users/1/mentions*" => Http::sequence()
        ->push(xSyncMentionsPage([xSyncMention('1002'), xSyncMention('1001')], 'page-2'))
        ->push(['title' => 'Service Unavailable'], 503)]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment, true);

    $state = xSyncState($this->account, ConversationKind::Comment);
    expect(InboxMessage::query()->where('social_account_id', $this->account->id)->orderBy('platform_message_id')->pluck('platform_message_id')->all())->toBe(['1001', '1002'])
        ->and($state->backfilled_at)->toBeNull()
        ->and($state->cursor)->toBe('900')
        ->and($state->consecutive_failures)->toBe(1)
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 100])
        ->and(walletRefundedMicros())->toBe(98 * 5_000 + 100 * 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a dead token on a later page stores what was read, keeps the cursor and expires the channel', function (ConversationKind $kind, string $path, Closure $pages, string $cursor, int $refundedMicros, int $spentMicros): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => $kind, 'cursor' => $cursor]);
    Http::fake([config('trypost.platforms.x.api').$path => $pages()->push(['title' => 'Unauthorized'], 401)]);

    SyncInboxAccount::dispatchSync($this->account->id, $kind);

    $state = xSyncState($this->account, $kind);
    expect(InboxMessage::query()->where('social_account_id', $this->account->id)->count())->toBe(2)
        ->and($state->cursor)->toBe($cursor)
        ->and($state->last_synced_at->equalTo(now()))->toBeTrue()
        ->and($this->account->fresh()->status)->toBe(Status::TokenExpired)
        ->and(walletCharges()->last()->refundedMicros())->toBe(-walletCharges()->last()->amount_micros)
        ->and(walletRefundedMicros())->toBe($refundedMicros)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - $spentMicros)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'mentions' => [ConversationKind::Comment, '/users/1/mentions*', fn () => Http::sequence()->push(xSyncMentionsPage([xSyncMention('1002'), xSyncMention('1001')], 'page-2')), '900', 98 * 5_000 + 100 * 5_000, 2 * 5_000],
    'direct messages' => [ConversationKind::DirectMessage, '/dm_events*', fn () => Http::sequence()
        ->push(xSyncDirectMessagePage([xSyncDirectMessageEvent('5002')]))
        ->push(xSyncDirectMessagePage([xSyncDirectMessageEvent('5002'), xSyncDirectMessageEvent('5001')], ['next_token' => 'older'])), '5000', 9 * 10_000 + 100 * 10_000, 2 * 10_000],
]);

test('a dead token on a root read stores the mentions already paid for, keeps the cursor and expires the channel', function (): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Comment, 'cursor' => '900']);
    Http::fake([
        "{$this->api}/users/1/mentions*" => Http::response(xSyncMentionsPage([xSyncReplyMention('1002', '850'), xSyncMention('1001')])),
        "{$this->api}/tweets/850*" => Http::response(['title' => 'Unauthorized'], 401),
    ]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment);

    $state = xSyncState($this->account, ConversationKind::Comment);
    expect(InboxMessage::query()->where('social_account_id', $this->account->id)->pluck('platform_message_id')->all())->toBe(['1001'])
        ->and($state->cursor)->toBe('900')
        ->and($state->last_synced_at->equalTo(now()))->toBeTrue()
        ->and($this->account->fresh()->status)->toBe(Status::TokenExpired)
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 1])
        ->and(walletRefundedMicros())->toBe(98 * 5_000 + 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('direct messages refused after the first page store the messages already paid for and show messages as unavailable', function (): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::DirectMessage, 'cursor' => '5000']);
    Http::fake(["{$this->api}/dm_events*" => Http::sequence()
        ->push(xSyncDirectMessagePage([xSyncDirectMessageEvent('5002')]))
        ->push(xSyncDirectMessagePage([xSyncDirectMessageEvent('5002'), xSyncDirectMessageEvent('5001')], ['next_token' => 'older']))
        ->push(['title' => 'Forbidden'], 403)]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::DirectMessage);

    $state = xSyncState($this->account, ConversationKind::DirectMessage);
    expect(InboxMessage::query()->where('social_account_id', $this->account->id)->orderBy('platform_message_id')->pluck('platform_message_id')->all())->toBe(['5001', '5002'])
        ->and($state->cursor)->toBe('5000')
        ->and($state->syncError())->toBe(SyncError::MessagesUnavailable)
        ->and(walletRefundedMicros())->toBe(9 * 10_000 + 100 * 10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Exceptions::assertNothingReported();
});

test('a reconnect backfill of x reads from the stored cursors instead of buying the backfill window again', function (): void {
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Comment, 'cursor' => '900', 'backfilled_at' => now()->subDay()]);
    InboxSyncState::factory()->create(['social_account_id' => $this->account->id, 'kind' => ConversationKind::DirectMessage, 'cursor' => '5000', 'backfilled_at' => now()->subDay()]);
    Http::fake([
        "{$this->api}/users/1/mentions*" => Http::response(['meta' => ['result_count' => 0]]),
        "{$this->api}/dm_events*" => Http::response(['data' => [['id' => '5000', 'event_type' => 'MessageCreate', 'sender_id' => '9', 'dm_conversation_id' => '1-9', 'created_at' => now()->subDay()->toIso8601ZuluString()]]]),
    ]);

    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::Comment, true);
    SyncInboxAccount::dispatchSync($this->account->id, ConversationKind::DirectMessage, true);

    expect(recordedRequests('/users/1/mentions')->sole()['since_id'])->toBe('900')
        ->and(recordedRequests('/users/1/mentions')->sole()['start_time'])->toBe(now()->subHour()->toIso8601ZuluString())
        ->and(recordedRequests('/dm_events')->sole()['max_results'])->toBe(1)
        ->and(xSyncState($this->account, ConversationKind::Comment)->cursor)->toBe('900')
        ->and(xSyncState($this->account, ConversationKind::DirectMessage)->cursor)->toBe('5000')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 1])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});
