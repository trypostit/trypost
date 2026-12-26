<?php

declare(strict_types=1);

use App\Dto\Inbox\IncomingMedia;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\ReplyTarget\BlueskyReplyTarget;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\SyncOutcome;
use App\Exceptions\Inbox\UndeclaredConversationKindException;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Inbox\Drivers\BlueskyInboxDriver;
use App\Services\Social\BlueskyLexicon;
use App\Support\Inbox\PlatformIdHash;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->account = SocialAccount::factory()->bluesky()->create([
        'platform_user_id' => 'did:plc:me',
        'username' => 'me.bsky.social',
    ]);
    $this->service = config('trypost.platforms.bluesky.default_service');
    $this->appview = config('trypost.platforms.bluesky.public_appview');
});

/** @return array{notifications: ?string, records: ?string} */
function blueskyFeedWatermarks(?string $cursor): array
{
    $place = json_decode((string) $cursor, true);

    return [
        'notifications' => data_get(json_decode((string) data_get($place, 'notifications'), true), 'watermark'),
        'records' => data_get(json_decode((string) data_get($place, 'records'), true), 'watermark'),
    ];
}

function blueskyFeedCursor(CarbonInterface $at): string
{
    return (string) json_encode(['notifications' => inboxWatermarkCursor($at), 'records' => inboxWatermarkCursor($at)]);
}

function blueskyReplyNotification(string $rkey, string $parentUri, string $indexedAt, string $author = 'did:plc:fan'): array
{
    return [
        'uri' => "at://{$author}/app.bsky.feed.post/{$rkey}",
        'cid' => "cid-{$rkey}",
        'reason' => 'reply',
        'indexedAt' => $indexedAt,
        'author' => ['did' => $author, 'handle' => 'fan.bsky.social', 'displayName' => 'Fan', 'avatar' => 'https://cdn/fan.jpg'],
        'record' => [
            'text' => "Reply {$rkey}",
            'createdAt' => $indexedAt,
            'reply' => [
                'root' => ['uri' => 'at://did:plc:me/app.bsky.feed.post/root1', 'cid' => 'cid-root1'],
                'parent' => ['uri' => $parentUri, 'cid' => 'cid-parent'],
            ],
        ],
    ];
}

test('poll returns replies on the account posts newer than the cursor', function (): void {
    Http::fake([
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_NOTIFICATIONS.'*' => Http::response(['notifications' => [
            blueskyReplyNotification('c2', 'at://did:plc:fan/app.bsky.feed.post/c1', inboxTime('12:00')->toIso8601ZuluString()),
            blueskyReplyNotification('c1', 'at://did:plc:me/app.bsky.feed.post/root1', inboxTime('11:00')->toIso8601ZuluString()),
            blueskyReplyNotification('old', 'at://did:plc:me/app.bsky.feed.post/root1', inboxTime('09:00')->toIso8601ZuluString()),
        ]]),
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_RECORDS.'*' => Http::response(['records' => []]),
        "{$this->appview}/xrpc/".BlueskyLexicon::GET_POSTS.'*' => Http::response(['posts' => [[
            'uri' => 'at://did:plc:me/app.bsky.feed.post/root1',
            'cid' => 'cid-root1',
            'indexedAt' => inboxTime('10:00', -1)->toIso8601ZuluString(),
            'record' => ['text' => 'My post'],
        ]]]),
    ]);

    $result = app(BlueskyInboxDriver::class)->poll($this->account, ConversationKind::Comment, blueskyFeedCursor(inboxTime('10:00')), inboxDay(-30));

    expect($result->messages)->toHaveCount(2)
        ->and(blueskyFeedWatermarks($result->cursor))->toBe(['notifications' => inboxTime('12:00')->toIso8601String(), 'records' => inboxTime('10:00')->toIso8601String()])
        ->and($result->messages[0]->platformParentId)->toBe('at://did:plc:fan/app.bsky.feed.post/c1')
        ->and($result->messages[1]->platformParentId)->toBeNull()
        ->and($result->messages[1]->subject->text)->toBe('My post')
        ->and($result->messages[1]->subject->remoteId)->toBe('root1')
        ->and($result->messages[1]->replyTarget?->toArray())->toEqual(['network' => 'bluesky', 'cid' => 'cid-c1']);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'updateSeen'));
});

