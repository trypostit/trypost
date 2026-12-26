<?php

declare(strict_types=1);

use App\Actions\Inbox\UpsertInboxMessage;
use App\Actions\Inbox\UpsertInboxMessages;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingSubject;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\SyncOutcome;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Social\FacebookPublishException;
use App\Jobs\Inbox\SubscribeInboxWebhooks;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Inbox\Drivers\FacebookInboxDriver;
use App\Services\Inbox\InboxDrivers;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake([SyncInboxAccount::class, SubscribeInboxWebhooks::class]);
    $this->graph = config('trypost.platforms.facebook.graph_api');
    $this->account = SocialAccount::factory()->facebook()->withInboxCommentScopes()->create(['platform_user_id' => 'page-1', 'token_expires_at' => null]);
    $this->driver = app(FacebookInboxDriver::class);
    $this->post = Post::factory()->forAccount($this->account)->published()->create(['platform_post_id' => 'page-1_post-1']);
});

/** @return array<string, mixed> */
function facebookFeedValue(array $overrides = []): array
{
    $value = data_get(json_decode((string) file_get_contents(base_path('tests/fixtures/inbox/facebook-feed-comment.json')), true), 'entry.0.changes.0.value');

    return array_replace_recursive($value, $overrides);
}

function facebookComment(string $id, ?string $parent = null): IncomingMessage
{
    return new IncomingMessage(
        kind: ConversationKind::Comment,
        subject: IncomingSubject::channelPost('page-1_post-1', 'Our news', [], 'https://www.facebook.com/page-1/posts/1', null, 'page-1_post-1'),
        platformMessageId: $id,
        platformParentId: $parent,
        direction: MessageDirection::Inbound,
        authorPlatformId: 'user-9',
        authorName: 'Ana Fan',
        authorUsername: null,
        authorAvatarUrl: null,
        body: 'Great news',
        media: [],
        platformUrl: null,
        platformCreatedAt: CarbonImmutable::parse($parent ? inboxTime('11:00', -1) : inboxTime('10:00', -1)),
    );
}

test('facebook pages use the facebook driver', function (): void {
    expect(app(InboxDrivers::class)->forPlatform(Platform::Facebook))->toBeInstanceOf(FacebookInboxDriver::class);
});

test('poll reads every level of comments on recent posts', function (): void {
    Http::fake([
        "{$this->graph}/page-1/published_posts*" => Http::response(['data' => [[
            'id' => 'page-1_post-1',
            'message' => 'Our news',
            'created_time' => now()->subDays(2)->toIso8601String(),
            'permalink_url' => 'https://www.facebook.com/page-1/posts/1',
        ]]]),
        "{$this->graph}/page-1_post-1/comments*" => Http::response(['data' => [
            ['id' => 'c1', 'message' => 'Hello', 'from' => ['id' => 'user-9', 'name' => 'Ana Fan', 'picture' => ['data' => ['is_silhouette' => false, 'url' => 'https://lookaside.example/ana.jpg']]], 'created_time' => now()->subDay()->toIso8601String(), 'permalink_url' => 'https://www.facebook.com/c1'],
            ['id' => 'c2', 'message' => 'Thanks', 'from' => ['id' => 'page-1', 'name' => 'Acme', 'picture' => ['data' => ['is_silhouette' => true, 'url' => 'https://lookaside.example/default.jpg']]], 'created_time' => now()->subHours(20)->toIso8601String(), 'parent' => ['id' => 'c1']],
            ['id' => 'c3', 'message' => 'Spam', 'from' => ['id' => 'user-8', 'name' => 'Bot'], 'created_time' => now()->subHours(19)->toIso8601String(), 'is_hidden' => true],
        ]]),
    ]);

    $messages = collect($this->driver->poll($this->account, ConversationKind::Comment, null, now()->subDays(30)->toImmutable())->messages);

    expect($messages->pluck('platformMessageId')->all())->toBe(['c1', 'c2', 'c3'])
        ->and($messages->firstWhere('platformMessageId', 'c1')->platformParentId)->toBeNull()
        ->and($messages->firstWhere('platformMessageId', 'c1')->authorName)->toBe('Ana Fan')
        ->and($messages->firstWhere('platformMessageId', 'c1')->platformUrl)->toBe('https://www.facebook.com/c1')
        ->and($messages->firstWhere('platformMessageId', 'c1')->authorAvatarUrl)->toBe('https://lookaside.example/ana.jpg')
        ->and($messages->firstWhere('platformMessageId', 'c2')->authorAvatarUrl)->toBeNull()
        ->and($messages->firstWhere('platformMessageId', 'c2')->platformParentId)->toBe('c1')
        ->and($messages->firstWhere('platformMessageId', 'c2')->direction)->toBe(MessageDirection::Outbound)
        ->and($messages->firstWhere('platformMessageId', 'c3')->removed)->toBeFalse()
        ->and($messages->firstWhere('platformMessageId', 'c3')->hidden)->toBeTrue()
        ->and($messages->firstWhere('platformMessageId', 'c1')->hidden)->toBeNull()
        ->and($messages->first()->subject->text)->toBe('Our news');

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), "{$this->graph}/page-1_post-1/comments")
        && data_get($request->data(), 'filter') === 'stream'
        && (int) data_get($request->data(), 'limit') === 50);
});

