<?php

declare(strict_types=1);

use App\Dto\Inbox\IncomingMedia;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\SyncOutcome;
use App\Enums\SocialAccount\Platform;
use App\Enums\Wallet\Operation;
use App\Exceptions\Inbox\XInboxReadFailedException;
use App\Exceptions\TokenExpiredException;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\InboxConversation;
use App\Models\InboxSyncState;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Inbox\Drivers\X\XConversationRoots;
use App\Services\Inbox\Drivers\XInboxDriver;
use App\Support\Inbox\PlatformIdHash;
use Illuminate\Http\Client\ConnectionException;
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
    $this->since = now()->subDays(7)->toImmutable();
    $this->api = config('trypost.platforms.x.api');
});

function xTweet(string $id, array $overrides = []): array
{
    return [
        'id' => $id,
        'text' => '@brand hello',
        'author_id' => '9',
        'created_at' => now()->subMinutes(5)->toIso8601ZuluString(),
        'conversation_id' => $id,
        ...$overrides,
    ];
}

function xReply(string $id, string $conversationId, string $repliedTo, string $inReplyToUserId): array
{
    return xTweet($id, [
        'conversation_id' => $conversationId,
        'in_reply_to_user_id' => $inReplyToUserId,
        'referenced_tweets' => [['type' => 'replied_to', 'id' => $repliedTo]],
    ]);
}

function xMentionsPage(array $tweets, array $meta = []): array
{
    return [
        'data' => $tweets,
        'includes' => ['users' => [['id' => '9', 'name' => 'Fan', 'username' => 'fan', 'profile_image_url' => 'https://pbs.example/fan.png']]],
        'meta' => ['result_count' => collect($tweets)->count(), 'newest_id' => data_get($tweets, '0.id'), ...$meta],
    ];
}

function xMentionsUrl(): string
{
    return config('trypost.platforms.x.api').'/users/1/mentions*';
}