test('a reply on the account post that mentions the account is a comment', function (): void {
    $mention = blueskyReplyNotification('c1', 'at://did:plc:me/app.bsky.feed.post/root1', inboxTime('11:00')->toIso8601ZuluString());
    data_set($mention, 'reason', 'mention');
    Http::fake([
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_NOTIFICATIONS.'*' => Http::response(['notifications' => [$mention]]),
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_RECORDS.'*' => Http::response(['records' => []]),
        "{$this->appview}/xrpc/*" => Http::response(['posts' => []]),
    ]);

    $result = app(BlueskyInboxDriver::class)->poll($this->account, ConversationKind::Comment, blueskyFeedCursor(inboxTime('10:00')), inboxDay(-30));

    expect($result->messages)->toHaveCount(1)
        ->and($result->messages[0]->kind)->toBe(ConversationKind::Comment)
        ->and($result->messages[0]->platformMessageId)->toBe('at://did:plc:fan/app.bsky.feed.post/c1');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), BlueskyLexicon::LIST_NOTIFICATIONS)
        && str_contains((string) parse_url($request->url(), PHP_URL_QUERY), 'reasons=mention'));
});

test('poll skips replies on posts of other accounts', function (): void {
    $foreign = blueskyReplyNotification('c1', 'at://did:plc:other/app.bsky.feed.post/p', inboxTime('11:00')->toIso8601ZuluString());
    data_set($foreign, 'record.reply.root.uri', 'at://did:plc:other/app.bsky.feed.post/p');
    Http::fake(["{$this->service}/xrpc/*" => Http::response(['notifications' => [$foreign]])]);

    $result = app(BlueskyInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, inboxDay(-30));

    expect($result->messages)->toBe([]);
});

test('reply posts under the parent with the root reference', function (): void {
    $conversation = InboxConversation::factory()->create([
        'social_account_id' => $this->account->id,
        'platform_conversation_id' => 'at://did:plc:me/app.bsky.feed.post/root1',
        'platform_conversation_hash' => PlatformIdHash::hash('at://did:plc:me/app.bsky.feed.post/root1'),
        'reply_target' => new BlueskyReplyTarget('cid-root1'),
    ]);
    $parent = InboxMessage::factory()->for($conversation, 'conversation')->create([
        'platform_message_id' => 'at://did:plc:fan/app.bsky.feed.post/c1',
        'reply_target' => new BlueskyReplyTarget('cid-c1'),
    ]);
    Http::fake(["{$this->service}/xrpc/".BlueskyLexicon::CREATE_RECORD => Http::response(['uri' => 'at://did:plc:me/app.bsky.feed.post/r1', 'cid' => 'cid-r1'])]);

    $sent = app(BlueskyInboxDriver::class)->reply($this->account, $parent, '@fan.bsky.social thanks!');

    expect($sent->platformMessageId)->toBe('at://did:plc:me/app.bsky.feed.post/r1')
        ->and($sent->replyTarget)->toEqual(new BlueskyReplyTarget('cid-r1'));
    Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'record.reply.parent.uri') === 'at://did:plc:fan/app.bsky.feed.post/c1'
        && data_get($request->data(), 'record.reply.root.cid') === 'cid-root1');
});

function blueskyOwnReplyRecord(string $rkey, string $parentUri, string $createdAt, string $rootUri = 'at://did:plc:me/app.bsky.feed.post/root1'): array
{
    return [
        'uri' => "at://did:plc:me/app.bsky.feed.post/{$rkey}",
        'cid' => "cid-{$rkey}",
        'value' => [
            'text' => "Own {$rkey}",
            'createdAt' => $createdAt,
            'reply' => [
                'root' => ['uri' => $rootUri, 'cid' => 'cid-root1'],
                'parent' => ['uri' => $parentUri, 'cid' => 'cid-parent'],
            ],
        ],
    ];
}

