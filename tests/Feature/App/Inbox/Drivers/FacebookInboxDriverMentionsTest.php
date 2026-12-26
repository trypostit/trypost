<?php

declare(strict_types=1);

use App\Actions\Inbox\UpsertInboxMessage;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingSubject;
use App\Dto\Inbox\ReplyTarget\FacebookReplyTarget;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\SyncOutcome;
use App\Enums\SocialAccount\Status;
use App\Exceptions\PlatformUnavailableException;
use App\Jobs\Inbox\HandleMetaWebhook;
use App\Jobs\Inbox\SubscribeInboxWebhooks;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Services\Inbox\Drivers\FacebookInboxDriver;
use App\Services\Inbox\InboxDrivers;
use App\Services\Inbox\InboxSyncBudget;
use App\Support\Inbox\InboxMediaSlots;
use App\Support\Inbox\PlatformIdHash;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    Queue::fake([SyncInboxAccount::class, SubscribeInboxWebhooks::class]);
    $this->graph = config('trypost.platforms.facebook.graph_api');
    $this->account = SocialAccount::factory()->facebook()->withInboxCommentScopes()->create(['platform_user_id' => 'page-1', 'token_expires_at' => null]);
    $this->driver = app(FacebookInboxDriver::class);
});

/** @param array<string, mixed> $value */
function dispatchFacebookMentionWebhook(array $value): void
{
    HandleMetaWebhook::dispatchSync(['object' => 'page', 'entry' => [['id' => 'page-1', 'time' => 1760600000, 'changes' => [['field' => 'mention', 'value' => [
        'post_id' => 'user-9_post-7',
        'item' => 'post',
        'verb' => 'add',
        'created_time' => 1760600000,
        ...$value,
    ]]]]]]);
}

/** @return array<string, mixed> */
function facebookMentioningPost(array $overrides = []): array
{
    return [
        'id' => 'user-9_post-7',
        'message' => 'Loving @Acme today',
        'from' => ['id' => 'user-9', 'name' => 'Ana Fan', 'picture' => ['data' => ['is_silhouette' => false, 'url' => 'https://lookaside.example/ana.jpg']]],
        'created_time' => inboxTime('10:00')->format('Y-m-d\TH:i:sO'),
        'permalink_url' => 'https://www.facebook.com/user-9/posts/7',
        'full_picture' => 'https://cdn.example/p.jpg',
        ...$overrides,
    ];
}

test('a post mention fetches the mentioning post', function (): void {
    Http::fake(["{$this->graph}/user-9_post-7*" => Http::response(facebookMentioningPost())]);

    dispatchFacebookMentionWebhook([]);

    $conversation = InboxConversation::query()->sole();
    $message = InboxMessage::query()->sole();

    expect($conversation->kind)->toBe(ConversationKind::Mention)
        ->and($conversation->platform_conversation_id)->toBe('user-9_post-7')
        ->and($conversation->participant_name)->toBe('Ana Fan')
        ->and($conversation->subject_text)->toBe('Loving @Acme today')
        ->and($conversation->subject_url)->toBe('https://www.facebook.com/user-9/posts/7')
        ->and($message->platform_message_id)->toBe('user-9_post-7')
        ->and($message->body)->toBe('Loving @Acme today')
        ->and($message->author_name)->toBe('Ana Fan')
        ->and($message->author_platform_id)->toBe('user-9')
        ->and(collect(data_get($message->media_storage, InboxMediaSlots::PENDING_KEY))->values()->all())->toContain('https://lookaside.example/ana.jpg')
        ->and($message->direction)->toBe(MessageDirection::Inbound)
        ->and($message->platform_url)->toBe('https://www.facebook.com/user-9/posts/7')
        ->and($message->reply_target)->toEqual(new FacebookReplyTarget('user-9_post-7'));
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), "{$this->graph}/user-9_post-7")
        && str_contains(urldecode($request->url()), 'permalink_url'));
});

