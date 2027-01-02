<?php

declare(strict_types=1);

use App\Actions\Inbox\UpsertInboxMessage;
use App\Dto\Inbox\MessageLimit;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\OutboundMessageKind;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Support\Inbox\InboxMediaSlots;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    $this->driver = fakeDirectMessageDriver();
    $this->account = SocialAccount::factory()->instagram()->withDirectMessageScopes()->create();
});

test('a direct message conversation stores its participant and flat messages', function (): void {
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m1'));
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m2', at: inboxTime('10:05')));

    $conversation = InboxConversation::query()->sole();

    expect($conversation->kind)->toBe(ConversationKind::DirectMessage)
        ->and($conversation->isDirectMessage())->toBeTrue()
        ->and($conversation->outboundKind())->toBe(OutboundMessageKind::DirectMessage)
        ->and($conversation->participant_name)->toBe('Ana Fan')
        ->and($conversation->participant_username)->toBe('ana.fan')
        ->and($conversation->participant_avatar_path)->toBeNull()
        ->and(InboxMediaSlots::pendingLinkOf(InboxMediaSlots::source($conversation), 'participant_avatar_path'))->toBe('https://cdn.example/ana.jpg')
        ->and($conversation->open_count)->toBe(2)
        ->and($conversation->latestMessage->platform_message_id)->toBe('m2')
        ->and(InboxMessage::query()->whereNotNull('parent_id')->orWhereNotNull('root_id')->exists())->toBeFalse();
});

test('an outbound direct message answers every earlier inbound message of the conversation', function (): void {
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m1', at: inboxTime('10:00')));
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m2', at: inboxTime('10:01')));
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m3', MessageDirection::Outbound, inboxTime('10:02')));
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m4', at: inboxTime('10:03')));

    $answered = InboxMessage::query()->whereNotNull('answered_at')->pluck('platform_message_id')->sort()->values()->all();

    expect($answered)->toBe(['m1', 'm2'])
        ->and(InboxConversation::query()->sole()->open_count)->toBe(1);
});

test('an outbound direct message that arrives before an earlier inbound one still answers it', function (): void {
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m3', MessageDirection::Outbound, inboxTime('10:02')));
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m1', at: inboxTime('10:00')));

    expect(InboxMessage::query()->where('platform_message_id', 'm1')->value('answered_at'))->not->toBeNull()
        ->and(InboxConversation::query()->sole()->open_count)->toBe(0);
});

test('a direct message still being sent answers nothing yet', function (): void {
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m1', at: inboxTime('10:00')));
    $conversation = InboxConversation::query()->sole();
    InboxMessage::factory()->for($conversation, 'conversation')->create([
        'social_account_id' => $this->account->id,
        'direction' => MessageDirection::Outbound,
        'delivery_status' => DeliveryStatus::Sending,
        'platform_message_id' => null,
        'platform_created_at' => inboxTime('11:00'),
    ]);

    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m2', at: inboxTime('10:30')));

    expect(InboxMessage::query()->where('direction', MessageDirection::Inbound->value)->whereNotNull('answered_at')->exists())->toBeFalse();
});

test('the reply window follows the last inbound message', function (): void {
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m1', at: inboxTime('10:00')));
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m2', MessageDirection::Outbound, inboxTime('12:00')));

    expect(InboxConversation::query()->sole()->reply_window_ends_at->toIso8601String())->toBe(inboxTime('10:00', 1)->toIso8601String());

    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m3', at: inboxTime('15:00')));

    expect(InboxConversation::query()->sole()->reply_window_ends_at->toIso8601String())->toBe(inboxTime('15:00', 1)->toIso8601String());
});

test('a network without a reply window stores no window end', function (): void {
    fakeDirectMessageDriver(windowHours: null);

    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m1'));

    expect(InboxConversation::query()->sole()->reply_window_ends_at)->toBeNull();
});

test('a comment conversation never gets a reply window', function (): void {
    UpsertInboxMessage::execute($this->account, incomingComment('c1'));

    expect(InboxConversation::query()->sole()->reply_window_ends_at)->toBeNull();
});

test('a deleted direct message no longer counts as open', function (): void {
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m1'));
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m1', removed: true));

    expect(InboxConversation::query()->sole()->open_count)->toBe(0)
        ->and(InboxMessage::query()->sole()->removed_at)->not->toBeNull();
});

test('a message limit measures characters or bytes', function (): void {
    $emoji = str_repeat('😀', 300);

    expect((new MessageLimit(1000, ReplyLengthUnit::Characters))->fits($emoji))->toBeTrue()
        ->and((new MessageLimit(1000, ReplyLengthUnit::Bytes))->fits($emoji))->toBeFalse()
        ->and((new MessageLimit(1000, ReplyLengthUnit::Bytes))->measure($emoji))->toBe(1200);
});

test('each conversation\'s latest message is its newest one', function (): void {
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('a1', at: inboxTime('10:00')));
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('a2', at: inboxTime('11:00')));
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('b1', at: inboxTime('09:00'), participant: 'igsid-2'));

    $latest = InboxConversation::query()->with('latestMessage')->get()
        ->mapWithKeys(fn (InboxConversation $conversation) => [$conversation->platform_conversation_id => $conversation->latestMessage->platform_message_id]);

    expect($latest->all())->toEqual(['igsid-1' => 'a2', 'igsid-2' => 'b1']);
});