test('a busy post pages its comments newest first and stops at the page cap', function (): void {
    $page = 0;
    Http::fake([
        "{$this->graph}/page-1/published_posts*" => Http::response(['data' => [[
            'id' => 'page-1_post-1', 'message' => 'Our news', 'created_time' => now()->subDays(2)->toIso8601String(),
        ]]]),
        "{$this->graph}/page-1_post-1/comments*" => function () use (&$page) {
            $page++;

            return Http::response([
                'data' => [['id' => "c{$page}", 'message' => 'Hi', 'from' => ['id' => 'user-9', 'name' => 'Ana Fan'], 'created_time' => now()->subMinutes($page)->toIso8601String()]],
                'paging' => ['cursors' => ['after' => "after-{$page}"], 'next' => "https://graph.example/next-{$page}"],
            ]);
        },
    ]);

    $messages = $this->driver->poll($this->account, ConversationKind::Comment, null, now()->subDays(30)->toImmutable())->messages;

    expect($messages)->toHaveCount(10)
        ->and($messages[0]->platformMessageId)->toBe('c1');
    Http::assertSentCount(11);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), "{$this->graph}/page-1_post-1/comments")
        && data_get($request->data(), 'order') === 'reverse_chronological'
        && data_get($request->data(), 'after') === 'after-9');
});

test('a top-level webhook comment has no parent and only names its post', function (): void {
    Http::fake();

    $events = $this->driver->webhookEvents($this->account, facebookFeedValue());

    expect($events->messages)->toHaveCount(1)
        ->and($events->messages[0]->platformMessageId)->toBe('post-1_c1')
        ->and($events->messages[0]->platformParentId)->toBeNull()
        ->and($events->messages[0]->direction)->toBe(MessageDirection::Inbound)
        ->and($events->messages[0]->authorName)->toBe('Ana Fan')
        ->and($events->messages[0]->body)->toBe('Great news')
        ->and($events->messages[0]->platformCreatedAt->getTimestamp())->toBe(1760600000)
        ->and($events->messages[0]->subject->platformId)->toBe('page-1_post-1')
        ->and($events->messages[0]->subject->remoteId)->toBe('page-1_post-1')
        ->and($events->messages[0]->subject->text)->toBeNull();
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'page-1_post-1'));
});

