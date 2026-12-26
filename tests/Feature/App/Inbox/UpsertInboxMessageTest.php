<?php

declare(strict_types=1);

use App\Actions\Inbox\ReactToInboxMessages;
use App\Actions\Inbox\UpsertInboxMessage;
use App\Actions\Inbox\UpsertInboxMessages;
use App\Dto\Inbox\InboxReaction;
use App\Dto\Inbox\IncomingMedia;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\IncomingParticipant;
use App\Dto\Inbox\IncomingSubject;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Events\InboxUpdated;
use App\Models\AnalyticsPublication;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Inbox\InboxMediaSlots;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    Event::fake([InboxUpdated::class]);
    $this->account = SocialAccount::factory()->bluesky()->create(['platform_user_id' => 'did:plc:me']);
    $this->root = 'at://did:plc:me/app.bsky.feed.post/root1';
    $this->post = Post::factory()->forAccount($this->account)->published()->create(['platform_post_id' => 'root1']);
});

test('a first comment creates the conversation and counts it open', function (): void {
    $message = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c1'));

    $conversation = $message->conversation;
    expect($conversation->kind)->toBe(ConversationKind::Comment)
        ->and($conversation->workspace_id)->toBe($this->account->workspace_id)
        ->and($conversation->post_id)->toBe($this->post->id)
        ->and($conversation->subject_text)->toBeNull()
        ->and($conversation->subject_url)->toBeNull()
        ->and($conversation->open_count)->toBe(1)
        ->and($conversation->message_count)->toBe(1)
        ->and($message->root_id)->toBeNull();
    Event::assertDispatched(InboxUpdated::class);
});

test('upserting the same message twice keeps one row and the same counters', function (): void {
    UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c1'));
    UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c1'));

    expect(InboxMessage::query()->count())->toBe(1)
        ->and(InboxConversation::query()->sole()->open_count)->toBe(1);
});

test('a reply nests under its parent and keeps the root', function (): void {
    $comment = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c1'));
    $reply = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c2', 'at://fan/c1', at: inboxTime('10:05')));
    $deeper = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c3', 'at://fan/c2', at: inboxTime('10:06')));

    expect($reply->parent_id)->toBe($comment->id)
        ->and($reply->root_id)->toBe($comment->id)
        ->and($deeper->root_id)->toBe($comment->id);
});

test('an orphan reply is re-linked when its parent arrives', function (): void {
    $reply = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c2', 'at://fan/c1', at: inboxTime('10:05')));
    $comment = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c1'));

    expect($reply->fresh()->parent_id)->toBe($comment->id)
        ->and($reply->fresh()->root_id)->toBe($comment->id);
});

test('an outbound reply answers every earlier inbound message of its tree only', function (): void {
    $comment = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c1'));
    $later = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c9', 'at://fan/c1', at: inboxTime('12:00')));
    $other = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/x1'));

    UpsertInboxMessage::execute($this->account, incomingComment('at://me/r1', 'at://fan/c1', MessageDirection::Outbound, inboxTime('11:00')));

    expect($comment->fresh()->answered_at)->not->toBeNull()
        ->and($later->fresh()->answered_at)->toBeNull()
        ->and($other->fresh()->answered_at)->toBeNull()
        ->and(InboxConversation::query()->sole()->open_count)->toBe(2);
});

test('the conversation links the known publication', function (): void {
    $publication = AnalyticsPublication::factory()->create([
        'workspace_id' => $this->account->workspace_id,
        'social_account_id' => $this->account->id,
        'remote_id' => 'root1',
    ]);

    $message = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c1'));

    expect($message->conversation->analytics_publication_id)->toBe($publication->id);
});

test('the conversation links a publication a disconnect of the same identity left unlinked', function (): void {
    $unlinked = analyticsPublicationFor($this->account, ['social_account_id' => null, 'social_account_key' => fake()->uuid(), 'remote_id' => 'root1']);

    $message = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c1'));

    expect($message->conversation->analytics_publication_id)->toBe($unlinked->id);
});