test('poll asks for reply and mention notifications and posts in the repeated-key form atproto reads', function (): void {
    Http::fake([
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_NOTIFICATIONS.'*' => Http::response(['notifications' => [
            blueskyReplyNotification('c1', 'at://did:plc:me/app.bsky.feed.post/root1', inboxTime('11:00')->toIso8601ZuluString()),
        ]]),
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_RECORDS.'*' => Http::response(['records' => []]),
        "{$this->appview}/xrpc/".BlueskyLexicon::GET_POSTS.'*' => Http::response(['posts' => []]),
    ]);

    app(BlueskyInboxDriver::class)->poll($this->account, ConversationKind::Comment, blueskyFeedCursor(inboxTime('10:00')), inboxDay(-30));

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), BlueskyLexicon::LIST_NOTIFICATIONS)
        && parse_url($request->url(), PHP_URL_QUERY) === 'reasons=reply&reasons=mention&limit=100');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), BlueskyLexicon::GET_POSTS)
        && parse_url($request->url(), PHP_URL_QUERY) === 'uris='.rawurlencode('at://did:plc:me/app.bsky.feed.post/root1'));
    Http::assertNotSent(fn (Request $request): bool => str_contains(rawurldecode($request->url()), '[0]'));
});

test('poll drops notifications that are not replies', function (): void {
    $like = blueskyReplyNotification('l1', 'at://did:plc:me/app.bsky.feed.post/root1', inboxTime('11:00')->toIso8601ZuluString());
    $like['reason'] = 'like';
    Http::fake([
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_NOTIFICATIONS.'*' => Http::response(['notifications' => [
            $like,
            blueskyReplyNotification('c1', 'at://did:plc:me/app.bsky.feed.post/root1', inboxTime('10:30')->toIso8601ZuluString()),
        ]]),
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_RECORDS.'*' => Http::response(['records' => []]),
        "{$this->appview}/xrpc/*" => Http::response(['posts' => []]),
    ]);

    $result = app(BlueskyInboxDriver::class)->poll($this->account, ConversationKind::Comment, blueskyFeedCursor(inboxTime('10:00')), inboxDay(-30));

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['at://did:plc:fan/app.bsky.feed.post/c1']);
});

test('poll picks up replies the account wrote in the Bluesky app', function (): void {
    Http::fake([
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_NOTIFICATIONS.'*' => Http::response(['notifications' => []]),
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_RECORDS.'*' => Http::response(['records' => [
            blueskyOwnReplyRecord('r2', 'at://did:plc:fan/app.bsky.feed.post/c1', inboxTime('12:00')->toIso8601ZuluString()),
            blueskyOwnReplyRecord('thread2', 'at://did:plc:me/app.bsky.feed.post/root1', inboxTime('11:30')->toIso8601ZuluString()),
            blueskyOwnReplyRecord('elsewhere', 'at://did:plc:other/app.bsky.feed.post/x', inboxTime('11:00')->toIso8601ZuluString(), 'at://did:plc:other/app.bsky.feed.post/x'),
            blueskyOwnReplyRecord('old', 'at://did:plc:fan/app.bsky.feed.post/c0', inboxTime('09:00')->toIso8601ZuluString()),
        ]]),
        "{$this->appview}/xrpc/*" => Http::response(['posts' => []]),
    ]);

    $result = app(BlueskyInboxDriver::class)->poll($this->account, ConversationKind::Comment, blueskyFeedCursor(inboxTime('10:00')), inboxDay(-30));

    expect($result->messages)->toHaveCount(1)
        ->and($result->messages[0]->platformMessageId)->toBe('at://did:plc:me/app.bsky.feed.post/r2')
        ->and($result->messages[0]->direction)->toBe(MessageDirection::Outbound)
        ->and($result->messages[0]->platformParentId)->toBe('at://did:plc:fan/app.bsky.feed.post/c1')
        ->and($result->messages[0]->subject->platformId)->toBe('at://did:plc:me/app.bsky.feed.post/root1')
        ->and($result->messages[0]->platformCreatedAt->toIso8601ZuluString())->toBe(inboxTime('12:00')->toIso8601ZuluString());
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), BlueskyLexicon::LIST_RECORDS)
        && parse_url($request->url(), PHP_URL_QUERY) === 'repo='.rawurlencode('did:plc:me').'&collection=app.bsky.feed.post&limit=100');
});