test('a reply to the channel\'s post is a comment on it', function (): void {
    Post::factory()->forAccount($this->account)->published()->create(['platform_post_id' => '500']);
    Http::fake([xMentionsUrl() => Http::response(xMentionsPage([xReply('600', '500', '500', '1')]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since);
    $message = $result->messages[0];

    expect($result->messages)->toHaveCount(1)
        ->and($message->kind)->toBe(ConversationKind::Comment)
        ->and($message->subject->platformId)->toBe('500')
        ->and($message->platformMessageId)->toBe('600')
        ->and($message->platformParentId)->toBeNull()
        ->and($message->direction)->toBe(MessageDirection::Inbound)
        ->and($message->authorPlatformId)->toBe('9')
        ->and($message->authorName)->toBe('Fan')
        ->and($message->authorUsername)->toBe('fan')
        ->and($message->authorAvatarUrl)->toBe('https://pbs.example/fan.png')
        ->and($message->body)->toBe('@brand hello')
        ->and($message->platformUrl)->toBe(config('trypost.platforms.x.web').'/fan/status/600')
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 5_000)
        ->and(walletCharges()->sole()->operation)->toBe(Operation::XPostRead)
        ->and(walletCharges()->sole()->quantity)->toBe(100)
        ->and(walletRefundedMicros())->toBe(99 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(1);
});

test('a reply deep in the thread of the channel\'s post is a comment on that post', function (): void {
    InboxConversation::factory()->create([
        'social_account_id' => $this->account->id,
        'workspace_id' => $this->account->workspace_id,
        'platform_conversation_id' => '500',
        'platform_conversation_hash' => PlatformIdHash::hash('500'),
    ]);
    Http::fake([xMentionsUrl() => Http::response(xMentionsPage([xReply('700', '500', '650', '9')]))]);

    $message = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since)->messages[0];

    expect($message->kind)->toBe(ConversationKind::Comment)
        ->and($message->subject->platformId)->toBe('500')
        ->and($message->platformParentId)->toBe('650')
        ->and(walletCharges()->sole()->operation)->toBe(Operation::XPostRead)
        ->and(walletCharges()->sole()->quantity)->toBe(100)
        ->and(walletRefundedMicros())->toBe(99 * 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(1);
});

test('a post that only mentions the channel is a mention', function (): void {
    Http::fake([xMentionsUrl() => Http::response(xMentionsPage([xTweet('800')]))]);

    $message = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since)->messages[0];

    expect($message->kind)->toBe(ConversationKind::Mention)
        ->and($message->subject->platformId)->toBe('800')
        ->and($message->subject->text)->toBe('@brand hello')
        ->and($message->subject->url)->toBe(config('trypost.platforms.x.web').'/fan/status/800')
        ->and($message->subject->participant?->username)->toBe('fan')
        ->and($message->subject->participant?->name)->toBe('Fan')
        ->and($message->platformParentId)->toBeNull()
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('an unknown root is read once and charged one post', function (): void {
    Http::fake([
        xMentionsUrl() => Http::response(xMentionsPage([xReply('901', '850', '850', '1'), xReply('900', '850', '850', '1')])),
        "{$this->api}/tweets/850*" => Http::response(['data' => xTweet('850', ['author_id' => '1', 'text' => 'Our launch'])]),
    ]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since);

    expect($result->messages)->toHaveCount(2)
        ->and(collect($result->messages)->pluck('kind')->unique()->all())->toBe([ConversationKind::Comment])
        ->and($result->messages[0]->subject->platformId)->toBe('850')
        ->and($result->messages[0]->subject->publication?->providerPostId)->toBe('850')
        ->and($result->messages[0]->subject->publication?->excerpt)->toBe('Our launch')
        ->and($result->messages[0]->subject->publication?->permalink)->toBe(config('trypost.platforms.x.web').'/brand/status/850')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 1])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(2);
    expect(recordedRequests('/tweets/850'))->not->toBeEmpty();
});

test('an unknown root written by someone else is a mention and is not read again', function (): void {
    Http::fake([
        xMentionsUrl() => Http::sequence()
            ->push(xMentionsPage([xReply('901', '850', '850', '1')]))
            ->push(xMentionsPage([xReply('902', '850', '850', '1')])),
        "{$this->api}/tweets/850*" => Http::response(['data' => xTweet('850', ['author_id' => '7'])]),
    ]);

    $first = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since);
    $second = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, $first->cursor, $this->since);

    expect($first->messages[0]->kind)->toBe(ConversationKind::Mention)
        ->and($first->messages[0]->subject->platformId)->toBe('901')
        ->and($first->messages[0]->platformParentId)->toBe('850')
        ->and($second->messages[0]->kind)->toBe(ConversationKind::Mention)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(3);
});

