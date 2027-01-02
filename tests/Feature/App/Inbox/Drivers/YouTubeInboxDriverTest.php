<?php

declare(strict_types=1);

use App\Actions\Inbox\ReplyToInboxMessage;
use App\Dto\Inbox\IncomingMedia;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\OutboundMessageKind;
use App\Exceptions\Social\YouTubePublishException;
use App\Exceptions\TokenExpiredException;
use App\Jobs\Inbox\SendOutboundInboxMessage;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Services\Inbox\Drivers\YouTubeInboxDriver;
use App\Services\Inbox\YouTubeQuota;
use App\Services\Social\ConnectionVerifier;
use App\Support\Inbox\PlatformIdHash;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->account = SocialAccount::factory()->youtube()->create([
        'platform_user_id' => 'UCme',
        'token_expires_at' => now()->addHour(),
    ]);
    $this->api = config('trypost.platforms.youtube.data_api');
    $this->since = inboxDay(-30);
});

function youtubeComment(string $id, string $author = 'UCfan', ?string $at = null, ?string $parent = null): array
{
    $at ??= inboxTime('10:00')->toIso8601ZuluString();

    return [
        'id' => $id,
        'snippet' => array_filter([
            'authorDisplayName' => $author === 'UCme' ? '@me' : '@fan',
            'authorProfileImageUrl' => 'https://yt3.ggpht.com/fan.jpg',
            'authorChannelId' => ['value' => $author],
            'textDisplay' => "Comment {$id}",
            'parentId' => $parent,
            'publishedAt' => $at,
            'updatedAt' => $at,
        ]),
    ];
}

function youtubeThread(string $id, int $replyCount, array $replies = [], ?string $at = null): array
{
    return [
        'id' => $id,
        'snippet' => [
            'videoId' => 'vid1',
            'totalReplyCount' => $replyCount,
            'topLevelComment' => youtubeComment($id, at: $at),
        ],
        'replies' => ['comments' => $replies],
    ];
}

function youtubeVideos(): array
{
    return ['items' => [[
        'id' => 'vid1',
        'snippet' => [
            'title' => 'My video',
            'publishedAt' => inboxTime('10:00', -6)->toIso8601ZuluString(),
            'thumbnails' => ['medium' => ['url' => 'https://i.ytimg.com/vi/vid1/mqdefault.jpg']],
        ],
    ]]];
}

test('poll maps threads, inline replies and the channel own reply', function (): void {
    Http::fake([
        "{$this->api}/commentThreads*" => Http::response(['items' => [
            youtubeThread('c1', 1, [youtubeComment('c1.r1', 'UCme', inboxTime('11:00')->toIso8601ZuluString(), 'c1')]),
        ]]),
        "{$this->api}/videos*" => Http::response(youtubeVideos()),
    ]);

    $result = app(YouTubeInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since);

    expect($result->messages)->toHaveCount(2)
        ->and($result->messages[0]->platformMessageId)->toBe('c1')
        ->and($result->messages[0]->direction)->toBe(MessageDirection::Inbound)
        ->and($result->messages[0]->authorUsername)->toBe('fan')
        ->and($result->messages[0]->meta)->toEqual(['platform_reply_count' => 1, 'platform_updated_at' => inboxTime('10:00')->toIso8601ZuluString()])
        ->and($result->messages[0]->subject->platformId)->toBe('vid1')
        ->and($result->messages[0]->subject->text)->toBe('My video')
        ->and($result->messages[0]->subject->remoteId)->toBe('vid1')
        ->and($result->messages[0]->subject->media)->toEqual([IncomingMedia::image('https://i.ytimg.com/vi/vid1/mqdefault.jpg')])
        ->and($result->messages[1]->platformParentId)->toBe('c1')
        ->and($result->messages[1]->direction)->toBe(MessageDirection::Outbound)
        ->and($result->messages[1]->platformUrl)->toBe(config('trypost.platforms.youtube.web').'/watch?v=vid1&lc=c1.r1')
        ->and($result->cursor)->toBe(inboxTime('10:00')->toIso8601ZuluString());
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'allThreadsRelatedToChannelId=UCme')
        && str_contains($request->url(), 'textFormat=plainText'));
});