test('a reply written in the Bluesky app marks the comment answered', function (): void {
    $this->travelTo(inboxTime('12:00'));
    setInboxNetworksEnabled(true);
    Http::fake([
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_NOTIFICATIONS.'*' => Http::response(['notifications' => [
            blueskyReplyNotification('c1', 'at://did:plc:me/app.bsky.feed.post/root1', inboxTime('11:00')->toIso8601ZuluString()),
        ]]),
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_RECORDS.'*' => Http::response(['records' => [
            blueskyOwnReplyRecord('r1', 'at://did:plc:fan/app.bsky.feed.post/c1', inboxTime('12:00')->toIso8601ZuluString()),
        ]]),
        "{$this->appview}/xrpc/*" => Http::response(['posts' => []]),
    ]);

    Post::factory()->forAccount($this->account)->published()->create(['platform_post_id' => 'root1']);

    (new SyncInboxAccount($this->account->id, ConversationKind::Comment, true))->handle();

    $comment = InboxMessage::query()->where('platform_message_id', 'at://did:plc:fan/app.bsky.feed.post/c1')->sole();
    expect($comment->answered_at)->not->toBeNull()
        ->and($comment->conversation->open_count)->toBe(0);
});

test('the cursor never moves backwards', function (): void {
    Http::fake([
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_NOTIFICATIONS.'*' => Http::response(['notifications' => [
            blueskyReplyNotification('old', 'at://did:plc:me/app.bsky.feed.post/root1', inboxTime('09:00')->toIso8601ZuluString()),
        ]]),
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_RECORDS.'*' => Http::response(['records' => [
            blueskyOwnReplyRecord('older', 'at://did:plc:fan/app.bsky.feed.post/c0', inboxTime('08:00')->toIso8601ZuluString()),
        ]]),
        "{$this->appview}/xrpc/*" => Http::response(['posts' => []]),
    ]);

    $result = app(BlueskyInboxDriver::class)->poll($this->account, ConversationKind::Comment, blueskyFeedCursor(inboxTime('10:00')), inboxDay(-30));

    expect(blueskyFeedWatermarks($result->cursor))->toBe(['notifications' => inboxTime('10:00')->toIso8601String(), 'records' => inboxTime('10:00')->toIso8601String()]);
});

test('an own reply dated ahead never moves the notifications past one not indexed yet', function (): void {
    Http::fake([
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_NOTIFICATIONS.'*' => Http::sequence()
            ->push(['notifications' => [blueskyReplyNotification('c1', 'at://did:plc:me/app.bsky.feed.post/root1', inboxTime('11:00')->toIso8601ZuluString())]])
            ->push(['notifications' => [
                blueskyReplyNotification('late', 'at://did:plc:me/app.bsky.feed.post/root1', inboxTime('11:30')->toIso8601ZuluString()),
                blueskyReplyNotification('c1', 'at://did:plc:me/app.bsky.feed.post/root1', inboxTime('11:00')->toIso8601ZuluString()),
            ]]),
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_RECORDS.'*' => Http::response(['records' => [
            blueskyOwnReplyRecord('mine', 'at://did:plc:fan/app.bsky.feed.post/c1', inboxTime('11:45')->toIso8601ZuluString()),
        ]]),
        "{$this->appview}/xrpc/*" => Http::response(['posts' => []]),
    ]);
    $this->travelTo(inboxTime('12:00'));
    $driver = app(BlueskyInboxDriver::class);

    $first = $driver->poll($this->account, ConversationKind::Comment, blueskyFeedCursor(inboxTime('10:00')), inboxDay(-30));
    $second = $driver->poll($this->account, ConversationKind::Comment, $first->cursor, inboxDay(-30));

    expect(collect($second->messages)->pluck('platformMessageId')->all())->toContain('at://did:plc:fan/app.bsky.feed.post/late');
});