test('a webhook reply keeps its parent', function (): void {
    Http::fake();

    $events = $this->driver->webhookEvents($this->account, facebookFeedValue(['comment_id' => 'post-1_c2', 'parent_id' => 'post-1_c1']));

    expect($events->messages[0]->platformParentId)->toBe('post-1_c1');
});

test('a remove or delete webhook removes the comment', function (string $verb): void {
    Http::preventStrayRequests();

    $events = $this->driver->webhookEvents($this->account, facebookFeedValue(['verb' => $verb]));

    expect($events->removedIds)->toBe(['post-1_c1'])
        ->and($events->messages)->toBe([]);
})->with(['remove', 'delete']);

test('hide and unhide only move the hidden state, never the message', function (string $verb, array $hidden, array $shown): void {
    Http::preventStrayRequests();

    $events = $this->driver->webhookEvents($this->account, facebookFeedValue(['verb' => $verb, 'from' => ['id' => 'page-1', 'name' => 'Acme']]));

    expect($events->hiddenIds)->toBe($hidden)
        ->and($events->shownIds)->toBe($shown)
        ->and($events->messages)->toBe([])
        ->and($events->removedIds)->toBe([]);
})->with([
    'hide' => ['hide', ['post-1_c1'], []],
    'unhide' => ['unhide', [], ['post-1_c1']],
]);

test('likes are ignored', function (): void {
    Http::preventStrayRequests();

    $events = $this->driver->webhookEvents($this->account, facebookFeedValue(['item' => 'like']));

    expect($events->messages)->toBe([])
        ->and($events->removedIds)->toBe([])
        ->and($events->hiddenIds)->toBe([]);
});

test('comments by the page are outbound', function (): void {
    Http::fake();

    $events = $this->driver->webhookEvents($this->account, facebookFeedValue(['from' => ['id' => 'page-1', 'name' => 'Acme']]));

    expect($events->messages[0]->direction)->toBe(MessageDirection::Outbound);
});

test('a webhook comment reads only its author picture, once per author', function (): void {
    UpsertInboxMessage::execute($this->account, facebookComment('post-1_c0'));
    Http::preventStrayRequests();
    Http::fake(["{$this->graph}/post-1_c1*" => Http::response(['from' => ['id' => 'user-9', 'picture' => ['data' => ['is_silhouette' => false, 'url' => 'https://lookaside.example/ana.jpg']]], 'id' => 'post-1_c1'])]);

    $first = $this->driver->webhookEvents($this->account, facebookFeedValue())->messages;
    $second = $this->driver->webhookEvents($this->account, facebookFeedValue(['comment_id' => 'post-1_c1', 'verb' => 'edited']))->messages;

    expect($first[0]->authorAvatarUrl)->toBe('https://lookaside.example/ana.jpg')
        ->and($second[0]->authorAvatarUrl)->toBe('https://lookaside.example/ana.jpg');
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'from{picture.type(large)}'));
});

test('a webhook comment whose author picture cannot be read still lands', function (): void {
    Http::fake(["{$this->graph}/*" => Http::response(['error' => ['code' => 100, 'error_subcode' => 33, 'message' => 'Unsupported get request']], 400)]);

    $messages = $this->driver->webhookEvents($this->account, facebookFeedValue())->messages;

    expect($messages)->toHaveCount(1)
        ->and($messages[0]->authorName)->toBe('Ana Fan')
        ->and($messages[0]->authorAvatarUrl)->toBeNull();
});

test('a reply goes to the top-level comment', function (): void {
    UpsertInboxMessage::execute($this->account, facebookComment('post-1_c1'));
    $child = UpsertInboxMessage::execute($this->account, facebookComment('post-1_c2', 'post-1_c1'));
    Http::fake(["{$this->graph}/post-1_c1/comments" => Http::response(['id' => 'post-1_c3'])]);

    $sent = $this->driver->reply($this->account, $child, 'thanks');

    Http::assertSent(fn (Request $request): bool => $request->url() === "{$this->graph}/post-1_c1/comments" && $request['message'] === 'thanks');
    expect($sent->platformMessageId)->toBe('post-1_c3');
});

