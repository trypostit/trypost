<?php

declare(strict_types=1);

use App\Actions\Inbox\ReplyToInboxMessage;
use App\Actions\Inbox\RetryOutboundInboxMessage;
use App\Actions\Inbox\SendInboxDirectMessage;
use App\Actions\Inbox\UpsertInboxMessage;
use App\Enums\Inbox\DeliveryError;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\OutboundMessageKind;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Exceptions\Inbox\ReplyWindowClosedException;
use App\Jobs\Inbox\SendOutboundInboxMessage;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Services\Inbox\InboxDrivers;
use App\Support\Inbox\DirectMessageReplyWindow;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    $this->travelTo(inboxTime('12:00'));
    $this->driver = fakeDirectMessageDriver();
    $this->account = SocialAccount::factory()->instagram()->withDirectMessageScopes()->create();
    $this->inbound = UpsertInboxMessage::execute($this->account, incomingDirectMessage('m1', at: inboxTime('10:00')));
    $this->conversation = InboxConversation::query()->sole();
    $this->user = $this->account->workspace->owner;
});

test('sending stores a sending row and queues it', function (): void {
    Queue::fake();

    $message = SendInboxDirectMessage::execute($this->conversation, $this->user, '  Thanks for writing!  ');

    expect($message->direction)->toBe(MessageDirection::Outbound)
        ->and($message->delivery_status)->toBe(DeliveryStatus::Sending)
        ->and($message->body)->toBe('Thanks for writing!')
        ->and($message->parent_id)->toBeNull()
        ->and($message->root_id)->toBeNull()
        ->and($message->sent_by_user_id)->toBe($this->user->id);
    Queue::assertPushed(SendOutboundInboxMessage::class, fn (SendOutboundInboxMessage $job) => $job->messageId === $message->id);
});

test('the job delivers the direct message and answers the conversation', function (): void {
    $message = SendInboxDirectMessage::execute($this->conversation, $this->user, 'Thanks!');

    $message->refresh();

    expect($this->driver->sent)->toBe([['conversation' => $this->conversation->id, 'text' => 'Thanks!']])
        ->and($message->delivery_status)->toBe(DeliveryStatus::Sent)
        ->and($message->platform_message_id)->toBe('mid-1')
        ->and($this->inbound->fresh()->answered_at)->not->toBeNull()
        ->and($this->conversation->fresh()->open_count)->toBe(0);
});

test('a message after the window is refused', function (): void {
    $this->travelTo(inboxTime('10:00:01', 1));

    expect(fn () => SendInboxDirectMessage::execute($this->conversation, $this->user, 'Late'))
        ->toThrow(ValidationException::class, "You can't answer @ana.fan right now. Instagram only allows answers within 24 hours of their last message");
    expect(InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->exists())->toBeFalse();
});

test('a network without a window always accepts a message', function (): void {
    fakeDirectMessageDriver(windowHours: null, lengthUnit: ReplyLengthUnit::Characters);
    $this->conversation->forceFill(['reply_window_ends_at' => null])->save();
    $this->travelTo(inboxDay(46));
    Queue::fake();

    expect(SendInboxDirectMessage::execute($this->conversation, $this->user, 'Hello')->delivery_status)->toBe(DeliveryStatus::Sending);
});

test('blank text and text past the limit are refused', function (string $text): void {
    expect(fn () => SendInboxDirectMessage::execute($this->conversation, $this->user, $text))
        ->toThrow(ValidationException::class);
})->with([
    'blank' => ['   '],
    'over 1000 bytes in under 1000 characters' => [str_repeat('😀', 300)],
]);

test('a message past the limit names the network in bytes and the count in characters', function (ReplyLengthUnit $unit, string $expected): void {
    fakeDirectMessageDriver(maxLength: 4, lengthUnit: $unit);

    expect(fn () => SendInboxDirectMessage::execute($this->conversation, $this->user, 'Hello'))
        ->toThrow(ValidationException::class, $expected);
})->with([
    'bytes' => [ReplyLengthUnit::Bytes, 'Your message is too long for Instagram. Shorten it and try again.'],
    'characters' => [ReplyLengthUnit::Characters, 'Your message is too long. Keep it under 4 characters.'],
]);

test('a closed window names a person without a handle by their name', function (): void {
    $this->conversation->forceFill(['participant_username' => null, 'participant_name' => 'Ana Fan'])->save();
    $this->travelTo(inboxTime('10:00:01', 1));

    expect(fn () => SendInboxDirectMessage::execute($this->conversation, $this->user, 'Late'))
        ->toThrow(ValidationException::class, "You can't answer Ana Fan right now.");
});

test('only a direct message conversation accepts a message', function (): void {
    UpsertInboxMessage::execute($this->account, incomingComment('c1'));
    $comments = InboxConversation::query()->where('kind', 'comment')->sole();

    expect(fn () => SendInboxDirectMessage::execute($comments, $this->user, 'Hi'))
        ->toThrow(ValidationException::class);
});