test('a comment mention lands under the mentioning post', function (): void {
    Http::fake([
        "{$this->graph}/user-9_post-7*" => Http::response(facebookMentioningPost(['message' => 'Weekend plans'])),
        "{$this->graph}/post-7_c1*" => Http::response([
            'id' => 'post-7_c1', 'message' => 'Ask @Acme', 'from' => ['id' => 'user-5', 'name' => 'Bia'],
            'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO'), 'permalink_url' => 'https://www.facebook.com/c1', 'parent' => ['id' => 'user-9_post-7'],
        ]),
    ]);

    dispatchFacebookMentionWebhook(['item' => 'comment', 'comment_id' => 'post-7_c1']);

    $conversation = InboxConversation::query()->sole();
    $message = InboxMessage::query()->sole();

    expect($conversation->kind)->toBe(ConversationKind::Mention)
        ->and($conversation->platform_conversation_id)->toBe('user-9_post-7')
        ->and($conversation->subject_text)->toBe('Weekend plans')
        ->and($message->platform_message_id)->toBe('post-7_c1')
        ->and($message->platform_parent_id)->toBeNull()
        ->and($message->body)->toBe('Ask @Acme')
        ->and($message->author_name)->toBe('Bia')
        ->and($message->platform_url)->toBe('https://www.facebook.com/c1')
        ->and($message->reply_target)->toEqual(new FacebookReplyTarget('post-7_c1'));
});

test('a comment mention in a reply keeps its top-level comment', function (): void {
    Http::fake([
        "{$this->graph}/user-9_post-7*" => Http::response(facebookMentioningPost()),
        "{$this->graph}/post-7_c2*" => Http::response([
            'id' => 'post-7_c2', 'message' => '@Acme?', 'from' => ['id' => 'user-5', 'name' => 'Bia'],
            'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO'), 'parent' => ['id' => 'post-7_c1'],
        ]),
    ]);

    dispatchFacebookMentionWebhook(['item' => 'comment', 'comment_id' => 'post-7_c2']);

    expect(InboxMessage::query()->sole()->reply_target)->toEqual(new FacebookReplyTarget('post-7_c1'));
});

test('removing, deleting or hiding a mention removes it', function (string $verb): void {
    Http::fake(["{$this->graph}/user-9_post-7*" => Http::response(facebookMentioningPost())]);
    dispatchFacebookMentionWebhook([]);
    Http::preventStrayRequests();

    dispatchFacebookMentionWebhook(['verb' => $verb]);

    expect(InboxMessage::query()->sole()->removed_at)->not->toBeNull();
})->with(['remove', 'delete', 'hide']);

test('an edited mention updates its body', function (): void {
    Http::fakeSequence("{$this->graph}/user-9_post-7*")
        ->push(facebookMentioningPost())
        ->push(facebookMentioningPost(['message' => 'Still loving @Acme']));

    dispatchFacebookMentionWebhook([]);
    dispatchFacebookMentionWebhook(['verb' => 'edited']);

    expect(InboxMessage::query()->sole()->body)->toBe('Still loving @Acme');
});

test('a mention that cannot be read is dropped', function (): void {
    Http::fake(["{$this->graph}/*" => Http::response(['error' => ['code' => 10, 'message' => 'no permission']], 400)]);

    dispatchFacebookMentionWebhook([]);

    expect(InboxMessage::query()->exists())->toBeFalse();
});

test('a post mention on a profile is found on the tagged posts and stored under their id', function (): void {
    Http::fake([
        "{$this->graph}/page-1/tagged*" => Http::response(['data' => [
            facebookMentioningPost(['id' => 'user-9-real_post-8', 'message' => 'Another post']),
            facebookMentioningPost(['id' => 'user-9-real_post-7', 'tagged_time' => inboxTime('10:00:01')->format('Y-m-d\TH:i:sO')]),
        ]]),
        "{$this->graph}/*" => Http::response(['error' => ['code' => 10, 'message' => 'requires pages_read_engagement or Page Public Content Access']], 400),
    ]);

    dispatchFacebookMentionWebhook(['post_id' => 'app-scoped-9_post-7']);

    $message = InboxMessage::query()->sole();

    expect($message->platform_message_id)->toBe('user-9-real_post-7')
        ->and($message->author_name)->toBe('Ana Fan')
        ->and($message->body)->toBe('Loving @Acme today')
        ->and($message->conversation->platform_conversation_id)->toBe('user-9-real_post-7');
});