test('subscribing installs the app on the page for feed and mentions', function (): void {
    enableInboxOnlyFor(Platform::Facebook, InboxTab::Comments, InboxTab::Mentions);
    Http::fake(["{$this->graph}/page-1/subscribed_apps*" => Http::response(['success' => true])]);

    expect($this->driver->subscribeWebhooks($this->account))->toBeTrue();

    Http::assertSent(fn (Request $request): bool => $request->url() === "{$this->graph}/page-1/subscribed_apps"
        && $request['subscribed_fields'] === 'feed,mention'
        && $request['access_token'] === $this->account->access_token);
});

test('a refused page subscription throws', function (): void {
    Http::fake(["{$this->graph}/page-1/subscribed_apps*" => Http::response(['success' => false])]);

    $this->driver->subscribeWebhooks($this->account);
})->throws(FacebookPublishException::class);

test('an edited comment webhook updates the stored body', function (): void {
    Http::fake();
    UpsertInboxMessages::execute($this->account, $this->driver->webhookEvents($this->account, facebookFeedValue())->messages);

    UpsertInboxMessages::execute($this->account, $this->driver->webhookEvents($this->account, facebookFeedValue(['verb' => 'edited', 'message' => 'Great news, edited']))->messages);

    expect(InboxMessage::query()->count())->toBe(1)
        ->and(InboxMessage::query()->value('body'))->toBe('Great news, edited');
});

test('a facebook reply prefills no mention and takes the account\'s content limit', function (): void {
    expect($this->driver->prefillsMention())->toBeFalse()
        ->and($this->driver->replyLimit($this->account)->max)->toBe($this->account->maxContentLength());
});

test('a reply keeps the publishing timeout rather than the inbox one', function (): void {
    config()->set('trypost.inbox.http_timeout_seconds', 7);
    $timeouts = collect();
    Http::fake(function (Request $request, array $options) use ($timeouts) {
        $timeouts->push(data_get($options, 'timeout'));

        return Http::response(['id' => 'reply-1']);
    });
    $parent = InboxMessage::factory()->for(InboxConversation::factory()->create(['social_account_id' => $this->account->id, 'workspace_id' => $this->account->workspace_id]), 'conversation')->create(['platform_message_id' => 'comment-1']);

    $this->driver->reply($this->account, $parent, 'Thanks!');

    expect($timeouts->all())->toBe([120]);
});

test('poll follows the publications pages and reads at most the 100 newest posts', function (): void {
    $page = 0;
    Http::fake([
        "{$this->graph}/page-1/published_posts*" => function () use (&$page) {
            $page++;

            return Http::response([
                'data' => collect(range(1, 60))->map(fn (int $index): array => [
                    'id' => "page-1_p{$page}-{$index}",
                    'created_time' => now()->subMinutes(($page * 100) + $index)->toIso8601String(),
                ])->all(),
                'paging' => ['cursors' => ['after' => "posts-{$page}"], 'next' => "https://graph.example/posts-{$page}"],
            ]);
        },
        "{$this->graph}/*/comments*" => Http::response(['data' => []]),
    ]);

    $this->driver->poll($this->account, ConversationKind::Comment, null, now()->subDays(30)->toImmutable());

    $commentReads = Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/comments'));
    expect($page)->toBe(2)
        ->and($commentReads)->toHaveCount(100)
        ->and($commentReads->first()[0]->url())->toContain('page-1_p1-1/comments')
        ->and($commentReads->last()[0]->url())->toContain('page-1_p2-40/comments');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'published_posts') && data_get($request->data(), 'after') === 'posts-1');
});