test('an unchanged thread is skipped without reading its replies', function (): void {
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->account->id]);
    InboxMessage::factory()->for($conversation, 'conversation')->create([
        'platform_message_id' => 'c1',
        'platform_message_hash' => PlatformIdHash::hash('c1'),
        'platform_reply_count' => 3, 'platform_updated_at' => inboxTime('10:00'),
    ]);
    Http::fake([
        "{$this->api}/commentThreads*" => Http::response(['items' => [youtubeThread('c1', 3)]]),
        "{$this->api}/*" => Http::response(['items' => []]),
    ]);

    $result = app(YouTubeInboxDriver::class)->poll($this->account, ConversationKind::Comment, inboxTime('10:00')->toIso8601ZuluString(), $this->since);

    expect($result->messages)->toBe([]);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/comments?'));
});

test('a thread whose reply count changed fetches its replies', function (): void {
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->account->id]);
    InboxMessage::factory()->for($conversation, 'conversation')->create([
        'platform_message_id' => 'c1',
        'platform_message_hash' => PlatformIdHash::hash('c1'),
        'platform_reply_count' => 0, 'platform_updated_at' => inboxTime('10:00', -26),
    ]);
    Http::fake([
        "{$this->api}/commentThreads*" => Http::response(['items' => [youtubeThread('c1', 2, [], inboxTime('10:00', -26)->toIso8601ZuluString())]]),
        "{$this->api}/comments*" => Http::response(['items' => [
            youtubeComment('c1.r1', at: inboxTime('09:00')->toIso8601ZuluString(), parent: 'c1'),
            youtubeComment('c1.r2', at: inboxTime('09:30')->toIso8601ZuluString(), parent: 'c1'),
        ]]),
        "{$this->api}/videos*" => Http::response(youtubeVideos()),
    ]);

    $result = app(YouTubeInboxDriver::class)->poll($this->account, ConversationKind::Comment, inboxTime('08:00')->toIso8601ZuluString(), $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['c1', 'c1.r1', 'c1.r2']);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/comments?') && str_contains($request->url(), 'parentId=c1'));
});

test('a thread with several pages of replies reads them all up to the page cap', function (): void {
    $page = 0;
    Http::fake([
        "{$this->api}/commentThreads*" => Http::response(['items' => [youtubeThread('c1', 5000)]]),
        "{$this->api}/comments*" => function () use (&$page) {
            $page++;

            return Http::response(['items' => [youtubeComment("c1.r{$page}", at: inboxTime('09:00')->toIso8601ZuluString(), parent: 'c1')], 'nextPageToken' => "page-{$page}"]);
        },
        "{$this->api}/videos*" => Http::response(youtubeVideos()),
    ]);

    $result = app(YouTubeInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since);

    expect($result->messages)->toHaveCount(11)
        ->and($page)->toBe(10);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/comments?') && str_contains($request->url(), 'pageToken=page-1'));
});

test('a quota refusal from google spends the day for every account', function (): void {
    Http::fake(["{$this->api}/*" => Http::response(['error' => ['code' => 403, 'message' => 'quota', 'errors' => [['reason' => 'quotaExceeded']]]], 403)]);

    expect(fn () => app(YouTubeInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since))
        ->toThrow(fn (YouTubePublishException $exception) => expect($exception->isLimit())->toBeTrue());
    expect(app(YouTubeQuota::class)->used())->toBe((int) config('trypost.inbox.youtube.daily_units'));
});

test('a dead token surfaces as token expired', function (): void {
    Http::fake(["{$this->api}/*" => Http::response(['error' => ['code' => 401, 'message' => 'Invalid Credentials']], 401)]);

    expect(fn () => app(YouTubeInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since))
        ->toThrow(TokenExpiredException::class);
});

test('a reply always targets the top-level comment and spends 50 units', function (): void {
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->account->id, 'platform_conversation_id' => 'vid1']);
    $root = InboxMessage::factory()->for($conversation, 'conversation')->create(['platform_message_id' => 'c1', 'platform_message_hash' => PlatformIdHash::hash('c1')]);
    $nested = InboxMessage::factory()->for($conversation, 'conversation')->create(['platform_message_id' => 'c1.r1', 'platform_message_hash' => PlatformIdHash::hash('c1.r1'), 'parent_id' => $root->id, 'root_id' => $root->id]);
    Http::fake(["{$this->api}/comments*" => Http::response(youtubeComment('c1.r9', 'UCme', inboxTime('12:00')->toIso8601ZuluString(), 'c1'))]);

    $sent = app(YouTubeInboxDriver::class)->reply($this->account, $nested, '@fan thanks');

    expect($sent->platformMessageId)->toBe('c1.r9')
        ->and($sent->platformUrl)->toBe(config('trypost.platforms.youtube.web').'/watch?v=vid1&lc=c1.r9')
        ->and(app(YouTubeQuota::class)->used())->toBe(50);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_contains($request->url(), '/comments?part=snippet')
        && $request['snippet'] === ['parentId' => 'c1', 'textOriginal' => '@fan thanks']);
});