test('the cursor moves to the newest id and the next poll sends since_id', function (): void {
    Http::fake([xMentionsUrl() => Http::sequence()
        ->push(xMentionsPage([xTweet('1001'), xTweet('1000')]))
        ->push(xMentionsPage([]))]);

    $first = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since);
    $second = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, $first->cursor, $this->since);

    $request = recordedRequests('/users/1/mentions')->last();

    expect($first->cursor)->toBe('1001')
        ->and($second->cursor)->toBe('1001')
        ->and($request['since_id'])->toBe('1001')
        ->and($request['start_time'])->toBe($this->enabledAt->toIso8601ZuluString())
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('the first poll after turning it on sends start_time and no since_id', function (): void {
    Http::fake([xMentionsUrl() => Http::response(xMentionsPage([]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since);

    $request = recordedRequests('/users/1/mentions')->sole();

    expect($request['start_time'])->toBe($this->enabledAt->toIso8601ZuluString())
        ->and($request->data())->not->toHaveKey('since_id')
        ->and($request['max_results'])->toBe(100)
        ->and($request->data())->not->toHaveKey('exclude')
        ->and($request['tweet.fields'])->toBe('created_at,conversation_id,in_reply_to_user_id,referenced_tweets,author_id,entities,attachments')
        ->and($request['expansions'])->toBe('author_id,attachments.media_keys')
        ->and($request['user.fields'])->toBe('name,username,profile_image_url')
        ->and($request['media.fields'])->toBe('url,preview_image_url,type')
        ->and($result->cursor)->toBeNull()
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('the first poll reads from the backfill window when the inbox was turned on before it', function (): void {
    $this->account->forceFill(['x_inbox_enabled_at' => now()->subDays(30)])->save();
    Http::fake([xMentionsUrl() => Http::response(xMentionsPage([]))]);

    app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since);

    expect(recordedRequests('/users/1/mentions')->sole()['start_time'])->toBe($this->since->toIso8601ZuluString())
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a stored cursor after a long gap still reads no further back than the backfill window', function (): void {
    $this->account->forceFill(['x_inbox_enabled_at' => now()->subMonths(3)])->save();
    Http::fake([xMentionsUrl() => Http::response(xMentionsPage([]))]);

    app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '900', $this->since);

    $request = recordedRequests('/users/1/mentions')->sole();

    expect($request['since_id'])->toBe('900')
        ->and($request['start_time'])->toBe($this->since->toIso8601ZuluString())
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('with comments off, a reply to a root the channel is known to have written is a mention and no root is read', function (Closure $knownRoot): void {
    enableInboxOnlyFor(Platform::X, InboxTab::Mentions);
    $knownRoot($this->account);
    Http::fake([xMentionsUrl() => Http::response(xMentionsPage([xReply('600', '500', '500', '1'), xReply('595', '850', '850', '1'), xTweet('590')]))]);

    $comment = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since);
    $mention = app(XInboxDriver::class)->poll($this->account, ConversationKind::Mention, null, $this->since);

    expect($comment->messages)->toBe([])
        ->and(collect($mention->messages)->pluck('platformMessageId')->all())->toBe(['600', '595', '590'])
        ->and(collect($mention->messages)->pluck('kind')->unique()->all())->toBe([ConversationKind::Mention])
        ->and($mention->cursor)->toBe('600')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(1);
    expect(recordedRequests('/tweets/'))->toBeEmpty();
})->with([
    'a published post' => [fn (SocialAccount $account) => Post::factory()->forAccount($account)->published()->create(['platform_post_id' => '500'])],
    'an analytics publication' => [fn (SocialAccount $account) => analyticsPublicationFor($account, ['remote_id' => '500'])],
]);

test('a comment poll and a mention poll in the same cycle share one mentions read', function (): void {
    Http::fake([xMentionsUrl() => Http::response(xMentionsPage([xTweet('800')]))]);

    $comment = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since);
    $mention = app(XInboxDriver::class)->poll($this->account, ConversationKind::Mention, '777', $this->since);

    expect($comment->messages)->toHaveCount(1)
        ->and($mention->messages)->toBe([])
        ->and($mention->cursor)->toBe('777')
        ->and(walletCharges())->toHaveCount(1)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(1);
});

test('a second page is read and charged on its own', function (): void {
    Http::fake([xMentionsUrl() => Http::sequence()
        ->push(xMentionsPage([xTweet('1002'), xTweet('1001')], ['next_token' => 'page-2']))
        ->push(xMentionsPage([xTweet('1000')], ['newest_id' => '1000']))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '900', $this->since);

    expect($result->messages)->toHaveCount(3)
        ->and($result->cursor)->toBe('1002')
        ->and(recordedRequests('/users/1/mentions')->last()['pagination_token'])->toBe('page-2')
        ->and(recordedRequests('/users/1/mentions')->last()['since_id'])->toBe('900')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 100])
        ->and(walletRefundedMicros())->toBe(98 * 5_000 + 99 * 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a wallet that cannot cover the read skips the cycle quietly', function (): void {
    $this->freezeTime();
    setWalletBalanceThroughLedger($this->wallet, 1_000);
    Http::fake();

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '900', $this->since);

    expect($result->messages)->toBe([])
        ->and($result->cursor)->toBe('900')
        ->and($result->outcome)->toBe(SyncOutcome::Unfunded)
        ->and(walletCharges())->toHaveCount(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertNothingSent();
});

test('with the wallet off nothing is charged and the first read starts at the backfill window', function (): void {
    config()->set('trypost.wallet.enabled', false);
    Http::fake([xMentionsUrl() => Http::response(xMentionsPage([xTweet('800')]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since);

    expect($result->messages)->toHaveCount(1)
        ->and(recordedRequests('/users/1/mentions')->sole()['start_time'])->toBe($this->since->toIso8601ZuluString())
        ->and(walletCharges())->toHaveCount(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a root x refuses does not block the other mentions and its replies are filed as mentions', function (int $status, array $body): void {
    Http::fake([
        xMentionsUrl() => Http::response(xMentionsPage([xReply('901', '850', '850', '1'), xTweet('800')])),
        "{$this->api}/tweets/850*" => Http::response($body, $status),
    ]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '700', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['901', '800'])
        ->and(collect($result->messages)->pluck('kind')->unique()->all())->toBe([ConversationKind::Mention])
        ->and($result->cursor)->toBe('901')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 1])
        ->and(walletRefundedMicros())->toBe(98 * 5_000 + 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'not found' => [404, ['title' => 'Not Found Error']],
    'not authorized for the post' => [403, ['title' => 'Forbidden', 'type' => 'https://api.x.com/2/problems/not-authorized-for-resource']],
    'not found in errors' => [400, ['errors' => [['type' => 'https://api.twitter.com/2/problems/resource-not-found']]]],
]);

test('a root refused for the account rather than the post holds its replies back', function (int $status, array $body): void {
    Http::fake([
        xMentionsUrl() => Http::response(xMentionsPage([xReply('901', '850', '850', '1'), xTweet('800')])),
        "{$this->api}/tweets/850*" => Http::response($body, $status),
    ]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '700', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['800'])
        ->and($result->cursor)->toBe('900')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 1])
        ->and(walletRefundedMicros())->toBe(98 * 5_000 + 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(app(XConversationRoots::class)->known($this->account, ['850']))->toBe([])
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'payment required' => [402, ['title' => 'Payment Required']],
    'client forbidden' => [403, ['title' => 'Client Forbidden', 'type' => 'https://api.x.com/2/problems/client-forbidden']],
    'forbidden without a problem type' => [403, ['title' => 'Forbidden']],
]);

test('a root read that fails for now holds its replies back and refunds the root read', function (Closure $root): void {
    Sleep::fake();
    Http::fake([
        xMentionsUrl() => Http::response(xMentionsPage([xReply('901', '850', '850', '1'), xTweet('800')])),
        "{$this->api}/tweets/850*" => $root(),
    ]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '700', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['800'])
        ->and($result->cursor)->toBe('900')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 1])
        ->and(walletRefundedMicros())->toBe(98 * 5_000 + 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(app(XConversationRoots::class)->known($this->account, ['850']))->toBe([])
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'a connection error' => [fn () => fn () => throw new ConnectionException('Connection reset')],
    'a rate limit' => [fn () => fn () => Http::response(['title' => 'Too Many Requests'], 429, ['x-rate-limit-reset' => (string) now()->addMinutes(15)->getTimestamp()])],
]);

test('a root that cannot be read for now holds its replies back and the next poll reads them again without charging twice', function (): void {
    Http::fake([
        xMentionsUrl() => Http::sequence()
            ->push(xMentionsPage([xReply('901', '850', '850', '1'), xTweet('800')]))
            ->push(xMentionsPage([xReply('901', '850', '850', '1')])),
        "{$this->api}/tweets/850*" => Http::sequence()
            ->push(['title' => 'Service Unavailable'], 503)
            ->push(['data' => xTweet('850', ['author_id' => '1'])]),
    ]);

    $first = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '700', $this->since);

    expect(collect($first->messages)->pluck('platformMessageId')->all())->toBe(['800'])
        ->and($first->cursor)->toBe('900')
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000);

    $second = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, $first->cursor, $this->since);

    expect(recordedRequests('/users/1/mentions')->last()['since_id'])->toBe('900')
        ->and($second->messages)->toHaveCount(1)
        ->and($second->messages[0]->kind)->toBe(ConversationKind::Comment)
        ->and($second->messages[0]->subject->platformId)->toBe('850')
        ->and($second->cursor)->toBe('901')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 1, 100, 1])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('the read keeps its cursor when mentions take over from comments', function (): void {
    InboxSyncState::query()->updateOrCreate(['social_account_id' => $this->account->id, 'kind' => ConversationKind::Comment])
        ->forceFill(['cursor' => '1500'])->save();
    enableInboxOnlyFor(Platform::X, InboxTab::Mentions);
    Http::fake([xMentionsUrl() => Http::response(xMentionsPage([]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Mention, null, $this->since);

    expect(recordedRequests('/users/1/mentions')->sole()['since_id'])->toBe('1500')
        ->and(recordedRequests('/users/1/mentions')->sole()['start_time'])->toBe($this->enabledAt->toIso8601ZuluString())
        ->and($result->cursor)->toBe('1500')
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('replies to x are as long as the account may post', function (): void {
    $driver = app(XInboxDriver::class);

    expect($driver->replyLimit($this->account)->max)->toBe($this->account->maxContentLength())
        ->and($driver->prefillsMention())->toBeFalse()
        ->and($driver->conversationKinds())->toBe([ConversationKind::Comment, ConversationKind::Mention, ConversationKind::DirectMessage]);
});

test('a balance that runs out after the first page keeps the posts already paid for and the cursor where it was', function (): void {
    $this->freezeTime();
    setWalletBalanceThroughLedger($this->wallet, 505_000);
    Http::fake([xMentionsUrl() => Http::response(xMentionsPage([xTweet('1002'), xTweet('1001')], ['next_token' => 'page-2']))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '900', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['1002', '1001'])
        ->and($result->cursor)->toBe('900')
        ->and($result->outcome)->toBeIn([SyncOutcome::Unfunded, SyncOutcome::FailedUnfunded])
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100])
        ->and(walletRefundedMicros())->toBe(98 * 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(505_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(1);
});

test('a rate limit after the first page keeps the posts already paid for and waits for the reset', function (): void {
    $this->freezeTime();
    Sleep::fake();
    $resetAt = now()->addMinutes(12)->startOfSecond();
    $limited = ['x-rate-limit-reset' => (string) $resetAt->getTimestamp()];
    Http::fake([xMentionsUrl() => Http::sequence()
        ->push(xMentionsPage([xTweet('1002'), xTweet('1001')], ['next_token' => 'page-2']))
        ->push(['title' => 'Too Many Requests'], 429, $limited)
        ->push(['title' => 'Too Many Requests'], 429, $limited)
        ->push(['title' => 'Too Many Requests'], 429, $limited)]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '900', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['1002', '1001'])
        ->and($result->cursor)->toBe('900')
        ->and($result->outcome)->not->toBeIn([SyncOutcome::Unfunded, SyncOutcome::FailedUnfunded])
        ->and($result->retryAt?->getTimestamp())->toBe($resetAt->getTimestamp())
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 100])
        ->and(walletRefundedMicros())->toBe(98 * 5_000 + 100 * 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('the next poll after a short balance reads the same posts again without charging them twice', function (): void {
    $this->freezeTime();
    setWalletBalanceThroughLedger($this->wallet, 505_000);
    Http::fake([xMentionsUrl() => Http::sequence()
        ->push(xMentionsPage([xTweet('1002'), xTweet('1001')], ['next_token' => 'page-2']))
        ->push(xMentionsPage([xTweet('1002'), xTweet('1001')], ['next_token' => 'page-2']))
        ->push(xMentionsPage([xTweet('1000')], ['newest_id' => '1000']))]);

    $first = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '900', $this->since);
    fundWalletThroughLedger($this->wallet, 1_000_000);
    $second = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, $first->cursor, $this->since);

    expect(recordedRequests('/users/1/mentions')->get(1)['since_id'])->toBe('900')
        ->and(collect($second->messages)->pluck('platformMessageId')->all())->toBe(['1002', '1001', '1000'])
        ->and($second->cursor)->toBe('1002')
        ->and($second->outcome)->not->toBeIn([SyncOutcome::Unfunded, SyncOutcome::FailedUnfunded])
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 100, 100])
        ->and($this->wallet->fresh()->balance_micros)->toBe(505_000 + 1_000_000 - 3 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('the mentions read sends only options x takes and leaves retweets out while still paying for them', function (): void {
    $retweet = xTweet('1003', ['referenced_tweets' => [['type' => 'retweeted', 'id' => '950']]]);
    Http::fake([xMentionsUrl() => Http::response(xMentionsPage([$retweet, xTweet('1002')]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '900', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['1002'])
        ->and($result->cursor)->toBe('1003')
        ->and(recordedRequests('/users/1/mentions')->sole()->data())->not->toHaveKey('exclude')
        ->and(recordedRequests('/users/1/mentions')->sole()['tweet.fields'])->toContain('referenced_tweets')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100])
        ->and(walletRefundedMicros())->toBe(98 * 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a mentions read stops after eight pages, each charged on its own', function (): void {
    Http::fake([xMentionsUrl() => Http::sequence()
        ->push(xMentionsPage([xTweet('1008')], ['next_token' => 'page-2']))
        ->push(xMentionsPage([xTweet('1007')], ['next_token' => 'page-3']))
        ->push(xMentionsPage([xTweet('1006')], ['next_token' => 'page-4']))
        ->push(xMentionsPage([xTweet('1005')], ['next_token' => 'page-5']))
        ->push(xMentionsPage([xTweet('1004')], ['next_token' => 'page-6']))
        ->push(xMentionsPage([xTweet('1003')], ['next_token' => 'page-7']))
        ->push(xMentionsPage([xTweet('1002')], ['next_token' => 'page-8']))
        ->push(xMentionsPage([xTweet('1001')], ['next_token' => 'page-9']))
        ->push(xMentionsPage([xTweet('1000')]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '900', $this->since);

    expect($result->messages)->toHaveCount(8)
        ->and($result->cursor)->toBe('1008')
        ->and(recordedRequests('/users/1/mentions'))->toHaveCount(8)
        ->and(walletCharges()->pluck('quantity')->all())->toBe(array_fill(0, 8, 100))
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 8 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a root the balance cannot cover holds its reply back below the cursor, is not charged and waits for funds', function (): void {
    $this->freezeTime();
    setWalletBalanceThroughLedger($this->wallet, 504_999);
    $tweets = collect(range(1099, 1000))
        ->map(fn (int $id): array => $id === 1050 ? xReply('1050', '850', '850', '1') : xTweet((string) $id))
        ->all();
    Http::fake([xMentionsUrl() => Http::response(xMentionsPage($tweets))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '900', $this->since);

    expect($result->messages)->toHaveCount(99)
        ->and(collect($result->messages)->pluck('platformMessageId')->contains('1050'))->toBeFalse()
        ->and($result->cursor)->toBe('1049')
        ->and($result->outcome)->toBeIn([SyncOutcome::Unfunded, SyncOutcome::FailedUnfunded])
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100])
        ->and(app(XConversationRoots::class)->known($this->account, ['850']))->toBe([])
        ->and($this->wallet->fresh()->balance_micros)->toBe(4_999)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    expect(recordedRequests('/tweets/850'))->toBeEmpty();
});

test('photos show their url, videos and gifs their preview, and media with neither is left out', function (): void {
    Http::fake([xMentionsUrl() => Http::response([
        ...xMentionsPage([xTweet('1001', ['attachments' => ['media_keys' => ['3_photo', '7_video', '16_gif', '3_empty']]])]),
        'includes' => [
            'users' => [['id' => '9', 'name' => 'Fan', 'username' => 'fan']],
            'media' => [
                ['media_key' => '3_photo', 'type' => 'photo', 'url' => 'https://pbs.example/photo.jpg'],
                ['media_key' => '7_video', 'type' => 'video', 'preview_image_url' => 'https://pbs.example/video.jpg'],
                ['media_key' => '16_gif', 'type' => 'animated_gif', 'preview_image_url' => 'https://pbs.example/gif.jpg'],
                ['media_key' => '3_empty', 'type' => 'photo'],
            ],
        ],
    ])]);

    $message = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '900', $this->since)->messages[0];

    expect($message->media)->toEqual([
        IncomingMedia::image('https://pbs.example/photo.jpg'),
        IncomingMedia::image('https://pbs.example/video.jpg'),
        IncomingMedia::image('https://pbs.example/gif.jpg'),
    ])->and($message->subject->media)->toEqual($message->media)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a comment shows its root post\'s first media as the thumbnail', function (): void {
    Http::fake([
        xMentionsUrl() => Http::response(xMentionsPage([xReply('901', '850', '850', '1')])),
        "{$this->api}/tweets/850*" => Http::response([
            'data' => xTweet('850', ['author_id' => '1', 'attachments' => ['media_keys' => ['3_empty', '7_video']]]),
            'includes' => ['media' => [
                ['media_key' => '3_empty', 'type' => 'photo'],
                ['media_key' => '7_video', 'type' => 'video', 'preview_image_url' => 'https://pbs.example/launch.jpg'],
            ]],
        ]),
    ]);

    $message = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '900', $this->since)->messages[0];

    expect($message->kind)->toBe(ConversationKind::Comment)
        ->and($message->subject->media)->toEqual([IncomingMedia::image('https://pbs.example/launch.jpg')])
        ->and($message->subject->publication?->previewMetadata)->toBe(['thumbnail_url' => 'https://pbs.example/launch.jpg'])
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('turning the inbox off during a poll keeps the pages read and does not wait for funds', function (): void {
    Http::fake([xMentionsUrl() => function () {
        SocialAccount::query()->findOrFail($this->account->id)->forceFill(['x_inbox_enabled_at' => null])->save();

        return Http::response(xMentionsPage([xTweet('1002'), xTweet('1001')], ['next_token' => 'page-2']));
    }]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '900', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['1002', '1001'])
        ->and($result->cursor)->toBe('900')
        ->and($result->outcome)->not->toBeIn([SyncOutcome::Unfunded, SyncOutcome::FailedUnfunded])
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(1);
});

test('with comments off an unknown root is not read and its reply does not hold the cursor back', function (): void {
    enableInboxOnlyFor(Platform::X, InboxTab::Mentions);
    Http::fake([xMentionsUrl() => Http::response(xMentionsPage([xReply('901', '850', '850', '1'), xTweet('800')]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Mention, '700', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['901', '800'])
        ->and(collect($result->messages)->pluck('kind')->unique()->all())->toBe([ConversationKind::Mention])
        ->and($result->cursor)->toBe('901')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    expect(recordedRequests('/tweets/850'))->toBeEmpty();
});

test('a root known only from analytics makes its reply a comment without reading the root', function (): void {
    analyticsPublicationFor($this->account, ['remote_id' => '850']);
    Http::fake([xMentionsUrl() => Http::response(xMentionsPage([xReply('901', '850', '850', '1')]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '700', $this->since);

    expect($result->messages)->toHaveCount(1)
        ->and($result->messages[0]->kind)->toBe(ConversationKind::Comment)
        ->and($result->messages[0]->subject->platformId)->toBe('850')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
    Http::assertSentCount(1);
    expect(recordedRequests('/tweets/850'))->toBeEmpty();
});

test('a later mentions page that fails keeps the posts already paid for, refunds the failed page and hands the failure back', function (Closure $fail, string $failure): void {
    Http::fake([xMentionsUrl() => $fail(Http::sequence()
        ->push(xMentionsPage([xTweet('1002'), xTweet('1001')], ['next_token' => 'page-2'])))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '900', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['1002', '1001'])
        ->and($result->cursor)->toBe('900')
        ->and($result->outcome)->not->toBeIn([SyncOutcome::Unfunded, SyncOutcome::FailedUnfunded])
        ->and($result->retryAt)->toBeNull()
        ->and($result->failure)->toBeInstanceOf($failure)
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 100])
        ->and(walletRefundedMicros())->toBe(98 * 5_000 + 100 * 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'a server error' => [fn (ResponseSequence $pages): ResponseSequence => $pages->push(['title' => 'Service Unavailable'], 503), XInboxReadFailedException::class],
    'a refusal' => [fn (ResponseSequence $pages): ResponseSequence => $pages->push(['title' => 'Bad Request'], 400), XInboxReadFailedException::class],
    'a lost connection' => [fn (ResponseSequence $pages): ResponseSequence => $pages->pushFailedConnection(), ConnectionException::class],
    'a dead token' => [fn (ResponseSequence $pages): ResponseSequence => $pages->push(['title' => 'Unauthorized'], 401), TokenExpiredException::class],
]);

test('a dead token on a root read keeps the posts already paid for, holds its replies back and hands the expiry back', function (): void {
    Http::fake([
        xMentionsUrl() => Http::response(xMentionsPage([xReply('901', '850', '850', '1'), xTweet('800')])),
        "{$this->api}/tweets/850*" => Http::response(['title' => 'Unauthorized'], 401),
    ]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '700', $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['800'])
        ->and($result->cursor)->toBe('700')
        ->and($result->failure)->toBeInstanceOf(TokenExpiredException::class)
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 1])
        ->and(walletRefundedMicros())->toBe(98 * 5_000 + 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(app(XConversationRoots::class)->known($this->account, ['850']))->toBe([])
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a dead token on a root read reads no other root', function (): void {
    Http::fake([
        xMentionsUrl() => Http::response(xMentionsPage([xReply('902', '860', '860', '1'), xReply('901', '850', '850', '1'), xTweet('800')])),
        "{$this->api}/tweets/*" => Http::response(['title' => 'Unauthorized'], 401),
    ]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '700', $this->since);

    expect(recordedRequests('/tweets/'))->toHaveCount(1)
        ->and(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['800'])
        ->and($result->failure)->toBeInstanceOf(TokenExpiredException::class)
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100, 1])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('mentions older than the read floor are dropped and stop the read even when x ignores start_time', function (): void {
    Http::fake([xMentionsUrl() => Http::sequence()
        ->push(xMentionsPage([xTweet('1002'), xTweet('950', ['created_at' => $this->enabledAt->subMinute()->toIso8601ZuluString()])], ['next_token' => 'page-2']))
        ->push(xMentionsPage([xTweet('940', ['created_at' => $this->enabledAt->subHour()->toIso8601ZuluString()])]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, '900', $this->since);

    expect(recordedRequests('/users/1/mentions'))->toHaveCount(1)
        ->and(recordedRequests('/users/1/mentions')->sole()['start_time'])->toBe($this->enabledAt->toIso8601ZuluString())
        ->and(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['1002'])
        ->and($result->cursor)->toBe('1002')
        ->and(walletCharges()->pluck('quantity')->all())->toBe([100])
        ->and(walletRefundedMicros())->toBe(98 * 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a post the channel wrote itself is outbound', function (): void {
    Post::factory()->forAccount($this->account)->published()->create(['platform_post_id' => '500']);
    $own = [...xReply('600', '500', '500', '1'), 'author_id' => '1'];
    Http::fake([xMentionsUrl() => Http::response([...xMentionsPage([$own]), 'includes' => ['users' => [['id' => '1', 'name' => 'Brand', 'username' => 'brand']]]])]);

    $message = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since)->messages[0];

    expect($message->direction)->toBe(MessageDirection::Outbound)
        ->and($message->authorPlatformId)->toBe('1')
        ->and($message->platformUrl)->toBe(config('trypost.platforms.x.web').'/brand/status/600')
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a post whose author x leaves out of the includes has no author name and no link', function (): void {
    Post::factory()->forAccount($this->account)->published()->create(['platform_post_id' => '500']);
    Http::fake([xMentionsUrl() => Http::response(xMentionsPage([[...xReply('600', '500', '500', '1'), 'author_id' => '7']]))]);

    $result = app(XInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since);
    $message = $result->messages[0];

    expect($result->messages)->toHaveCount(1)
        ->and($message->authorPlatformId)->toBe('7')
        ->and($message->authorName)->toBeNull()
        ->and($message->authorUsername)->toBeNull()
        ->and($message->platformUrl)->toBeNull()
        ->and($message->direction)->toBe(MessageDirection::Inbound)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});