test('a poll that stops at its page limit resumes the older notifications before moving the watermark', function (): void {
    $page = fn (string $rkey, string $at, ?string $cursor): array => array_filter([
        'notifications' => [blueskyReplyNotification($rkey, 'at://did:plc:me/app.bsky.feed.post/root1', $at)],
        'cursor' => $cursor,
    ]);
    $sequence = Http::sequence();
    foreach (range(1, 20) as $index) {
        $sequence->push($page("n{$index}", now()->subMinutes($index)->toIso8601ZuluString(), "p{$index}"));
    }
    $sequence->push($page('n21', now()->subMinutes(21)->toIso8601ZuluString(), null));
    Http::fake([
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_NOTIFICATIONS.'*' => $sequence,
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_RECORDS.'*' => Http::response(['records' => []]),
        "{$this->appview}/xrpc/*" => Http::response(['posts' => []]),
    ]);
    $driver = app(BlueskyInboxDriver::class);
    $watermark = blueskyFeedCursor(now()->subDay());

    $first = $driver->poll($this->account, ConversationKind::Comment, $watermark, inboxDay(-30));
    $second = $driver->poll($this->account, ConversationKind::Comment, $first->cursor, inboxDay(-30));

    expect($first->messages)->toHaveCount(20)
        ->and($first->outcome)->toBe(SyncOutcome::StoppedAtBudget)
        ->and(collect($second->messages)->pluck('platformMessageId')->all())->toBe(['at://did:plc:fan/app.bsky.feed.post/n21'])
        ->and($second->outcome)->not->toBe(SyncOutcome::StoppedAtBudget)
        ->and(data_get(blueskyFeedWatermarks($second->cursor), 'notifications'))->toBe(now()->subMinute()->toIso8601String());
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), BlueskyLexicon::LIST_NOTIFICATIONS) && str_contains($request->url(), 'cursor=p20'));
});

test('the Bluesky driver reads comments, mentions and direct messages, replies within 300 characters and returns nothing for reviews', function (): void {
    $driver = app(BlueskyInboxDriver::class);

    expect($driver->conversationKinds())->toBe([ConversationKind::Comment, ConversationKind::Mention, ConversationKind::DirectMessage])
        ->and($driver->replyLimit($this->account)->max)->toBe(300)
        ->and(fn () => $driver->poll($this->account, ConversationKind::Review, 'c', CarbonImmutable::now()))->toThrow(UndeclaredConversationKindException::class);
});

test('reads use the inbox timeout while a reply keeps the social timeout', function (): void {
    config()->set('trypost.inbox.http_timeout_seconds', 7);
    $this->account->update(['token_expires_at' => now()->addDay()]);
    $timeouts = collect();
    Http::fake(function (Request $request, array $options) use ($timeouts) {
        $timeouts->put(Str::contains($request->url(), BlueskyLexicon::CREATE_RECORD) ? 'reply' : 'read', data_get($options, 'timeout'));

        if (Str::contains($request->url(), BlueskyLexicon::CREATE_RECORD)) {
            return Http::response(['uri' => 'at://did:plc:me/app.bsky.feed.post/r1', 'cid' => 'cid-r1']);
        }

        return Http::response([]);
    });
    $driver = app(BlueskyInboxDriver::class);
    $parent = InboxMessage::factory()->for(InboxConversation::factory()->create(['social_account_id' => $this->account->id]), 'conversation')->create();

    $driver->poll($this->account, ConversationKind::Comment, null, now()->subDay()->toImmutable());
    $driver->reply($this->account, $parent, 'thanks!');

    expect($timeouts->get('read'))->toBe(7)
        ->and($timeouts->get('reply'))->toBe(120);
});