test('the webhook and the tagged poll store the same mention once', function (): void {
    Http::fake([
        "{$this->graph}/page-1/tagged*" => Http::response(['data' => [facebookMentioningPost(['id' => 'user-9-real_post-7', 'tagged_time' => now()->subMinute()->toIso8601String()])]]),
        "{$this->graph}/*" => Http::response(['error' => ['code' => 10, 'message' => 'no permission']], 400),
    ]);

    dispatchFacebookMentionWebhook(['post_id' => 'app-scoped-9_post-7']);
    $polled = $this->driver->poll($this->account, ConversationKind::Mention, null, now()->subDays(30)->toImmutable())->messages;
    collect($polled)->each(fn (IncomingMessage $message) => UpsertInboxMessage::execute($this->account, $message));

    expect(InboxMessage::query()->count())->toBe(1);
});

test('a removal under the app-scoped id removes the mention stored under the tagged id', function (): void {
    $conversation = InboxConversation::factory()->for($this->account, 'socialAccount')->create(['kind' => ConversationKind::Mention]);
    $mention = InboxMessage::factory()->for($conversation, 'conversation')->create(['platform_message_id' => 'user-9-real_post-7', 'platform_message_hash' => PlatformIdHash::hash('user-9-real_post-7')]);
    $other = InboxMessage::factory()->for($conversation, 'conversation')->create(['platform_message_id' => 'user-9-real_post-77', 'platform_message_hash' => PlatformIdHash::hash('user-9-real_post-77')]);
    Http::preventStrayRequests();

    dispatchFacebookMentionWebhook(['post_id' => 'app-scoped-9_post-7', 'verb' => 'remove']);

    expect($mention->fresh()->removed_at)->not->toBeNull()
        ->and($other->fresh()->removed_at)->toBeNull();
});

test('a comment mention whose post cannot be read still lands, named by its post', function (): void {
    Http::fake([
        "{$this->graph}/post-7_c1*" => Http::response([
            'id' => 'post-7_c1', 'message' => 'Ask @Acme', 'from' => ['id' => 'user-5', 'name' => 'Bia'],
            'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO'), 'permalink_url' => 'https://www.facebook.com/c1', 'parent' => ['id' => 'user-9-real_post-7'],
        ]),
        "{$this->graph}/page-1/tagged*" => Http::response(['data' => []]),
        "{$this->graph}/*" => Http::response(['error' => ['code' => 10, 'message' => 'no permission']], 400),
    ]);

    dispatchFacebookMentionWebhook(['post_id' => 'app-scoped-9_post-7', 'item' => 'comment', 'comment_id' => 'post-7_c1']);

    $message = InboxMessage::query()->sole();

    expect($message->body)->toBe('Ask @Acme')
        ->and($message->author_name)->toBe('Bia')
        ->and($message->platform_parent_id)->toBeNull()
        ->and($message->conversation->platform_conversation_id)->toBe('app-scoped-9_post-7')
        ->and($message->conversation->subject_url)->toBe('https://www.facebook.com/c1');
});

test('a mention on the page own post is left to the feed comments', function (): void {
    Http::fake([
        "{$this->graph}/page-1_post-1*" => Http::response(facebookMentioningPost(['id' => 'page-1_post-1'])),
        "{$this->graph}/post-1_c1*" => Http::response(['id' => 'post-1_c1', 'message' => '@Acme', 'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO')]),
    ]);

    dispatchFacebookMentionWebhook(['post_id' => 'page-1_post-1', 'item' => 'comment', 'comment_id' => 'post-1_c1']);

    expect(InboxMessage::query()->exists())->toBeFalse();
    Http::assertNothingSent();
});

test('a mention webhook makes no request while the inbox is disabled', function (): void {
    setInboxNetworksEnabled(false);
    Http::preventStrayRequests();

    dispatchFacebookMentionWebhook([]);

    expect(InboxMessage::query()->exists())->toBeFalse();
});

test('a page webhook with a mention field is relevant to the inbox', function (): void {
    expect(HandleMetaWebhook::isRelevant(['object' => 'page', 'entry' => [['id' => 'page-1', 'changes' => [['field' => 'mention', 'value' => ['post_id' => 'x']]]]]]))->toBeTrue();
});