test('the conversation never links an unlinked publication of another identity', function (): void {
    analyticsPublicationFor($this->account, ['social_account_id' => null, 'platform_user_id' => 'someone-else', 'remote_id' => 'root1']);

    $message = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c1'));

    expect($message->conversation->analytics_publication_id)->toBeNull();
});

test('an out-of-order chain is re-rooted all the way down', function (): void {
    $c3 = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c3', 'at://fan/c2', at: inboxTime('10:06')));
    $c2 = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c2', 'at://fan/c1', at: inboxTime('10:05')));
    $c1 = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c1'));

    expect($c1->fresh()->root_id)->toBeNull()
        ->and($c2->fresh()->parent_id)->toBe($c1->id)
        ->and($c2->fresh()->root_id)->toBe($c1->id)
        ->and($c3->fresh()->parent_id)->toBe($c2->id)
        ->and($c3->fresh()->root_id)->toBe($c1->id);
});

test('an outbound reply that arrives before its parent answers it once the parent lands', function (): void {
    UpsertInboxMessage::execute($this->account, incomingComment('at://me/r1', 'at://fan/c1', MessageDirection::Outbound, inboxTime('11:00')));
    $comment = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c1'));

    expect($comment->fresh()->answered_at)->not->toBeNull()
        ->and(InboxConversation::query()->sole()->open_count)->toBe(0);
});

test('an inbound message with an earlier time arriving after the reply is answered', function (): void {
    $comment = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c1'));
    UpsertInboxMessage::execute($this->account, incomingComment('at://me/r1', 'at://fan/c1', MessageDirection::Outbound, inboxTime('11:00')));
    $early = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c5', 'at://fan/c1', at: inboxTime('10:30')));

    expect($early->fresh()->answered_at)->not->toBeNull()
        ->and($comment->fresh()->answered_at)->not->toBeNull()
        ->and(InboxConversation::query()->sole()->open_count)->toBe(0);
});

function inboxIncomingWith(string $id, array $overrides = [], ?IncomingSubject $subject = null): IncomingMessage
{
    $base = incomingComment($id);

    return new IncomingMessage(...array_merge([
        'kind' => $base->kind,
        'subject' => $subject ?? $base->subject,
        'platformMessageId' => $id,
        'platformParentId' => null,
        'direction' => MessageDirection::Inbound,
        'authorPlatformId' => 'did:plc:fan',
        'authorName' => 'Fan',
        'authorUsername' => 'fan.bsky.social',
        'authorAvatarUrl' => null,
        'body' => 'Nice post',
        'media' => [],
        'platformUrl' => null,
        'platformCreatedAt' => $base->platformCreatedAt,
    ], $overrides));
}

test('a message the network removed is stamped removed and leaves the counts', function (): void {
    UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c1'));
    UpsertInboxMessage::execute($this->account, inboxIncomingWith('at://fan/c1', ['removed' => true]));

    $conversation = InboxConversation::query()->sole();
    expect(InboxMessage::query()->sole()->removed_at)->not->toBeNull()
        ->and($conversation->open_count)->toBe(0)
        ->and($conversation->inbound_count)->toBe(0);

    UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c1'));

    expect(InboxMessage::query()->sole()->removed_at)->not->toBeNull();
});

test('the inbound count leaves out our replies', function (): void {
    UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c1'));
    UpsertInboxMessage::execute($this->account, incomingComment('at://me/r1', 'at://fan/c1', MessageDirection::Outbound, inboxTime('11:00')));

    $conversation = InboxConversation::query()->sole();
    expect($conversation->message_count)->toBe(2)
        ->and($conversation->inbound_count)->toBe(1);
});