test('a feed change that is not a comment event is ignored', function (array $overrides): void {
    Http::preventStrayRequests();

    $events = $this->driver->webhookEvents($this->account, array_replace(facebookFeedValue(), $overrides));

    expect($events->messages)->toBe([])
        ->and($events->removedIds)->toBe([])
        ->and($events->hiddenIds)->toBe([])
        ->and($events->shownIds)->toBe([]);
})->with([
    'no comment id' => [['comment_id' => null]],
    'a status update' => [['item' => 'status', 'verb' => 'edited']],
    'an unknown verb' => [['verb' => 'block']],
]);

test('a webhook comment keeps the time Meta sent, as a number or a date, and takes now without one', function (mixed $createdTime, CarbonImmutable $expected): void {
    Http::fake(["{$this->graph}/user-9*" => Http::response(['picture' => ['data' => ['is_silhouette' => true]]])]);
    $this->travelTo(inboxTime('12:00'));

    $message = $this->driver->webhookEvents($this->account, array_replace(facebookFeedValue(), ['created_time' => $createdTime]))->messages[0];

    expect($message->platformCreatedAt->equalTo($expected))->toBeTrue();
})->with([
    'unix seconds' => fn (): array => [inboxTime('10:00')->getTimestamp(), inboxTime('10:00')],
    'an iso date' => fn (): array => [inboxTime('09:30')->toIso8601String(), inboxTime('09:30')],
    'missing' => fn (): array => [null, inboxTime('12:00')],
]);

test('subscribing without the mentions tab installs the app for the feed only', function (): void {
    enableInboxOnlyFor(Platform::Facebook, InboxTab::Comments);
    Http::fake(["{$this->graph}/page-1/subscribed_apps*" => Http::response(['success' => true])]);

    $this->driver->subscribeWebhooks($this->account);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request['subscribed_fields'] === 'feed');
});

test('a post graph no longer shows is skipped while the page itself still reads', function (): void {
    Http::fake([
        "{$this->graph}/page-1/published_posts*" => Http::response(['data' => [
            ['id' => 'page-1_gone', 'message' => 'Deleted', 'created_time' => now()->subDays(2)->toIso8601String()],
            ['id' => 'page-1_post-1', 'message' => 'Our news', 'created_time' => now()->subDays(3)->toIso8601String()],
        ]]),
        "{$this->graph}/page-1_gone/comments*" => Http::response(['error' => ['code' => 100, 'error_subcode' => 33, 'message' => 'Object does not exist']], 400),
        "{$this->graph}/page-1_post-1/comments*" => Http::response(['data' => [
            ['id' => 'c1', 'message' => 'Hello', 'from' => ['id' => 'user-9', 'name' => 'Ana Fan'], 'created_time' => now()->subDay()->toIso8601String()],
        ]]),
        "{$this->graph}/me*" => Http::response(['id' => 'page-1']),
    ]);

    $read = $this->driver->poll($this->account, ConversationKind::Comment, null, now()->subDays(30)->toImmutable());

    expect(collect($read->messages)->pluck('platformMessageId')->all())->toBe(['c1'])
        ->and($read->outcome)->not->toBe(SyncOutcome::StoppedAtBudget);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), "{$this->graph}/me"));
});

test('a post refused as missing fails the poll when the page itself no longer reads', function (): void {
    Http::fake([
        "{$this->graph}/page-1/published_posts*" => Http::response(['data' => [
            ['id' => 'page-1_post-1', 'message' => 'Our news', 'created_time' => now()->subDays(2)->toIso8601String()],
        ]]),
        "{$this->graph}/page-1_post-1/comments*" => Http::response(['error' => ['code' => 100, 'error_subcode' => 33, 'message' => 'Object does not exist']], 400),
        "{$this->graph}/me*" => Http::response(['error' => ['code' => 100, 'error_subcode' => 33, 'message' => 'Object does not exist']], 400),
    ]);

    expect(fn () => $this->driver->poll($this->account, ConversationKind::Comment, null, now()->subDays(30)->toImmutable()))
        ->toThrow(FacebookPublishException::class);
});