test('the job does not send once the window has closed', function (): void {
    Queue::fake();
    $message = SendInboxDirectMessage::execute($this->conversation, $this->user, 'Thanks!');
    $this->travelTo(inboxTime('10:00:01', 1));

    (new SendOutboundInboxMessage($message->id, OutboundMessageKind::DirectMessage))->handle();

    expect($this->driver->sent)->toBe([])
        ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->fresh()->delivery_error)->toBe(DeliveryError::WindowClosed);
});

test('a failed direct message cannot be retried after the window', function (): void {
    Queue::fake();
    $message = SendInboxDirectMessage::execute($this->conversation, $this->user, 'Thanks!');
    $message->forceFill(['delivery_status' => DeliveryStatus::Failed, 'delivery_error' => DeliveryError::Failed])->save();
    $this->travelTo(inboxTime('10:00:01', 1));

    expect(fn () => RetryOutboundInboxMessage::execute($message, $this->user))->toThrow(ValidationException::class);
});

test('an echo of a sent direct message that arrives before the send finishes is merged into it', function (): void {
    Queue::fake();
    $message = SendInboxDirectMessage::execute($this->conversation, $this->user, 'Thanks!');
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('mid-1', MessageDirection::Outbound, inboxTime('12:00')));

    (new SendOutboundInboxMessage($message->id, OutboundMessageKind::DirectMessage))->handle();

    $outbound = InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->sole();

    expect($outbound->platform_message_id)->toBe('mid-1')
        ->and($outbound->sent_by_user_id)->toBe($this->user->id)
        ->and($outbound->body)->toBe('Thanks!');
});

test('a direct message is never answered as a comment reply', function (): void {
    expect(fn () => ReplyToInboxMessage::execute($this->inbound, $this->user, 'Hi'))
        ->toThrow(ValidationException::class);
});

test('a conversation the person never wrote in cannot be messaged on a network with a window', function (): void {
    Queue::fake();
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('echo-1', MessageDirection::Outbound, inboxTime('11:00'), participant: 'igsid-echo'));
    $echoOnly = InboxConversation::query()->where('platform_conversation_id', 'igsid-echo')->sole();

    expect(DirectMessageReplyWindow::forConversation($echoOnly)->isOpen())->toBeFalse()
        ->and(fn () => SendInboxDirectMessage::execute($echoOnly, $this->user, 'Hi'))->toThrow(ReplyWindowClosedException::class);

    $queued = InboxMessage::query()->forceCreate([
        'inbox_conversation_id' => $echoOnly->id,
        'social_account_id' => $this->account->id,
        'direction' => MessageDirection::Outbound,
        'delivery_status' => DeliveryStatus::Sending,
        'body' => 'Hi',
        'platform_created_at' => now(),
    ]);

    (new SendOutboundInboxMessage($queued->id, OutboundMessageKind::DirectMessage))->handle();

    expect($this->driver->sent)->toBe([])
        ->and($queued->fresh()->delivery_error)->toBe(DeliveryError::WindowClosed);
});

test('the job does not send once the inbox is disabled, and says so', function (): void {
    Queue::fake();
    $message = SendInboxDirectMessage::execute($this->conversation, $this->user, 'Thanks!');
    setInboxNetworksEnabled(false);
    Http::fake();

    (new SendOutboundInboxMessage($message->id, OutboundMessageKind::DirectMessage))->handle();

    Http::assertNothingSent();
    expect($this->driver->sent)->toBe([])
        ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->fresh()->delivery_error)->toBe(DeliveryError::MessagesUnavailable);
});

test('a Meta conversation stops taking messages 24 hours after the person wrote', function (): void {
    Queue::fake();
    app()->forgetInstance(InboxDrivers::class);
    $page = SocialAccount::factory()->facebook()->withDirectMessageScopes()->create();
    UpsertInboxMessage::execute($page, incomingDirectMessage('fb-1', at: inboxTime('06:00', -1), participant: 'psid-1'));
    $conversation = InboxConversation::query()->where('social_account_id', $page->id)->sole();

    expect(DirectMessageReplyWindow::forConversation($conversation)->isOpen())->toBeFalse()
        ->and(DirectMessageReplyWindow::forConversation($conversation)->endsAt()->toIso8601String())->toBe(inboxTime('06:00')->toIso8601String())
        ->and(fn () => SendInboxDirectMessage::execute($conversation, $this->user, 'Hi'))->toThrow(ReplyWindowClosedException::class);
});

test('the job does not send once the channel loses its message scopes, and says so', function (): void {
    Queue::fake();
    $message = SendInboxDirectMessage::execute($this->conversation, $this->user, 'Thanks!');
    $this->account->forceFill(['scopes' => SocialAccount::factory()->instagram()->withInboxCommentScopes()->make()->scopes])->save();
    Http::fake();

    (new SendOutboundInboxMessage($message->id, OutboundMessageKind::DirectMessage))->handle();

    Http::assertNothingSent();
    expect($this->driver->sent)->toBe([])
        ->and($message->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and($message->fresh()->delivery_error)->toBe(DeliveryError::MessagesUnavailable);
});