test('a later mention fills in the post snapshot the first one lacked', function (): void {
    UpsertInboxMessage::execute($this->account, inboxIncomingWith('at://fan/c1', ['kind' => ConversationKind::Mention], IncomingSubject::named('at://did:plc:fan/app.bsky.feed.post/m1')));
    UpsertInboxMessage::execute($this->account, inboxIncomingWith('at://fan/c2', ['kind' => ConversationKind::Mention], IncomingSubject::post('at://did:plc:fan/app.bsky.feed.post/m1', 'My post, edited', [IncomingMedia::image('https://cdn/a.jpg')], 'https://bsky.app/profile/me/post/root1', inboxDay(-1), new IncomingParticipant(null, null, null))));

    $conversation = InboxConversation::query()->sole();
    expect($conversation->subject_text)->toBe('My post, edited')
        ->and($conversation->subject_media)->toEqual([['type' => 'image']])
        ->and(InboxMediaSlots::pendingLinkOf(InboxMediaSlots::source($conversation), 'subject_media.0.path'))->toBe('https://cdn/a.jpg')
        ->and($conversation->subject_url)->toBe('https://bsky.app/profile/me/post/root1')
        ->and($conversation->subject_published_at)->not->toBeNull();
});

test('a mention without the post snapshot keeps the stored one', function (): void {
    UpsertInboxMessage::execute($this->account, inboxIncomingWith('at://fan/c1', ['kind' => ConversationKind::Mention]));
    UpsertInboxMessage::execute($this->account, inboxIncomingWith('at://fan/c2', ['kind' => ConversationKind::Mention], IncomingSubject::named('at://did:plc:me/app.bsky.feed.post/root1')));

    expect(InboxConversation::query()->sole()->subject_text)->toBe('My post');
});

test('an upsert without broadcast stays quiet', function (): void {
    UpsertInboxMessage::upsert($this->account, incomingComment('at://fan/c1'));

    Event::assertNotDispatched(InboxUpdated::class);
});

test('a message read again with its json in another key order is not saved or broadcast again', function (): void {
    $meta = ['content' => ['type' => 'shared_post', 'url' => 'https://www.instagram.com/p/abc', 'title' => 'Drop']];
    $media = [IncomingMedia::image('https://cdn.example/a.jpg')];
    $subjectMedia = [IncomingMedia::image('https://cdn.example/s.jpg')];
    $message = UpsertInboxMessage::execute($this->account, inboxIncomingWith('at://fan/c1', ['meta' => $meta, 'media' => $media], IncomingSubject::channelPost('at://did:plc:me/app.bsky.feed.post/root1', 'My post', $subjectMedia, 'https://bsky.app/profile/me/post/root1', inboxDay(-1), 'root1')));
    DB::table('inbox_messages')->where('id', $message->id)->update([
        'content' => '{"url": "https://www.instagram.com/p/abc", "title": "Drop", "type": "shared_post"}',
        'media_storage' => '{"pending": {"media:0:path": "https://cdn.example/a.jpg"}}',
        'media' => '[{"type": "image"}]',
        'updated_at' => inboxDay(-15),
    ]);
    DB::table('inbox_conversations')->where('id', $message->inbox_conversation_id)->update([
        'subject_media' => '[{"type": "image"}]',
        'updated_at' => inboxDay(-15),
    ]);
    Event::fake([InboxUpdated::class]);

    $touched = UpsertInboxMessages::execute($this->account, [inboxIncomingWith('at://fan/c1', ['meta' => $meta, 'media' => $media], IncomingSubject::channelPost('at://did:plc:me/app.bsky.feed.post/root1', 'My post', $subjectMedia, 'https://bsky.app/profile/me/post/root1', inboxDay(-1), 'root1'))]);

    expect($touched)->toBeEmpty()
        ->and(InboxMessage::query()->sole()->updated_at->toDateString())->toBe(inboxDay(-15)->toDateString())
        ->and(InboxConversation::query()->sole()->updated_at->toDateString())->toBe(inboxDay(-15)->toDateString());
    Event::assertNotDispatched(InboxUpdated::class);
});

