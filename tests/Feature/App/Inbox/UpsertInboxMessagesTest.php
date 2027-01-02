<?php

declare(strict_types=1);

use App\Actions\Inbox\UpsertInboxMessages;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingSubject;
use App\Events\InboxUpdated;
use App\Jobs\Inbox\ImportInboxPost;
use App\Models\InboxMessage;
use App\Models\InboxPendingMessage;
use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->account = SocialAccount::factory()->bluesky()->create(['platform_user_id' => 'did:plc:me']);
    Post::factory()->forAccount($this->account)->published()->create(['platform_post_id' => 'root1']);
});

test('a batch broadcasts once per touched conversation, in time order', function (): void {
    $account = $this->account;
    Event::fake([InboxUpdated::class]);

    UpsertInboxMessages::execute($account, [
        incomingComment('c2', 'c1', at: inboxTime('11:00')),
        incomingComment('c1', at: inboxTime('10:00')),
    ]);

    expect(InboxMessage::query()->where('platform_message_id', 'c2')->value('parent_id'))
        ->toBe(InboxMessage::query()->where('platform_message_id', 'c1')->value('id'));
    Event::assertDispatchedTimes(InboxUpdated::class, 1);
});

test('a batch recounts each conversation it touched once, not once per message', function (): void {
    $comments = collect(range(1, 5))->map(fn (int $minute): IncomingMessage => incomingComment("c{$minute}", at: inboxTime('10:00')->addMinutes($minute)))->all();
    $recounts = collect();
    DB::listen(function (QueryExecuted $query) use ($recounts): void {
        if (Str::contains(Str::lower($query->sql), 'max(') && Str::contains($query->sql, 'platform_created_at')) {
            $recounts->push($query->sql);
        }
    });

    UpsertInboxMessages::execute($this->account, $comments);

    $conversation = InboxMessage::query()->where('platform_message_id', 'c1')->sole()->conversation;
    expect($recounts)->toHaveCount(2)
        ->and($conversation->open_count)->toBe(5)
        ->and($conversation->message_count)->toBe(5)
        ->and($conversation->last_message_at->equalTo(inboxTime('10:05')))->toBeTrue();
});

test('a batch that fails on one message still recounts the conversations of the messages it stored', function (): void {
    InboxMessage::creating(function (InboxMessage $message): void {
        if ($message->platform_message_id === 'c2') {
            throw new RuntimeException('Storing failed.');
        }
    });

    expect(fn () => UpsertInboxMessages::execute($this->account, [
        incomingComment('c1', at: inboxTime('10:01')),
        incomingComment('c2', at: inboxTime('10:02')),
    ]))->toThrow(RuntimeException::class, 'Storing failed.');

    $conversation = InboxMessage::query()->where('platform_message_id', 'c1')->sole()->conversation;
    expect($conversation->open_count)->toBe(1)
        ->and($conversation->message_count)->toBe(1)
        ->and($conversation->last_message_at->equalTo(inboxTime('10:01')))->toBeTrue();
});

test('replaying the same batch broadcasts nothing', function (): void {
    $account = $this->account;
    UpsertInboxMessages::execute($account, [incomingComment('c1')]);
    Event::fake([InboxUpdated::class]);

    expect(UpsertInboxMessages::upsert($account, [incomingComment('c1')]))->toBeEmpty();
    UpsertInboxMessages::execute($account, [incomingComment('c1')]);

    Event::assertNotDispatched(InboxUpdated::class);
});

test('an empty batch touches nothing', function (): void {
    $account = SocialAccount::factory()->bluesky()->create();
    Event::fake([InboxUpdated::class]);

    expect(UpsertInboxMessages::upsert($account, []))->toBeEmpty();
    UpsertInboxMessages::execute($account, []);

    Event::assertNotDispatched(InboxUpdated::class);
});

test('a message read without an id is skipped instead of merged into another', function (): void {
    $account = $this->account;

    UpsertInboxMessages::execute($account, [incomingComment(''), incomingComment(''), incomingComment('c1')]);

    expect(InboxMessage::query()->pluck('platform_message_id')->all())->toBe(['c1']);
});

test('a reply whose own subject has no post joins its parent stored under a post instead of waiting', function (): void {
    Queue::fake([ImportInboxPost::class]);
    UpsertInboxMessages::execute($this->account, [incomingComment('c1')]);
    $reply = new IncomingMessage(...[
        ...get_object_vars(incomingComment('c2', 'c1', at: inboxTime('11:00'))),
        'subject' => IncomingSubject::channelPost('at://did:plc:fan/app.bsky.feed.post/c1', null, [], null, null, 'c1'),
    ]);

    UpsertInboxMessages::execute($this->account, [$reply]);

    $parent = InboxMessage::query()->where('platform_message_id', 'c1')->sole();

    expect(InboxMessage::query()->where('platform_message_id', 'c2')->sole()->inbox_conversation_id)->toBe($parent->inbox_conversation_id)
        ->and(InboxPendingMessage::query()->count())->toBe(0);
    Queue::assertNotPushed(ImportInboxPost::class);
});

test('a later delivery without the text, the link or the author keeps what is stored', function (): void {
    UpsertInboxMessages::execute($this->account, [new IncomingMessage(...[
        ...get_object_vars(incomingComment('c1')),
        'platformUrl' => 'https://bsky.app/profile/fan/post/c1',
        'observedAt' => inboxTime('10:00'),
    ])]);

    UpsertInboxMessages::execute($this->account, [new IncomingMessage(...[
        ...get_object_vars(incomingComment('c1')),
        'body' => '',
        'authorPlatformId' => null,
        'authorName' => null,
        'authorUsername' => null,
        'observedAt' => inboxTime('11:00'),
    ])]);

    $message = InboxMessage::query()->sole();

    expect($message->body)->toBe('Nice post')
        ->and($message->platform_url)->toBe('https://bsky.app/profile/fan/post/c1')
        ->and($message->author_platform_id)->toBe('did:plc:fan')
        ->and($message->author_name)->toBe('Fan')
        ->and($message->author_username)->toBe('fan.bsky.social');
});

test('a comment read again with another time keeps the time it was first stored with', function (): void {
    UpsertInboxMessages::execute($this->account, [incomingComment('c1', at: inboxTime('10:00'))]);
    UpsertInboxMessages::execute($this->account, [incomingComment('c1', at: inboxTime('12:00'))]);

    expect(InboxMessage::query()->sole()->platform_created_at->equalTo(inboxTime('10:00')))->toBeTrue();
});