test('notification pages are followed until one reaches the watermark', function (): void {
    Http::fake([
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_NOTIFICATIONS.'*' => Http::sequence()
            ->push(['notifications' => [
                blueskyReplyNotification('n1', 'at://did:plc:me/app.bsky.feed.post/root1', inboxTime('12:00')->toIso8601ZuluString()),
                blueskyReplyNotification('n2', 'at://did:plc:me/app.bsky.feed.post/root1', inboxTime('11:30')->toIso8601ZuluString()),
            ], 'cursor' => 'p2'])
            ->push(['notifications' => [
                blueskyReplyNotification('n3', 'at://did:plc:me/app.bsky.feed.post/root1', inboxTime('11:00')->toIso8601ZuluString()),
                blueskyReplyNotification('old', 'at://did:plc:me/app.bsky.feed.post/root1', inboxTime('09:00')->toIso8601ZuluString()),
            ], 'cursor' => 'p3']),
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_RECORDS.'*' => Http::response(['records' => []]),
        "{$this->appview}/xrpc/*" => Http::response(['posts' => []]),
    ]);

    $result = app(BlueskyInboxDriver::class)->poll($this->account, ConversationKind::Comment, blueskyFeedCursor(inboxTime('10:00')), inboxDay(-30));

    expect(collect($result->messages)->pluck('body')->all())->toBe(['Reply n1', 'Reply n2', 'Reply n3'])
        ->and($result->outcome)->not->toBe(SyncOutcome::StoppedAtBudget)
        ->and(data_get(blueskyFeedWatermarks($result->cursor), 'notifications'))->toBe(inboxTime('12:00')->toIso8601String());
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), BlueskyLexicon::LIST_NOTIFICATIONS) && str_contains($request->url(), 'cursor=p2'));
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'cursor=p3'));
});

test('own record pages are followed and the read stops at a record without a date', function (): void {
    $undated = blueskyOwnReplyRecord('undated', 'at://did:plc:fan/app.bsky.feed.post/c9', inboxTime('11:00')->toIso8601ZuluString());
    data_forget($undated, 'value.createdAt');
    Http::fake([
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_NOTIFICATIONS.'*' => Http::response(['notifications' => []]),
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_RECORDS.'*' => Http::sequence()
            ->push(['records' => [blueskyOwnReplyRecord('r1', 'at://did:plc:fan/app.bsky.feed.post/c1', inboxTime('12:00')->toIso8601ZuluString())], 'cursor' => 'rp2'])
            ->push(['records' => [
                blueskyOwnReplyRecord('r2', 'at://did:plc:fan/app.bsky.feed.post/c2', inboxTime('11:30')->toIso8601ZuluString()),
                $undated,
                blueskyOwnReplyRecord('r3', 'at://did:plc:fan/app.bsky.feed.post/c3', inboxTime('10:30')->toIso8601ZuluString()),
            ], 'cursor' => 'rp3']),
        "{$this->appview}/xrpc/*" => Http::response(['posts' => []]),
    ]);

    $result = app(BlueskyInboxDriver::class)->poll($this->account, ConversationKind::Comment, blueskyFeedCursor(inboxTime('10:00')), inboxDay(-30));

    expect(collect($result->messages)->pluck('body')->all())->toBe(['Own r1', 'Own r2'])
        ->and(data_get(blueskyFeedWatermarks($result->cursor), 'records'))->toBe(inboxTime('12:00')->toIso8601String());
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), BlueskyLexicon::LIST_RECORDS) && str_contains($request->url(), 'cursor=rp2'));
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'cursor=rp3'));
});

