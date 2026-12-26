<?php

declare(strict_types=1);

use App\Actions\Inbox\HideInboxMessages;
use App\Actions\Inbox\ReactToInboxMessages;
use App\Actions\Inbox\RemoveInboxMessages;
use App\Actions\Inbox\UpsertInboxMessage;
use App\Dto\Inbox\InboxReaction;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\ReviewReplyState;
use App\Events\InboxUpdated;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Support\Inbox\PlatformIdHash;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    $this->account = SocialAccount::factory()->bluesky()->create(['platform_user_id' => 'did:plc:me']);
});

test('removing a top-level comment removes its whole tree and drops the counters', function (): void {
    $root = UpsertInboxMessage::execute($this->account, incomingComment('c1'));
    UpsertInboxMessage::execute($this->account, incomingComment('c2', 'c1'));
    Event::fake([InboxUpdated::class]);

    expect(RemoveInboxMessages::execute($this->account, ['c1']))->toBe(2);

    expect(InboxMessage::query()->whereNull('removed_at')->count())->toBe(0)
        ->and($root->conversation->fresh()->open_count)->toBe(0);
    Event::assertDispatchedTimes(InboxUpdated::class, 1);
});

test('removing a nested reply keeps the rest of the tree', function (): void {
    UpsertInboxMessage::execute($this->account, incomingComment('c1'));
    $reply = UpsertInboxMessage::execute($this->account, incomingComment('c2', 'c1'));

    expect(RemoveInboxMessages::execute($this->account, ['c2']))->toBe(1)
        ->and(InboxMessage::query()->whereNull('removed_at')->pluck('platform_message_id')->all())->toBe(['c1'])
        ->and($reply->conversation->fresh()->open_count)->toBe(1);
});

test('removing an unknown id stores nothing and broadcasts nothing', function (): void {
    Event::fake([InboxUpdated::class]);

    expect(RemoveInboxMessages::execute($this->account, ['never-seen']))->toBe(0)
        ->and(InboxMessage::query()->count())->toBe(0);
    Event::assertNotDispatched(InboxUpdated::class);
});

test('removing twice keeps the first removal time', function (): void {
    $message = UpsertInboxMessage::execute($this->account, incomingComment('c1'));
    RemoveInboxMessages::execute($this->account, ['c1']);
    $first = $message->fresh()->removed_at;

    $this->travel(5)->minutes();
    Event::fake([InboxUpdated::class]);

    expect(RemoveInboxMessages::execute($this->account, ['c1']))->toBe(0)
        ->and($message->fresh()->removed_at->equalTo($first))->toBeTrue();
    Event::assertNotDispatched(InboxUpdated::class);
});

test('removal never crosses into another channel', function (): void {
    $other = SocialAccount::factory()->bluesky()->create();
    $mine = UpsertInboxMessage::execute($this->account, incomingComment('c1'));
    $theirs = UpsertInboxMessage::execute($other, incomingComment('c1'));

    RemoveInboxMessages::execute($other, ['c1']);

    expect($mine->fresh()->removed_at)->toBeNull()
        ->and($theirs->fresh()->removed_at)->not->toBeNull();
});

test('a removed reply reopens its tree even when a failed or sending reply is still there', function (): void {
    $root = UpsertInboxMessage::execute($this->account, incomingComment('c1'));
    InboxMessage::factory()->outbound()->for($root->conversation, 'conversation')->create([
        'social_account_id' => $this->account->id, 'parent_id' => $root->id, 'root_id' => $root->id,
        'delivery_status' => DeliveryStatus::Failed, 'platform_created_at' => inboxTime('11:00'),
    ]);
    UpsertInboxMessage::execute($this->account, incomingComment('r1', 'c1', MessageDirection::Outbound, inboxTime('12:00')));
    expect($root->fresh()->answered_at)->not->toBeNull();

    RemoveInboxMessages::execute($this->account, ['r1']);

    expect($root->fresh()->answered_at)->toBeNull();
});

