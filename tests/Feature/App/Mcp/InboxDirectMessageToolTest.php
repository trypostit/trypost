<?php

declare(strict_types=1);

use App\Actions\Inbox\UpsertInboxMessage;
use App\Jobs\Inbox\SendOutboundInboxMessage;
use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Inbox\GetInboxConversationTool;
use App\Mcp\Tools\Inbox\ListInboxConversationsTool;
use App\Mcp\Tools\Inbox\SendInboxDirectMessageTool;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\Fluent\AssertableJson;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    Queue::fake();
    $this->travelTo(inboxTime('12:00'));
    fakeDirectMessageDriver();
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('member'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
    $this->account = SocialAccount::factory()->instagram()->withDirectMessageScopes()->create(['workspace_id' => $this->workspace->id]);
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m1', at: inboxTime('10:00')));
    $this->conversation = InboxConversation::query()->sole();
});

test('the tool sends a direct message', function (): void {
    TryPostServer::actingAs($this->user)->tool(SendInboxDirectMessageTool::class, [
        'conversation_id' => $this->conversation->id,
        'text' => 'Thanks!',
    ])->assertOk()->assertStructuredContent(fn (AssertableJson $json) => $json
        ->where('delivery_status', 'sending')
        ->where('direction', 'outbound')
        ->where('body', 'Thanks!')
        ->etc());
});

test('the tool refuses after the window, outside the workspace and for members who need approval', function (): void {
    $this->travelTo(inboxTime('10:00:01', 1));
    TryPostServer::actingAs($this->user)->tool(SendInboxDirectMessageTool::class, ['conversation_id' => $this->conversation->id, 'text' => 'Late'])->assertHasErrors();

    $outsider = User::factory()->create();
    $other = Workspace::factory()->create(['user_id' => $outsider->id]);
    $other->members()->attach($outsider->id, membershipPivot('member'));
    $outsider->update(['current_workspace_id' => $other->id]);
    TryPostServer::actingAs($outsider)->tool(SendInboxDirectMessageTool::class, ['conversation_id' => $this->conversation->id, 'text' => 'Hi'])->assertHasErrors(['Inbox conversation not found.']);

    $this->travelTo(inboxTime('12:00'));
    TryPostServer::actingAs(workspaceMember($this->workspace, 'approval'))->tool(SendInboxDirectMessageTool::class, ['conversation_id' => $this->conversation->id, 'text' => 'Hi'])->assertHasErrors();

    expect(InboxMessage::query()->where('direction', 'outbound')->exists())->toBeFalse();
});

test('the list tool reads the Messages tab', function (): void {
    TryPostServer::actingAs($this->user)->tool(ListInboxConversationsTool::class, ['tab' => 'messages'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json) => $json
            ->has('conversations', 1, fn (AssertableJson $conversation) => $conversation
                ->where('id', $this->conversation->id)
                ->where('can_send_message', true)
                ->where('last_message.body', 'Hi there')
                ->etc())
            ->etc());
});

test('the conversation tool returns a direct message with its resolved state, whether a message can be sent and its messages', function (): void {
    TryPostServer::actingAs($this->user)->tool(GetInboxConversationTool::class, ['conversation_id' => $this->conversation->id])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json) => $json
            ->where('id', $this->conversation->id)
            ->where('is_resolved', false)
            ->where('can_send_message', true)
            ->where('total', 1)
            ->where('messages.0.id', $this->conversation->messages()->sole()->id)
            ->etc());

    InboxMessage::query()->update(['resolved_at' => now()]);

    TryPostServer::actingAs($this->user)->tool(GetInboxConversationTool::class, ['conversation_id' => $this->conversation->id])
        ->assertStructuredContent(fn (AssertableJson $json) => $json->where('is_resolved', true)->etc());
});
test('the tool refuses an x direct message while the channel inbox is off or the wallet cannot pay for it', function (bool $isInboxEnabled, int $balanceMicros, string $error): void {
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    $channel = SocialAccount::factory()->x()->withDirectMessageScopes()->create(['workspace_id' => $this->workspace->id, 'x_inbox_enabled_at' => now()->subHour()]);
    UpsertInboxMessage::execute($channel, incomingDirectMessage('x1', at: inboxTime('10:00')));
    $channel->forceFill(['x_inbox_enabled_at' => $isInboxEnabled ? now()->subHour() : null])->save();
    subscribeAccount($this->workspace->account);
    $wallet = fundWalletThroughLedger($this->workspace->account->wallet, $balanceMicros);
    $conversation = InboxConversation::query()->where('social_account_id', $channel->id)->sole();

    TryPostServer::actingAs($this->user)->tool(SendInboxDirectMessageTool::class, [
        'conversation_id' => $conversation->id,
        'text' => 'Thanks!',
    ])->assertHasErrors([__($error)]);

    Queue::assertNotPushed(SendOutboundInboxMessage::class);
    expect(InboxMessage::query()->where('inbox_conversation_id', $conversation->id)->count())->toBe(1)
        ->and($wallet->fresh()->balance_micros)->toBe($balanceMicros)
        ->and(walletCharges())->toBeEmpty()
        ->and(walletLedgerFailedChecks($wallet))->toBe([]);
})->with([
    'the inbox off' => [false, 1_000_000, 'inbox.errors.inbox_off'],
    'a balance short of the message' => [true, 10_000, 'inbox.errors.insufficient_balance'],
]);