test('the poll reads tagged posts inside the window', function (): void {
    $this->freezeTime();
    Http::fake(["{$this->graph}/page-1/tagged*" => Http::response(['data' => [
        facebookMentioningPost(['tagged_time' => now()->subDay()->toIso8601String()]),
        facebookMentioningPost(['id' => 'user-3_post-2', 'tagged_time' => now()->subDays(40)->toIso8601String()]),
    ], 'paging' => ['next' => 'https://next', 'cursors' => ['after' => 'p2']]])]);

    $result = $this->driver->poll($this->account, ConversationKind::Mention, null, now()->subDays(30)->toImmutable());

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['user-9_post-7'])
        ->and($result->messages[0]->kind)->toBe(ConversationKind::Mention)
        ->and($result->messages[0]->subject->text)->toBe('Loving @Acme today')
        ->and($result->messages[0]->platformCreatedAt->toIso8601String())->toBe(now()->subDay()->toIso8601String())
        ->and($result->outcome)->not->toBe(SyncOutcome::StoppedAtBudget)
        ->and($result->cursor)->toBe(inboxWatermarkCursor(now()->subDay()));
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), "{$this->graph}/page-1/tagged")
        && str_contains((string) data_get($request->data(), 'fields'), 'tagged_time'));
});

test('the poll follows pages until the window ends and skips the page own posts', function (): void {
    $this->freezeTime();
    Http::fakeSequence("{$this->graph}/page-1/tagged*")
        ->push(['data' => [
            facebookMentioningPost(['tagged_time' => now()->subHour()->toIso8601String()]),
            facebookMentioningPost(['id' => 'page-1_post-9', 'tagged_time' => now()->subHours(2)->toIso8601String()]),
        ], 'paging' => ['next' => 'https://next', 'cursors' => ['after' => 'p2']]])
        ->push(['data' => [facebookMentioningPost(['id' => 'user-3_post-2', 'tagged_time' => now()->subHours(3)->toIso8601String()])]]);

    $result = $this->driver->poll($this->account, ConversationKind::Mention, null, now()->subDays(30)->toImmutable());

    expect(collect($result->messages)->pluck('platformMessageId')->all())->toBe(['user-9_post-7', 'user-3_post-2']);
    Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'after') === 'p2');
});

test('the poll reads at most ten pages', function (): void {
    $this->freezeTime();
    Http::fake(["{$this->graph}/page-1/tagged*" => Http::response(['data' => [
        facebookMentioningPost(['tagged_time' => now()->subHour()->toIso8601String()]),
    ], 'paging' => ['next' => 'https://next', 'cursors' => ['after' => 'more']]])]);

    $result = $this->driver->poll($this->account, ConversationKind::Mention, null, now()->subDays(30)->toImmutable());

    Http::assertSentCount(10);
    expect($result->outcome)->toBe(SyncOutcome::StoppedAtBudget);
});

test('a spent poll budget resumes the tagged pages', function (): void {
    $this->freezeTime();
    app()->instance(InboxSyncBudget::class, new InboxSyncBudget(CarbonImmutable::now()->subSecond()));
    Http::fake(["{$this->graph}/page-1/tagged*" => Http::response(['data' => [
        facebookMentioningPost(['tagged_time' => now()->subHour()->toIso8601String()]),
    ], 'paging' => ['next' => 'https://next', 'cursors' => ['after' => 'p2']]])]);

    $result = $this->driver->poll($this->account, ConversationKind::Mention, null, now()->subDays(30)->toImmutable());

    expect($result->outcome)->toBe(SyncOutcome::StoppedAtBudget)
        ->and(json_decode((string) $result->cursor, true))->toMatchArray(['after' => 'p2']);
    Http::assertSentCount(1);

    $this->driver->poll($this->account, ConversationKind::Mention, $result->cursor, now()->subDays(30)->toImmutable());

    Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'after') === 'p2');
});

test('replying to a post mention comments on the post', function (): void {
    Http::fake([
        "{$this->graph}/user-9_post-7/comments" => Http::response(['id' => 'post-7_c9']),
        "{$this->graph}/user-9_post-7*" => Http::response(facebookMentioningPost()),
    ]);
    dispatchFacebookMentionWebhook([]);

    $sent = $this->driver->reply($this->account, InboxMessage::query()->sole(), 'Thanks!');

    expect($sent->platformMessageId)->toBe('post-7_c9');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === "{$this->graph}/user-9_post-7/comments"
        && $request['message'] === 'Thanks!');
});

