<?php

declare(strict_types=1);

use App\Dto\Inbox\IncomingMedia;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Enums\Inbox\SyncOutcome;
use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\Operation;
use App\Exceptions\Inbox\DirectMessagesUnavailableException;
use App\Exceptions\Inbox\XInboxReadFailedException;
use App\Exceptions\TokenExpiredException;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\SocialAccount;
use App\Services\Inbox\Drivers\XInboxDriver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    enableInboxOnlyFor(Platform::X);
    Queue::fake([CheckWalletBalance::class]);

    $this->enabledAt = now()->subHour()->startOfSecond()->toImmutable();
    $this->account = SocialAccount::factory()->x()->create([
        'platform_user_id' => '1',
        'username' => 'brand',
        'x_inbox_enabled_at' => $this->enabledAt,
    ]);
    subscribeAccount($this->account->workspace->account);
    $this->wallet = fundWalletThroughLedger($this->account->workspace->account->wallet, 10_000_000);
    $this->since = now()->subDays(30)->toImmutable();
});

function xDirectMessageEvent(string $id, array $overrides = []): array
{
    return [
        'id' => $id,
        'event_type' => 'MessageCreate',
        'text' => "Hello {$id}",
        'sender_id' => '9',
        'dm_conversation_id' => '1-9',
        'participant_ids' => ['1', '9'],
        'created_at' => now()->subMinutes(5)->toIso8601ZuluString(),
        ...$overrides,
    ];
}

function xDirectMessagePage(array $events, array $meta = []): array
{
    return [
        'data' => $events,
        'includes' => ['users' => [
            ['id' => '9', 'name' => 'Fan', 'username' => 'fan', 'profile_image_url' => 'https://pbs.example/fan.png'],
            ['id' => '1', 'name' => 'Brand', 'username' => 'brand', 'profile_image_url' => 'https://pbs.example/brand.png'],
        ]],
        'meta' => ['result_count' => collect($events)->count(), ...$meta],
    ];
}

function xDirectMessagesUrl(): string
{
    return config('trypost.platforms.x.api').'/dm_events*';
}

test('no new message costs one probe the first time and nothing on the next poll the same day', function (): void {
    Http::fake([xDirectMessagesUrl() => Http::response(xDirectMessagePage([xDirectMessageEvent('5000')]))]);

    $first = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);
    $second = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, $first->cursor, $this->since);

    expect($first->messages)->toBe([])
        ->and($first->cursor)->toBe('5000')
        ->and($second->messages)->toBe([])
        ->and($second->cursor)->toBe('5000')
        ->and(recordedRequests('/dm_events')->map(fn (Request $request): mixed => $request['max_results'])->all())->toBe([1, 1])
        ->and(recordedRequests('/dm_events')->first()['event_types'])->toBe('MessageCreate')
        ->and(recordedRequests('/dm_events')->first()['dm_event.fields'])->toBe('created_at,dm_conversation_id,sender_id,participant_ids,attachments,text')
        ->and(walletCharges()->pluck('operation')->unique()->all())->toBe([Operation::XDirectMessageEventRead])
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1, 1])
        ->and(walletRefundedMicros())->toBe(10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('new messages are read back to the cursor and charged once each', function (): void {
    Http::fake([xDirectMessagesUrl() => Http::sequence()
        ->push(xDirectMessagePage([xDirectMessageEvent('5003')]))
        ->push(xDirectMessagePage([xDirectMessageEvent('5003'), xDirectMessageEvent('5002'), xDirectMessageEvent('5001'), xDirectMessageEvent('5000')], ['next_token' => 'older']))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);
    $message = $result->messages[0];

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['5003', '5002', '5001'])
        ->and($result->cursor)->toBe('5003')
        ->and($message->kind)->toBe(ConversationKind::DirectMessage)
        ->and($message->direction)->toBe(MessageDirection::Inbound)
        ->and($message->subject->platformId)->toBe('1-9')
        ->and($message->subject->participant?->username)->toBe('fan')
        ->and($message->subject->participant?->name)->toBe('Fan')
        ->and($message->subject->participant?->avatarUrl)->toBe('https://pbs.example/fan.png')
        ->and($message->authorPlatformId)->toBe('9')
        ->and($message->authorUsername)->toBe('fan')
        ->and($message->body)->toBe('Hello 5003')
        ->and(recordedRequests('/dm_events')->map(fn (Request $request): mixed => $request['max_results'])->all())->toBe([1, 10])
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1, 10])
        ->and(walletRefundedMicros())->toBe(7 * 10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 4 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(2);
});