test('a first insert that loses the race to a concurrent one runs the upsert again', function (): void {
    $raced = false;
    InboxMessage::creating(function () use (&$raced): void {
        if (! $raced) {
            $raced = true;

            throw new UniqueConstraintViolationException('testing', 'insert into inbox_messages', [], new PDOException('duplicate key'));
        }
    });

    $message = UpsertInboxMessage::execute($this->account, incomingComment('at://fan/c1'));

    expect($raced)->toBeTrue()
        ->and($message->exists)->toBeTrue()
        ->and(InboxMessage::query()->count())->toBe(1)
        ->and(InboxConversation::query()->sole()->open_count)->toBe(1);
});

test('the inbox broadcast names the conversation post, so a post opened before its first comment picks it up', function (): void {
    $post = Post::factory()->forAccount(SocialAccount::factory()->bluesky()->create())->published()->create();
    $conversation = InboxConversation::factory()->linkedTo($post)->create();

    expect((new InboxUpdated($conversation))->broadcastWith())->toBe([
        'conversation_id' => $conversation->id,
        'kind' => $conversation->kind->value,
        'channel_id' => $conversation->social_account_id,
        'post_id' => $post->id,
    ]);
});

test('a direct message poll read before a reaction event never undoes it, and still brings the reactions no event timed', function (): void {
    $polledWith = fn (array $reactions): IncomingMessage => new IncomingMessage(...[...get_object_vars(incomingDirectMessage('mid-1')), 'meta' => ['reactions' => $reactions]]);
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('mid-1'));
    ReactToInboxMessages::execute($this->account, [new InboxReaction('mid-1', 'igsid-1', null, now()->toImmutable())]);

    $message = UpsertInboxMessage::execute($this->account, $polledWith([
        ['emoji' => '❤️', 'user_id' => 'igsid-1'],
        ['emoji' => '👍', 'user_id' => 'ig-me'],
    ]));

    expect($message->fresh()->reactions)->toEqual([['emoji' => '👍', 'user_id' => 'ig-me']]);

    ReactToInboxMessages::execute($this->account, [new InboxReaction('mid-1', 'igsid-1', '😂', now()->addMinute()->toImmutable())]);
    UpsertInboxMessage::execute($this->account, $polledWith([['emoji' => '❤️', 'user_id' => 'igsid-1']]));

    expect($message->fresh()->reactions)->toEqual([['emoji' => '😂', 'user_id' => 'igsid-1']]);
});

test('a direct message poll that reads no reactions clears those no event timed and keeps the one an event timed', function (): void {
    $polledWith = fn (array $reactions): IncomingMessage => new IncomingMessage(...[...get_object_vars(incomingDirectMessage('mid-1')), 'meta' => ['reactions' => $reactions]]);
    UpsertInboxMessage::execute($this->account, $polledWith([['emoji' => '👍', 'user_id' => 'ig-me']]));
    ReactToInboxMessages::execute($this->account, [new InboxReaction('mid-1', 'igsid-1', '😂', now()->toImmutable())]);

    $message = UpsertInboxMessage::execute($this->account, $polledWith([]));

    expect($message->fresh()->reactions)->toEqual([['emoji' => '😂', 'user_id' => 'igsid-1']]);
});

test('a direct message read that did not ask for reactions keeps the stored ones', function (): void {
    $polledWith = fn (array $meta): IncomingMessage => new IncomingMessage(...[...get_object_vars(incomingDirectMessage('mid-1')), 'meta' => $meta]);
    UpsertInboxMessage::execute($this->account, $polledWith(['reactions' => [['emoji' => '👍', 'user_id' => 'ig-me']]]));

    $message = UpsertInboxMessage::execute($this->account, $polledWith([]));

    expect($message->fresh()->reactions)->toEqual([['emoji' => '👍', 'user_id' => 'ig-me']]);
});
