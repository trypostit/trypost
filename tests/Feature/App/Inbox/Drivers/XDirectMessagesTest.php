<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Exceptions\Inbox\DirectMessagesUnavailableException;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\SocialAccount;
use App\Models\WalletTransaction;
use App\Services\Inbox\Drivers\XInboxDriver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    switchInboxOnlyOn(Platform::X);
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

function xDmEvent(string $id, array $overrides = []): array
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

function xDmPage(array $events, array $meta = []): array
{
    return [
        'data' => $events,
        'includes' => ['users' => [
            ['id' => '9', 'name' => 'Fan', 'username' => 'fan', 'profile_image_url' => 'https://pbs.example/fan.png'],
            ['id' => '1', 'name' => 'Brand', 'username' => 'brand', 'profile_image_url' => 'https://pbs.example/brand.png'],
        ]],
        'meta' => ['result_count' => count($events), ...$meta],
    ];
}

function xDmUrl(): string
{
    return config('trypost.platforms.x.api').'/dm_events*';
}

function xDmRequests(): Collection
{
    return Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/dm_events'))
        ->map(fn (array $pair): Request => $pair[0])
        ->values();
}

function xDmCharges(): Collection
{
    return WalletTransaction::query()->where('type', TransactionType::Charge)->orderBy('id')->get();
}

function xDmRefundedMicros(): int
{
    return (int) WalletTransaction::query()->where('type', TransactionType::Refund)->sum('amount_micros');
}

