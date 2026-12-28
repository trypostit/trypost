<?php

declare(strict_types=1);

use App\Actions\Inbox\UpsertInboxMessage;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\MessageDirection;
use App\Enums\SocialAccount\Status;
use App\Jobs\Inbox\SendOutboundInboxMessage;
use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Inbox\ListInboxConversationsTool;
use App\Mcp\Tools\Inbox\SendInboxDirectMessageTool;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Support\ChannelPermissions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    setInboxNetworksEnabled(true);
    Queue::fake();
    $this->travelTo(inboxTime('12:00'));
    fakeDirectMessageDriver();
    ['user' => $this->user, 'workspace' => $this->workspace, 'token' => $this->token] = parityContext();
    $account = SocialAccount::factory()->instagram()->withDirectMessageScopes()->create(['workspace_id' => $this->workspace->id]);
    UpsertInboxMessage::execute($account, incomingDirectMessage('m1', at: inboxTime('10:00')));
    UpsertInboxMessage::execute($account, incomingDirectMessage('m2', at: inboxTime('09:00'), participant: 'igsid-2'));
    UpsertInboxMessage::execute($account, incomingComment('c1'));
    $this->conversation = InboxConversation::query()->where('platform_conversation_id', 'igsid-1')->sole();
});

test('the three surfaces list the same direct message conversations', function () {
    $web = [];
    $this->actingAs($this->user)->get(route('app.inbox.index', ['tab' => 'messages']))
        ->assertInertia(function (AssertableInertia $page) use (&$web) {
            $web = collect($page->toArray()['props']['conversations']['data'])->pluck('id')->all();
        });
    auth()->forgetGuards();

    $api = $this->withHeaders(parityApi($this->token))->getJson(route('api.inbox.conversations.index', ['tab' => 'messages']))->assertOk();
    auth()->forgetGuards();

    expect($web)->toHaveCount(2)
        ->and(collect($api->json('data'))->pluck('id')->all())->toEqual($web);

    TryPostServer::actingAs($this->user)->tool(ListInboxConversationsTool::class, ['tab' => 'messages'])
        ->assertOk()
        ->assertStructuredContent(parityMcpPage('conversations', $api));
});

test('the three surfaces refuse the same message', function (string $text, ?CarbonImmutable $at) {
    if (filled($at)) {
        $this->travelTo($at);
    }

    $this->actingAs($this->user)->post(route('app.inbox.conversations.messages.store', $this->conversation), ['text' => $text])->assertSessionHasErrors('text');
    auth()->forgetGuards();
    $this->withHeaders(parityApi($this->token))->postJson(route('api.inbox.conversations.messages.store', $this->conversation), ['text' => $text])->assertUnprocessable()->assertJsonValidationErrors('text');
    auth()->forgetGuards();
    TryPostServer::actingAs($this->user)->tool(SendInboxDirectMessageTool::class, ['conversation_id' => $this->conversation->id, 'text' => $text])->assertHasErrors();

    expect(InboxMessage::query()->where('direction', 'outbound')->exists())->toBeFalse();
})->with([
    'blank' => ['   ', null],
    'over the byte limit' => [str_repeat('😀', 300), null],
    'after the window' => ['Late', inboxTime('10:00:01', 1)],
]);

test('the three surfaces refuse a conversation the person never wrote in', function () {
    UpsertInboxMessage::execute($this->conversation->socialAccount, incomingDirectMessage('echo-1', MessageDirection::Outbound, inboxTime('11:00'), participant: 'igsid-echo'));
    $echoOnly = InboxConversation::query()->where('platform_conversation_id', 'igsid-echo')->sole();

    $this->actingAs($this->user)->post(route('app.inbox.conversations.messages.store', $echoOnly), ['text' => 'Hi'])->assertSessionHasErrors('text');
    auth()->forgetGuards();
    $this->withHeaders(parityApi($this->token))->postJson(route('api.inbox.conversations.messages.store', $echoOnly), ['text' => 'Hi'])->assertUnprocessable()->assertJsonValidationErrors('text');
    $this->withHeaders(parityApi($this->token))->getJson(route('api.inbox.conversations.show', $echoOnly))->assertOk()->assertJsonPath('can_send_message', false);
    auth()->forgetGuards();
    TryPostServer::actingAs($this->user)->tool(SendInboxDirectMessageTool::class, ['conversation_id' => $echoOnly->id, 'text' => 'Hi'])->assertHasErrors();

    expect(InboxMessage::query()->where('direction', 'outbound')->count())->toBe(1);
});

test('the three surfaces refuse a message on a channel that lost its direct message scopes', function () {
    $account = $this->conversation->socialAccount;
    $account->update(['scopes' => ChannelPermissions::firstAlternatives(ChannelPermissions::inboxScopes($account->platform, InboxTab::Comments))]);

    $this->actingAs($this->user)->post(route('app.inbox.conversations.messages.store', $this->conversation), ['text' => 'Hi'])->assertForbidden();
    auth()->forgetGuards();
    $this->withHeaders(parityApi($this->token))->postJson(route('api.inbox.conversations.messages.store', $this->conversation), ['text' => 'Hi'])->assertForbidden();
    auth()->forgetGuards();
    TryPostServer::actingAs($this->user)->tool(SendInboxDirectMessageTool::class, ['conversation_id' => $this->conversation->id, 'text' => 'Hi'])->assertHasErrors();

    expect(InboxMessage::query()->where('direction', 'outbound')->exists())->toBeFalse();
});

test('the three surfaces refuse a message on a channel whose connection expired, and the message says to reconnect', function (Status $status) {
    $this->conversation->socialAccount->update(['status' => $status]);
    $refusal = __('inbox.errors.channel_disconnected', ['network' => 'Instagram']);

    $this->actingAs($this->user)->post(route('app.inbox.conversations.messages.store', $this->conversation), ['text' => 'Hi'])->assertSessionHasErrors(['text' => $refusal]);
    auth()->forgetGuards();
    $this->withHeaders(parityApi($this->token))->postJson(route('api.inbox.conversations.messages.store', $this->conversation), ['text' => 'Hi'])->assertUnprocessable()->assertJsonValidationErrors(['text' => $refusal]);
    auth()->forgetGuards();
    TryPostServer::actingAs($this->user)->tool(SendInboxDirectMessageTool::class, ['conversation_id' => $this->conversation->id, 'text' => 'Hi'])->assertHasErrors([$refusal]);

    expect(InboxMessage::query()->where('direction', 'outbound')->exists())->toBeFalse();
    Queue::assertNotPushed(SendOutboundInboxMessage::class);
})->with([Status::TokenExpired, Status::Disconnected]);