test('a channel without force-ssl has no inbox access', function (): void {
    expect($this->account->hasInboxCommentAccess())->toBeTrue();

    $this->account->update(['scopes' => ['https://www.googleapis.com/auth/youtube.upload', 'https://www.googleapis.com/auth/youtube.readonly']]);

    expect($this->account->fresh()->hasInboxCommentAccess())->toBeFalse();
});

test('a poll reads three pages of threads, a first read twenty, and both stop at a thread older than the backfill', function (?string $cursor, int $pages): void {
    $page = 0;
    Http::fake([
        "{$this->api}/commentThreads*" => function () use (&$page) {
            $page++;

            return Http::response(['items' => [youtubeThread("t{$page}", 0)], 'nextPageToken' => "p{$page}"]);
        },
        "{$this->api}/videos*" => Http::response(youtubeVideos()),
    ]);

    app(YouTubeInboxDriver::class)->poll($this->account, ConversationKind::Comment, $cursor, $this->since);

    expect($page)->toBe($pages);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/commentThreads') && str_contains($request->url(), 'pageToken=p1'));
})->with([
    'a regular poll' => [fn () => inboxTime('08:00')->toIso8601ZuluString(), 3],
    'a first read' => [null, 20],
]);

test('the thread pages stop at the first page holding a thread older than the backfill', function (): void {
    Http::fake([
        "{$this->api}/commentThreads*" => Http::sequence()
            ->push(['items' => [youtubeThread('t1', 0)], 'nextPageToken' => 'p1'])
            ->push(['items' => [youtubeThread('t2', 0), youtubeThread('old', 0, at: inboxDay(-40)->toIso8601ZuluString())], 'nextPageToken' => 'p2']),
        "{$this->api}/videos*" => Http::response(youtubeVideos()),
    ]);

    $result = app(YouTubeInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['t1', 't2']);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'pageToken=p2'));
});

test('an edited top-level comment is read again although its reply count is the same', function (): void {
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->account->id]);
    InboxMessage::factory()->for($conversation, 'conversation')->create([
        'platform_message_id' => 'c1',
        'platform_message_hash' => PlatformIdHash::hash('c1'),
        'platform_reply_count' => 0, 'platform_updated_at' => inboxTime('09:00'),
    ]);
    Http::fake([
        "{$this->api}/commentThreads*" => Http::response(['items' => [youtubeThread('c1', 0)]]),
        "{$this->api}/videos*" => Http::response(youtubeVideos()),
    ]);

    $result = app(YouTubeInboxDriver::class)->poll($this->account, ConversationKind::Comment, inboxTime('08:00')->toIso8601ZuluString(), $this->since);

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['c1']);
});

test('videos are read fifty at a time and a video YouTube does not return leaves a bare subject', function (): void {
    $threads = collect(range(1, 51))->map(fn (int $i): array => [...youtubeThread("c{$i}", 0), 'snippet' => [...youtubeThread("c{$i}", 0)['snippet'], 'videoId' => "v{$i}"]])->all();
    Http::fake([
        "{$this->api}/commentThreads*" => Http::response(['items' => $threads]),
        "{$this->api}/videos*" => Http::response(['items' => []]),
    ]);

    $result = app(YouTubeInboxDriver::class)->poll($this->account, ConversationKind::Comment, inboxTime('08:00')->toIso8601ZuluString(), $this->since);

    expect(collect(Http::recorded())->filter(fn (array $pair): bool => str_contains($pair[0]->url(), '/videos'))->count())->toBe(2)
        ->and($result->messages[0]->subject->text)->toBeNull()
        ->and($result->messages[0]->subject->media)->toBe([])
        ->and($result->messages[0]->subject->url)->toBe(config('trypost.platforms.youtube.web').'/watch?v=v1');
});

test('a poll with no thread keeps its cursor, and a first one starts from now', function (): void {
    $this->freezeSecond();
    Http::fake(["{$this->api}/*" => Http::response(['items' => []])]);
    $driver = app(YouTubeInboxDriver::class);

    expect($driver->poll($this->account, ConversationKind::Comment, inboxTime('08:00')->toIso8601ZuluString(), $this->since)->cursor)->toBe(inboxTime('08:00')->toIso8601ZuluString())
        ->and($driver->poll($this->account, ConversationKind::Comment, null, $this->since)->cursor)->toBe(now()->toIso8601String());
});

