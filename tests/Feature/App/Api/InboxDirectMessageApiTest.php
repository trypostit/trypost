<?php

declare(strict_types=1);

use App\Actions\Inbox\UpsertInboxMessage;
use App\Enums\Inbox\DeliveryStatus;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    Queue::fake();
    $this->travelTo(inboxTime('12:00'));
    fakeDirectMessageDriver();
    $this->api = createApiTestToken();
    $this->headers = ['Authorization' => "Bearer {$this->api['plain_token']}", 'Accept' => 'application/json'];
    $this->server = ['HTTP_HOST' => 'api.trypost.test'];
    $this->workspace = $this->api['workspace'];
    $this->account = SocialAccount::factory()->instagram()->withDirectMessageScopes()->create(['workspace_id' => $this->workspace->id]);
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m1', at: inboxTime('10:00')));
    $this->conversation = InboxConversation::query()->sole();
    $this->owner = $this->api['user'];
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    $this->send = fn (array $payload, ?InboxConversation $conversation = null) => $this->withHeaders($this->headers)
        ->postJson(route('api.inbox.conversations.messages.store', $conversation ?? $this->conversation), $payload, $this->server);
});

test('the API sends a direct message', function (): void {
    ($this->send)(['text' => 'Thanks!'])
        ->assertStatus(Response::HTTP_CREATED)
        ->assertJsonPath('delivery_status', DeliveryStatus::Sending->value)
        ->assertJsonPath('direction', 'outbound')
        ->assertJsonPath('body', 'Thanks!');
});

test('the API refuses a message after the window', function (): void {
    $this->travelTo(inboxTime('10:00:01', 1));

    ($this->send)(['text' => 'Late'])
        ->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY)
        ->assertJsonValidationErrors('text');
    expect(InboxMessage::query()->count())->toBe(1);
});

test('the API refuses blank text', function (): void {
    ($this->send)(['text' => '   '])->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY);
});

test('the API shows the reply window on the conversation', function (): void {
    $this->withHeaders($this->headers)
        ->getJson(route('api.inbox.conversations.index', ['tab' => 'messages']), $this->server)
        ->assertOk()
        ->assertJsonPath('data.0.id', $this->conversation->id)
        ->assertJsonPath('data.0.reply_window_ends_at', inboxTime('10:00', 1)->toIso8601String())
        ->assertJsonPath('data.0.can_send_message', true)
        ->assertJsonPath('data.0.last_message.body', 'Hi there');
});

test('a comment conversation answers 404', function (): void {
    UpsertInboxMessage::execute($this->account, incomingComment('c1'));
    $comments = InboxConversation::query()->where('kind', 'comment')->sole();

    ($this->send)(['text' => 'Hi'], $comments)->assertNotFound();
});

test('a member who needs approval cannot send through the API', function (): void {
    $member = workspaceMember($this->workspace, 'approval');
    $headers = ['Authorization' => 'Bearer '.passportToken($member, $this->workspace), 'Accept' => 'application/json'];

    $this->withHeaders($headers)
        ->postJson(route('api.inbox.conversations.messages.store', $this->conversation), ['text' => 'Hi'], $this->server)
        ->assertForbidden();
});

describe('web', function (): void {
    test('the web endpoint sends a direct message and goes back', function (): void {
        $this->actingAs($this->owner)
            ->from(route('app.inbox.conversations.show', $this->conversation))
            ->post(route('app.inbox.conversations.messages.store', $this->conversation), ['text' => 'Thanks!'])
            ->assertRedirect(route('app.inbox.conversations.show', $this->conversation));

        expect(InboxMessage::query()->where('direction', 'outbound')->value('body'))->toBe('Thanks!');
    });

    test('a member who needs approval cannot send', function (): void {
        $this->actingAs(workspaceMember($this->workspace, 'approval'))
            ->post(route('app.inbox.conversations.messages.store', $this->conversation), ['text' => 'Hi'])
            ->assertForbidden();
    });

    test('a message past the limit goes back with the error', function (): void {
        $this->actingAs($this->owner)
            ->post(route('app.inbox.conversations.messages.store', $this->conversation), ['text' => str_repeat('😀', 300)])
            ->assertSessionHasErrors('text');
    });

    test('a comment conversation answers 404', function (): void {
        UpsertInboxMessage::execute($this->account, incomingComment('c1'));

        $this->actingAs($this->owner)
            ->post(route('app.inbox.conversations.messages.store', InboxConversation::query()->where('kind', 'comment')->sole()), ['text' => 'Hi'])
            ->assertNotFound();
    });
});

test('showing a direct message conversation over the API carries its last message', function (): void {
    $this->withHeaders($this->headers)->getJson(route('api.inbox.conversations.show', $this->conversation), $this->server)
        ->assertOk()
        ->assertJsonPath('last_message.id', InboxMessage::query()->sole()->id);
});