test('a stored cursor after a long gap stops at the backfill window and leaves older messages out', function (): void {
    $this->account->forceFill(['x_inbox_enabled_at' => now()->subMonths(3)])->save();
    Http::fake([xDirectMessagesUrl() => Http::sequence()
        ->push(xDirectMessagePage([xDirectMessageEvent('5003')]))
        ->push(xDirectMessagePage([
            xDirectMessageEvent('5003'),
            xDirectMessageEvent('5002', ['created_at' => $this->since->subMinute()->toIso8601ZuluString()]),
            xDirectMessageEvent('5001', ['created_at' => $this->since->subDay()->toIso8601ZuluString()]),
        ], ['next_token' => 'older']))
        ->push(xDirectMessagePage([xDirectMessageEvent('5000', ['created_at' => $this->since->subDays(2)->toIso8601ZuluString()])]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '4000', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['5003'])
        ->and($result->cursor)->toBe('5003')
        ->and(recordedRequests('/dm_events')->map(fn (Request $request): mixed => $request['max_results'])->all())->toBe([1, 10])
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1, 10])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a probe after a long gap whose newest message predates the backfill window reads nothing more and moves the cursor to it', function (): void {
    $this->account->forceFill(['x_inbox_enabled_at' => now()->subMonths(3)])->save();
    Http::fake([xDirectMessagesUrl() => Http::sequence()
        ->push(xDirectMessagePage([xDirectMessageEvent('5003', ['created_at' => $this->since->subDay()->toIso8601ZuluString()])]))
        ->push(xDirectMessagePage([xDirectMessageEvent('5003'), xDirectMessageEvent('5002')]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '4000', $this->since);

    expect($result->messages)->toBe([])
        ->and($result->cursor)->toBe('5003')
        ->and(recordedRequests('/dm_events')->map(fn (Request $request): mixed => $request['max_results'])->all())->toBe([1])
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('the first read stops at the moment the inbox was turned on', function (): void {
    Http::fake([xDirectMessagesUrl() => Http::sequence()
        ->push(xDirectMessagePage([xDirectMessageEvent('5003')]))
        ->push(xDirectMessagePage([
            xDirectMessageEvent('5003'),
            xDirectMessageEvent('5002', ['created_at' => $this->enabledAt->addMinute()->toIso8601ZuluString()]),
            xDirectMessageEvent('5001', ['created_at' => $this->enabledAt->subMinutes(10)->toIso8601ZuluString()]),
        ], ['next_token' => 'older']))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, null, $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['5003', '5002'])
        ->and($result->cursor)->toBe('5003')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1, 10])
        ->and(walletRefundedMicros())->toBe(8 * 10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(2);
});

test('a first read whose newest message predates turning the inbox on reads nothing more', function (): void {
    $old = fn (string $id): array => xDirectMessageEvent($id, ['created_at' => $this->enabledAt->subMinutes(10)->toIso8601ZuluString()]);
    Http::fake([xDirectMessagesUrl() => Http::sequence()
        ->push(xDirectMessagePage([$old('5100')]))
        ->push(xDirectMessagePage(collect(range(5100, 5001))->map(fn (int $id): array => $old((string) $id))->all(), ['next_token' => 'older']))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, null, $this->since);

    expect($result->messages)->toBe([])
        ->and($result->cursor)->toBe('5100')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1])
        ->and(walletRefundedMicros())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(1);
});

test('one new message among old ones costs the probe and a small page', function (): void {
    Http::fake([xDirectMessagesUrl() => Http::sequence()
        ->push(xDirectMessagePage([xDirectMessageEvent('5003')]))
        ->push(xDirectMessagePage([xDirectMessageEvent('5003'), ...collect(range(5000, 4992))->map(fn (int $id): array => xDirectMessageEvent((string) $id))->all()], ['next_token' => 'older']))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['5003'])
        ->and($result->cursor)->toBe('5003')
        ->and(recordedRequests('/dm_events')->map(fn (Request $request): mixed => $request['max_results'])->all())->toBe([1, 10])
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1, 10])
        ->and(walletRefundedMicros())->toBe(10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(2);
});

test('a small page of only new messages goes on with full pages', function (): void {
    Http::fake([xDirectMessagesUrl() => Http::sequence()
        ->push(xDirectMessagePage([xDirectMessageEvent('5020')]))
        ->push(xDirectMessagePage(collect(range(5020, 5011))->map(fn (int $id): array => xDirectMessageEvent((string) $id))->all(), ['next_token' => 'older']))
        ->push(xDirectMessagePage(collect(range(5010, 5000))->map(fn (int $id): array => xDirectMessageEvent((string) $id))->all(), ['next_token' => 'oldest']))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect($result->messages)->toHaveCount(20)
        ->and($result->cursor)->toBe('5020')
        ->and(recordedRequests('/dm_events')->map(fn (Request $request): mixed => $request['max_results'])->all())->toBe([1, 10, 100])
        ->and(recordedRequests('/dm_events')->last()['pagination_token'])->toBe('older')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1, 10, 100])
        ->and(walletRefundedMicros())->toBe((1 + 89) * 10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 21 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(3);
});

test('the channel\'s own messages are outbound', function (): void {
    Http::fake([xDirectMessagesUrl() => Http::sequence()
        ->push(xDirectMessagePage([xDirectMessageEvent('5001', ['sender_id' => '1'])]))
        ->push(xDirectMessagePage([xDirectMessageEvent('5001', ['sender_id' => '1']), xDirectMessageEvent('5000')]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);
    $message = $result->messages[0];

    expect($result->messages)->toHaveCount(1)
        ->and($message->direction)->toBe(MessageDirection::Outbound)
        ->and($message->authorPlatformId)->toBe('1')
        ->and($message->subject->platformId)->toBe('1-9')
        ->and($message->subject->participant?->username)->toBe('fan')
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('group conversations are left out', function (): void {
    $group = ['dm_conversation_id' => '1580000000000000000', 'participant_ids' => ['1', '9', '8']];
    Http::fake([xDirectMessagesUrl() => Http::sequence()
        ->push(xDirectMessagePage([xDirectMessageEvent('5002', $group)]))
        ->push(xDirectMessagePage([xDirectMessageEvent('5002', $group), xDirectMessageEvent('5001'), xDirectMessageEvent('5000')]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['5001'])
        ->and($result->cursor)->toBe('5002')
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a group conversation is left out when x lists no participants', function (): void {
    $group = xDirectMessageEvent('5002', ['dm_conversation_id' => '1580000000000000000']);
    unset($group['participant_ids']);
    Http::fake([xDirectMessagesUrl() => Http::sequence()
        ->push(xDirectMessagePage([$group]))
        ->push(xDirectMessagePage([$group, xDirectMessageEvent('5001'), xDirectMessageEvent('5000')]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['5001'])
        ->and($result->cursor)->toBe('5002')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1, 10])
        ->and(walletRefundedMicros())->toBe(8 * 10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a 429 is refunded and retried at the reset time', function (): void {
    $this->freezeTime();
    Sleep::fake();
    $resetAt = now()->addMinutes(12)->startOfSecond();
    $limited = ['x-rate-limit-reset' => (string) $resetAt->getTimestamp()];
    Http::fake([xDirectMessagesUrl() => Http::sequence()
        ->push(xDirectMessagePage([xDirectMessageEvent('5003')]))
        ->push(['title' => 'Too Many Requests'], 429, $limited)
        ->push(['title' => 'Too Many Requests'], 429, $limited)
        ->push(['title' => 'Too Many Requests'], 429, $limited)]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect($result->messages)->toBe([])
        ->and($result->cursor)->toBe('5000')
        ->and($result->retryAt?->getTimestamp())->toBe($resetAt->getTimestamp())
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1, 10])
        ->and(walletRefundedMicros())->toBe(10 * 10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a wallet that cannot cover the probe skips the cycle quietly', function (): void {
    $this->freezeTime();
    setWalletBalanceThroughLedger($this->wallet, 1_000);
    Http::fake();

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect($result->messages)->toBe([])
        ->and($result->cursor)->toBe('5000')
        ->and($result->outcome)->toBe(SyncOutcome::Unfunded)
        ->and(walletCharges())->toHaveCount(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertNothingSent();
});

test('direct messages on x take 10,000 characters and have no reply window', function (): void {
    $driver = app(XInboxDriver::class);
    $limit = $driver->directMessageLimit($this->account);

    expect($limit->max)->toBe(10_000)
        ->and($limit->unit)->toBe(ReplyLengthUnit::Characters)
        ->and($driver->hasReplyWindow())->toBeFalse()
        ->and($driver->replyWindowEndsAt(now()->toImmutable()))->toBeNull();
});

test('a balance that runs out after the first page keeps the messages already paid for and the cursor where it was', function (): void {
    $this->freezeTime();
    setWalletBalanceThroughLedger($this->wallet, 200_000);
    Http::fake([xDirectMessagesUrl() => Http::sequence()
        ->push(xDirectMessagePage([xDirectMessageEvent('5020')]))
        ->push(xDirectMessagePage(collect(range(5020, 5011))->map(fn (int $id): array => xDirectMessageEvent((string) $id))->all(), ['next_token' => 'older']))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect($result->messages)->toHaveCount(10)
        ->and($result->cursor)->toBe('5000')
        ->and($result->outcome)->toBeIn([SyncOutcome::Unfunded, SyncOutcome::FailedUnfunded])
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1, 10])
        ->and(walletRefundedMicros())->toBe(10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(200_000 - 10 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(2);
});

test('a rate limit after the first page keeps the messages already paid for', function (): void {
    $this->freezeTime();
    Sleep::fake();
    $resetAt = now()->addMinutes(12)->startOfSecond();
    $limited = ['x-rate-limit-reset' => (string) $resetAt->getTimestamp()];
    Http::fake([xDirectMessagesUrl() => Http::sequence()
        ->push(xDirectMessagePage([xDirectMessageEvent('5020')]))
        ->push(xDirectMessagePage(collect(range(5020, 5011))->map(fn (int $id): array => xDirectMessageEvent((string) $id))->all(), ['next_token' => 'older']))
        ->push(['title' => 'Too Many Requests'], 429, $limited)
        ->push(['title' => 'Too Many Requests'], 429, $limited)
        ->push(['title' => 'Too Many Requests'], 429, $limited)]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect($result->messages)->toHaveCount(10)
        ->and($result->cursor)->toBe('5000')
        ->and($result->outcome)->not->toBeIn([SyncOutcome::Unfunded, SyncOutcome::FailedUnfunded])
        ->and($result->retryAt?->getTimestamp())->toBe($resetAt->getTimestamp())
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('the cursor never moves back when the newest message is older than it', function (): void {
    Http::fake([xDirectMessagesUrl() => Http::response(xDirectMessagePage([xDirectMessageEvent('5003')]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5005', $this->since);

    expect($result->messages)->toBe([])
        ->and($result->cursor)->toBe('5005')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(1);
});

test('x refusing direct messages for good says messages are unavailable and refunds the read', function (): void {
    Http::fake([xDirectMessagesUrl() => Http::response(['title' => 'Forbidden', 'detail' => 'You are not permitted to use this endpoint.'], 403)]);

    expect(fn () => app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since))
        ->toThrow(DirectMessagesUnavailableException::class);

    expect(walletCharges()->pluck('quantity')->all())->toBe([1])
        ->and(walletRefundedMicros())->toBe(10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a direct message read stops after the newest event and eight pages, each charged on its own', function (): void {
    $page = fn (int $from, int $count, ?string $next): array => xDirectMessagePage(
        collect(range($from, $from - $count + 1))->map(fn (int $id): array => xDirectMessageEvent((string) $id))->all(),
        filled($next) ? ['next_token' => $next] : [],
    );
    $sequence = Http::sequence()->push(xDirectMessagePage([xDirectMessageEvent('9000')]))->push($page(9000, 10, 'p1'));
    collect(range(1, 8))->each(fn (int $index) => $sequence->push($page(8990 - ($index - 1) * 100, 100, "p{$index}1")));
    Http::fake([xDirectMessagesUrl() => $sequence]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '1000', $this->since);

    expect(recordedRequests('/dm_events'))->toHaveCount(9)
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1, 10, 100, 100, 100, 100, 100, 100, 100])
        ->and($result->messages)->toHaveCount(710)
        ->and($result->cursor)->toBe('9000')
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 710 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('direct message media shows the photo url or the video preview, and media with neither is left out', function (): void {
    $event = xDirectMessageEvent('5001', ['attachments' => ['media_keys' => ['3_photo', '7_video', '3_empty']]]);
    $page = [...xDirectMessagePage([$event]), 'includes' => [
        'users' => xDirectMessagePage([])['includes']['users'],
        'media' => [
            ['media_key' => '3_photo', 'type' => 'photo', 'url' => 'https://pbs.example/photo.jpg'],
            ['media_key' => '7_video', 'type' => 'video', 'preview_image_url' => 'https://pbs.example/video.jpg'],
            ['media_key' => '3_empty', 'type' => 'video'],
        ],
    ]];
    Http::fake([xDirectMessagesUrl() => Http::sequence()->push(xDirectMessagePage([$event]))->push($page)]);

    $message = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since)->messages[0];

    expect($message->media)->toEqual([
        IncomingMedia::image('https://pbs.example/photo.jpg'),
        IncomingMedia::image('https://pbs.example/video.jpg'),
    ])->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a later page that fails keeps the messages already paid for, refunds the failed page and hands the failure back', function (Closure $fail, string $failure): void {
    Http::fake([xDirectMessagesUrl() => $fail(Http::sequence()
        ->push(xDirectMessagePage([xDirectMessageEvent('5020')]))
        ->push(xDirectMessagePage(collect(range(5020, 5011))->map(fn (int $id): array => xDirectMessageEvent((string) $id))->all(), ['next_token' => 'older'])))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect($result->messages)->toHaveCount(10)
        ->and($result->cursor)->toBe('5000')
        ->and($result->outcome)->not->toBeIn([SyncOutcome::Unfunded, SyncOutcome::FailedUnfunded])
        ->and($result->retryAt)->toBeNull()
        ->and($result->failure)->toBeInstanceOf($failure)
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1, 10, 100])
        ->and(walletRefundedMicros())->toBe(10_000 + 100 * 10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'a server error' => [fn (ResponseSequence $pages): ResponseSequence => $pages->push(['title' => 'Service Unavailable'], 503), XInboxReadFailedException::class],
    'a refusal' => [fn (ResponseSequence $pages): ResponseSequence => $pages->push(['title' => 'Bad Request'], 400), XInboxReadFailedException::class],
    'a lost connection' => [fn (ResponseSequence $pages): ResponseSequence => $pages->pushFailedConnection(), ConnectionException::class],
    'direct messages refused' => [fn (ResponseSequence $pages): ResponseSequence => $pages->push(['title' => 'Forbidden'], 403), DirectMessagesUnavailableException::class],
    'a dead token' => [fn (ResponseSequence $pages): ResponseSequence => $pages->push(['title' => 'Unauthorized'], 401), TokenExpiredException::class],
]);

test('a one to one event without participants takes the participant from the conversation id', function (): void {
    $event = xDirectMessageEvent('5001', ['participant_ids' => null, 'sender_id' => '1']);
    unset($event['participant_ids']);
    Http::fake([xDirectMessagesUrl() => Http::sequence()
        ->push(xDirectMessagePage([$event]))
        ->push(xDirectMessagePage([$event]))]);

    $message = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since)->messages[0];

    expect($message->subject->participant?->username)->toBe('fan')
        ->and($message->subject->participant?->name)->toBe('Fan')
        ->and($message->direction)->toBe(MessageDirection::Outbound)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a two person conversation that does not include the channel is left out', function (): void {
    $events = [xDirectMessageEvent('5002', ['dm_conversation_id' => '8-9', 'participant_ids' => ['8', '9']]), xDirectMessageEvent('5001')];
    Http::fake([xDirectMessagesUrl() => Http::sequence()
        ->push(xDirectMessagePage([$events[0]]))
        ->push(xDirectMessagePage($events))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['5001'])
        ->and($result->cursor)->toBe('5002')
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a paid probe whose first page the balance cannot cover reads nothing more and keeps the cursor', function (): void {
    $this->freezeTime();
    setWalletBalanceThroughLedger($this->wallet, 50_000);
    Http::fake([xDirectMessagesUrl() => Http::sequence()->push(xDirectMessagePage([xDirectMessageEvent('5003')]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect($result->messages)->toBe([])
        ->and($result->cursor)->toBe('5000')
        ->and($result->outcome)->toBeIn([SyncOutcome::Unfunded, SyncOutcome::FailedUnfunded])
        ->and(walletCharges()->pluck('quantity')->all())->toBe([1])
        ->and(walletRefundedMicros())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(50_000 - 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(1);
});

test('a paid probe whose first page is stopped by the switch or a limit reads nothing more and keeps the cursor', function (Closure $afterProbe, Closure $firstPage, bool $limited): void {
    $this->freezeTime();
    $account = $this->account;
    $requests = 0;
    Http::fake([xDirectMessagesUrl() => function () use ($account, $afterProbe, $firstPage, &$requests) {
        $requests++;

        if ($requests === 1) {
            $afterProbe($account);

            return Http::response(xDirectMessagePage([xDirectMessageEvent('5003')]));
        }

        return $firstPage();
    }]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect($result->messages)->toBe([])
        ->and($result->cursor)->toBe('5000')
        ->and($result->outcome)->not->toBeIn([SyncOutcome::Unfunded, SyncOutcome::FailedUnfunded])
        ->and($result->failure)->toBeNull()
        ->and(filled($result->retryAt))->toBe($limited)
        ->and(walletCharges()->pluck('quantity')->first())->toBe(1)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'the inbox turned off' => [fn (SocialAccount $account) => $account->forceFill(['x_inbox_enabled_at' => null])->save(), fn () => Http::response(xDirectMessagePage([xDirectMessageEvent('5003')])), false],
    'a rate limit' => [fn () => null, fn () => Http::response(['title' => 'Too Many Requests'], 429, ['x-rate-limit-reset' => (string) now()->addMinutes(15)->getTimestamp()]), true],
]);