test('replying to a comment mention answers its top-level comment', function (array $parent, string $target): void {
    Http::fake([
        "{$this->graph}/{$target}/comments" => Http::response(['id' => 'reply-1']),
        "{$this->graph}/user-9_post-7*" => Http::response(facebookMentioningPost()),
        "{$this->graph}/post-7_c2*" => Http::response(['id' => 'post-7_c2', 'message' => '@Acme?', 'created_time' => inboxTime('11:00')->format('Y-m-d\TH:i:sO'), 'parent' => $parent]),
    ]);
    dispatchFacebookMentionWebhook(['item' => 'comment', 'comment_id' => 'post-7_c2']);

    expect($this->driver->reply($this->account, InboxMessage::query()->sole(), 'Hi!')->platformMessageId)->toBe('reply-1');
    Http::assertSent(fn (Request $request): bool => $request->url() === "{$this->graph}/{$target}/comments" && $request['message'] === 'Hi!');
})->with([
    'top-level comment' => [['id' => 'user-9_post-7'], 'post-7_c2'],
    'reply' => [['id' => 'post-7_c1'], 'post-7_c1'],
]);

test('a reply under a stored mention answers the mention', function (): void {
    Http::fake([
        "{$this->graph}/user-9_post-7/comments" => Http::response(['id' => 'reply-2']),
        "{$this->graph}/user-9_post-7*" => Http::response(facebookMentioningPost()),
    ]);
    dispatchFacebookMentionWebhook([]);
    $mention = InboxMessage::query()->sole();
    $child = UpsertInboxMessage::execute($this->account, new IncomingMessage(
        kind: ConversationKind::Comment,
        subject: IncomingSubject::named('user-9_post-7'),
        platformMessageId: 'post-7_c5',
        platformParentId: 'user-9_post-7',
        direction: MessageDirection::Inbound,
        authorPlatformId: 'user-9',
        authorName: 'Ana Fan',
        authorUsername: null,
        authorAvatarUrl: null,
        body: 'Reply',
        media: [],
        platformUrl: null,
        platformCreatedAt: CarbonImmutable::now(),
    ));
    $this->driver->reply($this->account, $child, 'Sure');

    expect($child->inbox_conversation_id)->toBe($mention->inbox_conversation_id);
    Http::assertSent(fn (Request $request): bool => $request->url() === "{$this->graph}/user-9_post-7/comments");
});

test('subscribing adds the mention field', function (): void {
    Http::fake(["{$this->graph}/page-1/subscribed_apps*" => Http::response(['success' => true])]);

    $this->driver->subscribeWebhooks($this->account);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request['subscribed_fields'] === 'feed,mention');
});

test('facebook is a mention network', function (): void {
    expect($this->driver->conversationKinds())->toContain(ConversationKind::Mention)
        ->and(app(InboxDrivers::class)->readsKind($this->account->platform, ConversationKind::Mention))->toBeTrue();
});

test('a mention whose post read is rate limited or down retries the delivery and stores nothing', function (array $body, int $status): void {
    Sleep::fake();
    Http::fake(["{$this->graph}/user-9_post-7*" => Http::response($body, $status)]);

    expect(fn () => dispatchFacebookMentionWebhook([]))->toThrow(PlatformUnavailableException::class)
        ->and(InboxMessage::query()->exists())->toBeFalse()
        ->and($this->account->fresh()->status)->toBe(Status::Connected);
})->with([
    'rate limit' => [['error' => ['code' => 4, 'message' => 'Application request limit reached']], 400],
    'page business use case limit' => [['error' => ['code' => 80001, 'message' => 'Too many calls']], 400],
    'server error' => [['error' => ['code' => 2, 'message' => 'Service temporarily unavailable']], 503],
]);

test('a mention whose post read refuses the token marks the channel expired and stores nothing', function (): void {
    Http::fake(["{$this->graph}/user-9_post-7*" => Http::response(['error' => ['code' => 190, 'message' => 'Error validating access token']], 400)]);

    dispatchFacebookMentionWebhook([]);

    expect(InboxMessage::query()->exists())->toBeFalse()
        ->and($this->account->fresh()->status)->toBe(Status::TokenExpired);
});