test('an own record dated in the future is read but never moves the records watermark', function (): void {
    $this->travelTo(inboxTime('12:00'));
    Http::fake([
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_NOTIFICATIONS.'*' => Http::response(['notifications' => []]),
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_RECORDS.'*' => Http::response(['records' => [
            blueskyOwnReplyRecord('ahead', 'at://did:plc:fan/app.bsky.feed.post/c1', inboxTime('12:00', 1)->toIso8601ZuluString()),
        ]]),
        "{$this->appview}/xrpc/*" => Http::response(['posts' => []]),
    ]);

    $result = app(BlueskyInboxDriver::class)->poll($this->account, ConversationKind::Comment, blueskyFeedCursor(inboxTime('10:00')), inboxDay(-30));

    expect(collect($result->messages)->pluck('body')->all())->toBe(['Own ahead'])
        ->and(data_get(blueskyFeedWatermarks($result->cursor), 'records'))->toBe(inboxTime('10:00')->toIso8601String());
});

test('an expired session is refreshed before the notifications are read', function (): void {
    $this->account->update(['token_expires_at' => now()->subMinute()]);
    Http::fake([
        "{$this->service}/xrpc/".BlueskyLexicon::REFRESH_SESSION => Http::response(['did' => 'did:plc:me', 'handle' => 'me.bsky.social', 'accessJwt' => 'fresh-access', 'refreshJwt' => 'fresh-refresh']),
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_NOTIFICATIONS.'*' => Http::response(['notifications' => []]),
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_RECORDS.'*' => Http::response(['records' => []]),
        "{$this->appview}/xrpc/*" => Http::response(['posts' => []]),
    ]);

    app(BlueskyInboxDriver::class)->poll($this->account, ConversationKind::Comment, blueskyFeedCursor(inboxTime('10:00')), inboxDay(-30));

    $urls = Http::recorded()->map(fn (array $pair): string => $pair[0]->url())->values();
    expect($urls->search(fn (string $url): bool => str_contains($url, BlueskyLexicon::REFRESH_SESSION)))
        ->toBeLessThan($urls->search(fn (string $url): bool => str_contains($url, BlueskyLexicon::LIST_NOTIFICATIONS)))
        ->and($this->account->fresh()->access_token)->toBe('fresh-access');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), BlueskyLexicon::LIST_NOTIFICATIONS) && $request->hasHeader('Authorization', 'Bearer fresh-access'));
});

test('subjects are read 25 roots at a time and a failed read only leaves its roots without text', function (): void {
    $notifications = collect(range(1, 26))->map(function (int $index): array {
        $item = blueskyReplyNotification("c{$index}", "at://did:plc:me/app.bsky.feed.post/root{$index}", inboxTime('12:00')->subMinutes($index)->toIso8601ZuluString());
        data_set($item, 'record.reply.root.uri', "at://did:plc:me/app.bsky.feed.post/root{$index}");

        return $item;
    })->all();
    Http::fake([
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_NOTIFICATIONS.'*' => Http::response(['notifications' => $notifications]),
        "{$this->service}/xrpc/".BlueskyLexicon::LIST_RECORDS.'*' => Http::response(['records' => []]),
        "{$this->appview}/xrpc/".BlueskyLexicon::GET_POSTS.'*' => Http::sequence()
            ->push(['posts' => [[
                'uri' => 'at://did:plc:me/app.bsky.feed.post/root1',
                'record' => ['text' => 'First root'],
                'embed' => ['images' => [['thumb' => 'https://cdn.example/thumb.jpg', 'fullsize' => 'https://cdn.example/full.jpg']]],
            ]]])
            ->push(['error' => 'InternalServerError'], 500),
    ]);

    $result = app(BlueskyInboxDriver::class)->poll($this->account, ConversationKind::Comment, blueskyFeedCursor(inboxTime('10:00')), inboxDay(-30));
    $subjects = collect($result->messages)->keyBy(fn (IncomingMessage $message): string => $message->subject->platformId)->map->subject;

    expect($result->messages)->toHaveCount(26)
        ->and($subjects['at://did:plc:me/app.bsky.feed.post/root1']->text)->toBe('First root')
        ->and($subjects['at://did:plc:me/app.bsky.feed.post/root1']->media)->toEqual([IncomingMedia::image('https://cdn.example/thumb.jpg')])
        ->and($subjects['at://did:plc:me/app.bsky.feed.post/root26']->text)->toBeNull();
    Http::assertSentCount(4);
});