test('a removed reply reopens only the messages it alone answered', function (): void {
    $first = UpsertInboxMessage::execute($this->account, incomingComment('c1'));
    UpsertInboxMessage::execute($this->account, incomingComment('r1', 'c1', MessageDirection::Outbound, inboxTime('11:00')));
    $second = UpsertInboxMessage::execute($this->account, incomingComment('c2', 'r1', at: inboxTime('12:00')));
    UpsertInboxMessage::execute($this->account, incomingComment('r2', 'c2', MessageDirection::Outbound, inboxTime('13:00')));
    expect($second->fresh()->answered_at)->not->toBeNull();

    RemoveInboxMessages::execute($this->account, ['r2']);

    expect($first->fresh()->answered_at)->not->toBeNull()
        ->and($second->fresh()->answered_at)->toBeNull();
});

test('a removed answer in a direct conversation reopens the messages before it', function (): void {
    $conversation = InboxConversation::factory()->for($this->account, 'socialAccount')->create(['kind' => ConversationKind::DirectMessage]);
    $inbound = InboxMessage::factory()->for($conversation, 'conversation')->create([
        'social_account_id' => $this->account->id, 'platform_message_id' => 'm1', 'platform_message_hash' => PlatformIdHash::hash('m1'),
        'platform_created_at' => inboxTime('10:00'), 'answered_at' => inboxTime('11:00'),
    ]);
    InboxMessage::factory()->outbound()->for($conversation, 'conversation')->create([
        'social_account_id' => $this->account->id, 'platform_message_id' => 'm2', 'platform_message_hash' => PlatformIdHash::hash('m2'),
        'platform_created_at' => inboxTime('11:00'), 'delivery_status' => DeliveryStatus::Sent,
    ]);

    RemoveInboxMessages::execute($this->account, ['m2']);

    expect($inbound->fresh()->answered_at)->toBeNull();
});

test('a removed reply never counts a rejected reply as still answering', function (): void {
    $root = UpsertInboxMessage::execute($this->account, incomingComment('c1'));
    InboxMessage::factory()->outbound()->for($root->conversation, 'conversation')->create([
        'social_account_id' => $this->account->id, 'parent_id' => $root->id, 'root_id' => $root->id,
        'review_reply_state' => ReviewReplyState::Rejected, 'platform_created_at' => inboxTime('11:00'),
    ]);
    UpsertInboxMessage::execute($this->account, incomingComment('r1', 'c1', MessageDirection::Outbound, inboxTime('12:00')));
    expect($root->fresh()->answered_at)->not->toBeNull();

    RemoveInboxMessages::execute($this->account, ['r1']);

    expect($root->fresh()->answered_at)->toBeNull();
});

test('hiding a comment never crosses into another channel', function (): void {
    $other = SocialAccount::factory()->bluesky()->create();
    $mine = UpsertInboxMessage::execute($this->account, incomingComment('c1'));
    $theirs = UpsertInboxMessage::execute($other, incomingComment('c1'));

    expect(HideInboxMessages::execute($other, ['c1'], true))->toBe(1);

    expect($mine->fresh()->hidden_at)->toBeNull()
        ->and($theirs->fresh()->hidden_at)->not->toBeNull();
});

test('a second reaction by the same person replaces their first and keeps the others', function (): void {
    $message = UpsertInboxMessage::execute($this->account, incomingComment('c1'));

    ReactToInboxMessages::execute($this->account, [
        new InboxReaction('c1', 'fan-1', '❤️'),
        new InboxReaction('c1', 'fan-2', '😂'),
    ]);
    ReactToInboxMessages::execute($this->account, [new InboxReaction('c1', 'fan-1', '👍')]);

    expect($message->fresh()->reactions)->toEqual([
        ['emoji' => '😂', 'user_id' => 'fan-2'],
        ['emoji' => '👍', 'user_id' => 'fan-1'],
    ]);
});