test('no new message costs one probe the first time and nothing on the next poll the same day', function (): void {
    Http::fake([xDmUrl() => Http::response(xDmPage([xDmEvent('5000')]))]);

    $first = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);
    $second = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, $first->cursor, $this->since);

    expect($first->messages)->toBe([])
        ->and($first->cursor)->toBe('5000')
        ->and($second->messages)->toBe([])
        ->and($second->cursor)->toBe('5000')
        ->and(xDmRequests()->map(fn (Request $request): mixed => $request['max_results'])->all())->toBe([1, 1])
        ->and(xDmRequests()->first()['event_types'])->toBe('MessageCreate')
        ->and(xDmRequests()->first()['dm_event.fields'])->toBe('created_at,dm_conversation_id,sender_id,participant_ids,attachments,text')
        ->and(xDmCharges()->pluck('operation')->unique()->all())->toBe([Operation::XDmEventRead])
        ->and(xDmCharges()->pluck('quantity')->all())->toBe([1, 1])
        ->and(xDmRefundedMicros())->toBe(10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('new messages are read back to the cursor and charged once each', function (): void {
    Http::fake([xDmUrl() => Http::sequence()
        ->push(xDmPage([xDmEvent('5003')]))
        ->push(xDmPage([xDmEvent('5003'), xDmEvent('5002'), xDmEvent('5001'), xDmEvent('5000')], ['next_token' => 'older']))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);
    $message = $result->messages[0];

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['5003', '5002', '5001'])
        ->and($result->cursor)->toBe('5003')
        ->and($message->kind)->toBe(ConversationKind::DirectMessage)
        ->and($message->direction)->toBe(MessageDirection::Inbound)
        ->and($message->subject->platformId)->toBe('1-9')
        ->and($message->subject->participantUsername)->toBe('fan')
        ->and($message->subject->participantName)->toBe('Fan')
        ->and($message->subject->participantAvatarUrl)->toBe('https://pbs.example/fan.png')
        ->and($message->authorPlatformId)->toBe('9')
        ->and($message->authorUsername)->toBe('fan')
        ->and($message->body)->toBe('Hello 5003')
        ->and(xDmRequests()->map(fn (Request $request): mixed => $request['max_results'])->all())->toBe([1, 10])
        ->and(xDmCharges()->pluck('quantity')->all())->toBe([1, 10])
        ->and(xDmRefundedMicros())->toBe(7 * 10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 4 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(2);
});

test('the first read stops at the moment the inbox was turned on', function (): void {
    Http::fake([xDmUrl() => Http::sequence()
        ->push(xDmPage([xDmEvent('5003')]))
        ->push(xDmPage([
            xDmEvent('5003'),
            xDmEvent('5002', ['created_at' => $this->enabledAt->addMinute()->toIso8601ZuluString()]),
            xDmEvent('5001', ['created_at' => $this->enabledAt->subMinutes(10)->toIso8601ZuluString()]),
        ], ['next_token' => 'older']))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, null, $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['5003', '5002'])
        ->and($result->cursor)->toBe('5003')
        ->and(xDmCharges()->pluck('quantity')->all())->toBe([1, 10])
        ->and(xDmRefundedMicros())->toBe(8 * 10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(2);
});

test('a first read whose newest message predates turning the inbox on reads nothing more', function (): void {
    $old = fn (string $id): array => xDmEvent($id, ['created_at' => $this->enabledAt->subMinutes(10)->toIso8601ZuluString()]);
    Http::fake([xDmUrl() => Http::sequence()
        ->push(xDmPage([$old('5100')]))
        ->push(xDmPage(collect(range(5100, 5001))->map(fn (int $id): array => $old((string) $id))->all(), ['next_token' => 'older']))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, null, $this->since);

    expect($result->messages)->toBe([])
        ->and($result->cursor)->toBe('5100')
        ->and(xDmCharges()->pluck('quantity')->all())->toBe([1])
        ->and(xDmRefundedMicros())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(1);
});

test('one new message among old ones costs the probe and a small page', function (): void {
    Http::fake([xDmUrl() => Http::sequence()
        ->push(xDmPage([xDmEvent('5003')]))
        ->push(xDmPage([xDmEvent('5003'), ...collect(range(5000, 4992))->map(fn (int $id): array => xDmEvent((string) $id))->all()], ['next_token' => 'older']))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['5003'])
        ->and($result->cursor)->toBe('5003')
        ->and(xDmRequests()->map(fn (Request $request): mixed => $request['max_results'])->all())->toBe([1, 10])
        ->and(xDmCharges()->pluck('quantity')->all())->toBe([1, 10])
        ->and(xDmRefundedMicros())->toBe(10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(2);
});

test('a small page of only new messages goes on with full pages', function (): void {
    Http::fake([xDmUrl() => Http::sequence()
        ->push(xDmPage([xDmEvent('5020')]))
        ->push(xDmPage(collect(range(5020, 5011))->map(fn (int $id): array => xDmEvent((string) $id))->all(), ['next_token' => 'older']))
        ->push(xDmPage(collect(range(5010, 5000))->map(fn (int $id): array => xDmEvent((string) $id))->all(), ['next_token' => 'oldest']))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect($result->messages)->toHaveCount(20)
        ->and($result->cursor)->toBe('5020')
        ->and(xDmRequests()->map(fn (Request $request): mixed => $request['max_results'])->all())->toBe([1, 10, 100])
        ->and(xDmRequests()->last()['pagination_token'])->toBe('older')
        ->and(xDmCharges()->pluck('quantity')->all())->toBe([1, 10, 100])
        ->and(xDmRefundedMicros())->toBe((1 + 89) * 10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 21 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(3);
});

test('the channel\'s own messages are outbound', function (): void {
    Http::fake([xDmUrl() => Http::sequence()
        ->push(xDmPage([xDmEvent('5001', ['sender_id' => '1'])]))
        ->push(xDmPage([xDmEvent('5001', ['sender_id' => '1']), xDmEvent('5000')]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);
    $message = $result->messages[0];

    expect($result->messages)->toHaveCount(1)
        ->and($message->direction)->toBe(MessageDirection::Outbound)
        ->and($message->authorPlatformId)->toBe('1')
        ->and($message->subject->platformId)->toBe('1-9')
        ->and($message->subject->participantUsername)->toBe('fan')
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('group conversations are left out', function (): void {
    $group = ['dm_conversation_id' => '1580000000000000000', 'participant_ids' => ['1', '9', '8']];
    Http::fake([xDmUrl() => Http::sequence()
        ->push(xDmPage([xDmEvent('5002', $group)]))
        ->push(xDmPage([xDmEvent('5002', $group), xDmEvent('5001'), xDmEvent('5000')]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['5001'])
        ->and($result->cursor)->toBe('5002')
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a group conversation is left out when x lists no participants', function (): void {
    $group = xDmEvent('5002', ['dm_conversation_id' => '1580000000000000000']);
    unset($group['participant_ids']);
    Http::fake([xDmUrl() => Http::sequence()
        ->push(xDmPage([$group]))
        ->push(xDmPage([$group, xDmEvent('5001'), xDmEvent('5000')]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['5001'])
        ->and($result->cursor)->toBe('5002')
        ->and(xDmCharges()->pluck('quantity')->all())->toBe([1, 10])
        ->and(xDmRefundedMicros())->toBe(8 * 10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a 429 is refunded and retried at the reset time', function (): void {
    $this->freezeTime();
    Sleep::fake();
    $resetAt = now()->addMinutes(12)->startOfSecond();
    $limited = ['x-rate-limit-reset' => (string) $resetAt->getTimestamp()];
    Http::fake([xDmUrl() => Http::sequence()
        ->push(xDmPage([xDmEvent('5003')]))
        ->push(['title' => 'Too Many Requests'], 429, $limited)
        ->push(['title' => 'Too Many Requests'], 429, $limited)
        ->push(['title' => 'Too Many Requests'], 429, $limited)]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect($result->messages)->toBe([])
        ->and($result->cursor)->toBe('5000')
        ->and($result->retryAt?->getTimestamp())->toBe($resetAt->getTimestamp())
        ->and(xDmCharges()->pluck('quantity')->all())->toBe([1, 10])
        ->and(xDmRefundedMicros())->toBe(10 * 10_000)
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
        ->and($result->retryAt?->equalTo(now()->addMinutes(5)))->toBeTrue()
        ->and(xDmCharges())->toHaveCount(0)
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
    Http::fake([xDmUrl() => Http::sequence()
        ->push(xDmPage([xDmEvent('5020')]))
        ->push(xDmPage(collect(range(5020, 5011))->map(fn (int $id): array => xDmEvent((string) $id))->all(), ['next_token' => 'older']))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect($result->messages)->toHaveCount(10)
        ->and($result->cursor)->toBe('5000')
        ->and($result->unfunded)->toBeTrue()
        ->and($result->retryAt?->equalTo(now()->addMinutes(5)))->toBeTrue()
        ->and(xDmCharges()->pluck('quantity')->all())->toBe([1, 10])
        ->and(xDmRefundedMicros())->toBe(10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(200_000 - 10 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(2);
});

test('a rate limit after the first page keeps the messages already paid for', function (): void {
    $this->freezeTime();
    Sleep::fake();
    $resetAt = now()->addMinutes(12)->startOfSecond();
    $limited = ['x-rate-limit-reset' => (string) $resetAt->getTimestamp()];
    Http::fake([xDmUrl() => Http::sequence()
        ->push(xDmPage([xDmEvent('5020')]))
        ->push(xDmPage(collect(range(5020, 5011))->map(fn (int $id): array => xDmEvent((string) $id))->all(), ['next_token' => 'older']))
        ->push(['title' => 'Too Many Requests'], 429, $limited)
        ->push(['title' => 'Too Many Requests'], 429, $limited)
        ->push(['title' => 'Too Many Requests'], 429, $limited)]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since);

    expect($result->messages)->toHaveCount(10)
        ->and($result->cursor)->toBe('5000')
        ->and($result->unfunded)->toBeFalse()
        ->and($result->retryAt?->getTimestamp())->toBe($resetAt->getTimestamp())
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('the cursor never moves back when the newest message is older than it', function (): void {
    Http::fake([xDmUrl() => Http::response(xDmPage([xDmEvent('5003')]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5005', $this->since);

    expect($result->messages)->toBe([])
        ->and($result->cursor)->toBe('5005')
        ->and(xDmCharges()->pluck('quantity')->all())->toBe([1])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(1);
});

test('x refusing direct messages for good says messages are unavailable and refunds the read', function (): void {
    Http::fake([xDmUrl() => Http::response(['title' => 'Forbidden', 'detail' => 'You are not permitted to use this endpoint.'], 403)]);

    expect(fn () => app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since))
        ->toThrow(DirectMessagesUnavailableException::class);

    expect(xDmCharges()->pluck('quantity')->all())->toBe([1])
        ->and(xDmRefundedMicros())->toBe(10_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a direct message read stops after the newest event and eight pages, each charged on its own', function (): void {
    $page = fn (int $from, int $count, ?string $next): array => xDmPage(
        collect(range($from, $from - $count + 1))->map(fn (int $id): array => xDmEvent((string) $id))->all(),
        filled($next) ? ['next_token' => $next] : [],
    );
    $sequence = Http::sequence()->push(xDmPage([xDmEvent('9000')]))->push($page(9000, 10, 'p1'));
    collect(range(1, 8))->each(fn (int $index) => $sequence->push($page(8990 - ($index - 1) * 100, 100, "p{$index}1")));
    Http::fake([xDmUrl() => $sequence]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '1000', $this->since);

    expect(xDmRequests())->toHaveCount(9)
        ->and(xDmCharges()->pluck('quantity')->all())->toBe([1, 10, 100, 100, 100, 100, 100, 100, 100])
        ->and($result->messages)->toHaveCount(710)
        ->and($result->cursor)->toBe('9000')
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 710 * 10_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('direct message media shows the photo url or the video preview, and media with neither is left out', function (): void {
    $event = xDmEvent('5001', ['attachments' => ['media_keys' => ['3_photo', '7_video', '3_empty']]]);
    $page = [...xDmPage([$event]), 'includes' => [
        'users' => xDmPage([])['includes']['users'],
        'media' => [
            ['media_key' => '3_photo', 'type' => 'photo', 'url' => 'https://pbs.example/photo.jpg'],
            ['media_key' => '7_video', 'type' => 'video', 'preview_image_url' => 'https://pbs.example/video.jpg'],
            ['media_key' => '3_empty', 'type' => 'video'],
        ],
    ]];
    Http::fake([xDmUrl() => Http::sequence()->push(xDmPage([$event]))->push($page)]);

    $message = app(XInboxDriver::class)->poll($this->account, ConversationKind::DirectMessage, '5000', $this->since)->messages[0];

    expect($message->media)->toBe([
        ['type' => 'image', 'url' => 'https://pbs.example/photo.jpg'],
        ['type' => 'image', 'url' => 'https://pbs.example/video.jpg'],
    ])->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});