test('an expired token is refreshed before the threads are read', function (): void {
    $this->account->update(['token_expires_at' => now()->subMinute()]);
    $this->mock(ConnectionVerifier::class)->shouldReceive('refreshToken')->once()->andReturnUsing(function (SocialAccount $account): bool {
        $account->forceFill(['access_token' => 'refreshed-token', 'token_expires_at' => now()->addHour()])->save();

        return true;
    });
    Http::fake(["{$this->api}/*" => Http::response(['items' => []])]);

    app(YouTubeInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since);

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer refreshed-token'));
});

test('a failed replies read fails the whole poll', function (): void {
    Http::fake([
        "{$this->api}/commentThreads*" => Http::response(['items' => [youtubeThread('c1', 3), youtubeThread('c2', 0)]]),
        "{$this->api}/videos*" => Http::response(youtubeVideos()),
        "{$this->api}/comments*" => Http::response(['error' => ['code' => 500, 'message' => 'Backend Error']], 500),
    ]);

    expect(fn () => app(YouTubeInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since))
        ->toThrow(YouTubePublishException::class);
});

test('a poll whose quota runs out midway fails as a limit until midnight pacific', function (): void {
    config()->set(['trypost.inbox.youtube.daily_units' => 52, 'trypost.inbox.youtube.reply_reserve_units' => 50]);
    Http::fake([
        "{$this->api}/commentThreads*" => Http::response(['items' => [youtubeThread('c1', 3)]]),
        "{$this->api}/*" => Http::response(['items' => []]),
    ]);

    try {
        app(YouTubeInboxDriver::class)->poll($this->account, ConversationKind::Comment, null, $this->since);
        $this->fail('Expected the quota to stop the poll.');
    } catch (YouTubePublishException $exception) {
        expect($exception->isLimit())->toBeTrue()
            ->and($exception->retryAt->equalTo(app(YouTubeQuota::class)->resetsAt()))->toBeTrue();
    }

    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/comments?'));
});

test('a reply past the reserve fails before anything is sent', function (): void {
    app(YouTubeQuota::class)->exhaust();
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->account->id, 'platform_conversation_id' => 'vid1']);
    $root = InboxMessage::factory()->for($conversation, 'conversation')->create(['platform_message_id' => 'c1', 'platform_message_hash' => PlatformIdHash::hash('c1')]);
    Http::fake();

    expect(fn () => app(YouTubeInboxDriver::class)->reply($this->account, $root, 'Thanks'))
        ->toThrow(fn (YouTubePublishException $exception) => expect($exception->isLimit())->toBeTrue());
    Http::assertNothingSent();
});

test('a reply refused for quota spends the day', function (): void {
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->account->id, 'platform_conversation_id' => 'vid1']);
    $root = InboxMessage::factory()->for($conversation, 'conversation')->create(['platform_message_id' => 'c1', 'platform_message_hash' => PlatformIdHash::hash('c1')]);
    Http::fake(["{$this->api}/comments*" => Http::response(['error' => ['code' => 403, 'message' => 'quota', 'errors' => [['reason' => 'quotaExceeded']]]], 403)]);

    expect(fn () => app(YouTubeInboxDriver::class)->reply($this->account, $root, 'Thanks'))
        ->toThrow(fn (YouTubePublishException $exception) => expect($exception->retryAt->equalTo(app(YouTubeQuota::class)->resetsAt()))->toBeTrue());
    expect(app(YouTubeQuota::class)->used())->toBe((int) config('trypost.inbox.youtube.daily_units'));
});

test('a reply YouTube refuses fails and can be sent again', function (int $status, string $reason): void {
    Queue::fake();
    setInboxNetworksEnabled(true);
    $conversation = InboxConversation::factory()->for($this->account, 'socialAccount')->create(['platform_conversation_id' => 'vid1']);
    $root = InboxMessage::factory()->for($conversation, 'conversation')->create(['social_account_id' => $this->account->id, 'platform_message_id' => 'c1', 'platform_message_hash' => PlatformIdHash::hash('c1')]);
    Http::fake(["{$this->api}/comments*" => Http::response(['error' => ['code' => $status, 'message' => $reason, 'errors' => [['reason' => $reason]]]], $status)]);
    Exceptions::fake();
    $reply = ReplyToInboxMessage::execute($root, $this->account->workspace->owner, 'Thanks');

    (new SendOutboundInboxMessage($reply->id, OutboundMessageKind::Reply))->handle();

    expect($reply->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($reply->fresh()->canRetry())->toBeTrue();
})->with([
    'comments disabled' => [403, 'commentsDisabled'],
    'comment gone' => [404, 'commentNotFound'],
]);
