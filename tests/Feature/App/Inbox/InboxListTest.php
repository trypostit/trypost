<?php

declare(strict_types=1);

use App\Actions\Inbox\CountOpenInboxMessages;
use App\Actions\Inbox\ListInboxConversations;
use App\Actions\Inbox\RecountInboxConversation;
use App\Actions\Inbox\ShowInboxConversation;
use App\Actions\Inbox\UpsertInboxMessage;
use App\Dto\Inbox\ChannelSelection;
use App\Enums\Inbox\InboxDateRange;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\MessageDirection;
use App\Http\Resources\Api\InboxConversationResource;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    $this->conversation = InboxConversation::factory()->create();
    $this->user = $this->conversation->workspace->owner;
    $this->user->update(['current_workspace_id' => $this->conversation->workspace_id]);
});

test('list_around reloads the list on the page holding that message thread', function (): void {
    config()->set('app.pagination.default', 2);
    $comments = collect(range(1, 5))->map(fn (int $hoursAgo): InboxMessage => InboxMessage::factory()->for($this->conversation, 'conversation')->create(['platform_created_at' => now()->subHours($hoursAgo)]));
    $oldest = $comments->last();
    $reply = InboxMessage::factory()->for($this->conversation, 'conversation')->create(['parent_id' => $oldest->id, 'root_id' => $oldest->id, 'platform_created_at' => now()->subMinutes(5)]);

    $this->actingAs($this->user)
        ->get(route('app.inbox.list.index', ['status' => 'all', 'sort' => 'newest', 'list_around' => $reply->id]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('messages.data', 1)
            ->where('messages.data.0.id', $oldest->id));
});

test('list_around must be a message of the workspace', function (): void {
    $foreign = InboxMessage::factory()->create();

    $this->actingAs($this->user)
        ->get(route('app.inbox.list.index', ['list_around' => $foreign->id]))
        ->assertSessionHasErrors('list_around');
});

test('a direct message conversation says whether every message the person wrote is resolved', function (): void {
    fakeDirectMessageDriver();
    $account = SocialAccount::factory()->instagram()->withDirectMessageScopes()->create();
    UpsertInboxMessage::execute($account, incomingDirectMessage('m1', at: now()->subHour()));
    UpsertInboxMessage::execute($account, incomingDirectMessage('m2', at: now()->subMinutes(30)));
    $conversation = InboxConversation::query()->where('social_account_id', $account->id)->sole();
    $filters = inboxFilters(['tab' => InboxTab::Messages->value, 'status' => 'all']);
    $this->actingAs($account->workspace->owner);

    expect(InboxConversationResource::make(ShowInboxConversation::execute($conversation->fresh()))->resolve()['is_resolved'])->toBeFalse();

    InboxMessage::query()->where('inbox_conversation_id', $conversation->id)->update(['resolved_at' => now()]);

    DB::enableQueryLog();
    $listed = ListInboxConversations::execute($account->workspace, $filters, $filters->tab->conversationKinds())->get();
    $queries = count(DB::getQueryLog());
    $resolved = InboxConversationResource::collection($listed)->resolve();

    expect(data_get($resolved, '0.is_resolved'))->toBeTrue()
        ->and(count(DB::getQueryLog()))->toBe($queries)
        ->and(InboxConversationResource::make(ShowInboxConversation::execute($conversation->fresh()))->resolve()['is_resolved'])->toBeTrue()
        ->and(InboxConversationResource::make($this->conversation)->resolve())->not->toHaveKey('is_resolved');
});

test('the inbox page counts follow the date range while the sidebar badge counts everything open', function (): void {
    InboxMessage::factory()->for($this->conversation, 'conversation')->create(['platform_created_at' => now()->subDays(2)]);
    InboxMessage::factory()->for($this->conversation, 'conversation')->create(['platform_created_at' => now()->subDays(20)]);
    $this->conversation->update(['open_count' => 2]);
    $workspace = $this->conversation->workspace;

    expect(CountOpenInboxMessages::inTab($workspace, InboxTab::Comments, InboxDateRange::Last7Days, ChannelSelection::every())['total'])->toBe(1)
        ->and(CountOpenInboxMessages::inTab($workspace, InboxTab::Comments, InboxDateRange::Last30Days, ChannelSelection::every())['total'])->toBe(2)
        ->and(CountOpenInboxMessages::forSidebar($workspace)['total'])->toBe(2);

    $this->actingAs($this->user)
        ->get(route('app.inbox.list.index', ['range' => InboxDateRange::Last7Days->value]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('visibleTabs.0', ['tab' => 'comments', 'count' => 1])
            ->where('inboxChannels.0.open_count', 1));
});

test('a direct message conversation the person never wrote in is not resolved', function (): void {
    fakeDirectMessageDriver();
    $account = SocialAccount::factory()->instagram()->withDirectMessageScopes()->create();
    UpsertInboxMessage::execute($account, incomingDirectMessage('m1', direction: MessageDirection::Outbound, at: now()->subHour()));
    $conversation = InboxConversation::query()->where('social_account_id', $account->id)->sole();

    expect($conversation->inbound_count)->toBe(0)
        ->and(InboxConversationResource::make(ShowInboxConversation::execute($conversation->fresh()))->resolve()['is_resolved'])->toBeFalse();
});

test('a direct message conversation is not shown once its network turns messages off', function (): void {
    fakeDirectMessageDriver();
    $account = SocialAccount::factory()->instagram()->withDirectMessageScopes()->create();
    UpsertInboxMessage::execute($account, incomingDirectMessage('m1', at: now()->subHour()));
    $conversation = InboxConversation::query()->where('social_account_id', $account->id)->sole();
    $owner = $account->workspace->owner;
    $owner->update(['current_workspace_id' => $account->workspace_id]);

    $this->actingAs($owner)->get(route('app.inbox.conversations.show', $conversation))->assertOk();

    config()->set('trypost.inbox.networks.instagram.messages', false);

    $this->actingAs($owner)->get(route('app.inbox.conversations.show', $conversation))->assertNotFound();
});

test('live_conversation reads the row of a conversation the list keeps', function (): void {
    InboxMessage::factory()->for($this->conversation, 'conversation')->create(['platform_created_at' => now()]);
    RecountInboxConversation::execute($this->conversation);

    $this->actingAs($this->user)
        ->get(route('app.inbox.index', ['status' => 'all', 'live_conversation' => $this->conversation->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('liveConversation')
            ->reloadOnly('liveConversation', fn (AssertableInertia $reload) => $reload
                ->where('liveConversation.id', $this->conversation->id)
                ->where('liveConversation.open_count', 1)));
});

test('live_conversation reads nothing for a conversation the filters no longer keep', function (): void {
    InboxMessage::factory()->for($this->conversation, 'conversation')->create(['platform_created_at' => now(), 'resolved_at' => now()]);
    RecountInboxConversation::execute($this->conversation);

    $this->actingAs($this->user)
        ->get(route('app.inbox.index', ['status' => 'unanswered', 'live_conversation' => $this->conversation->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->reloadOnly('liveConversation', fn (AssertableInertia $reload) => $reload->where('liveConversation', null)));
});

test('live_conversation reads the List view cards of the conversation only', function (): void {
    $comment = InboxMessage::factory()->for($this->conversation, 'conversation')->create(['platform_created_at' => now()]);
    $other = InboxConversation::factory()->create(['social_account_id' => $this->conversation->social_account_id, 'workspace_id' => $this->conversation->workspace_id]);
    InboxMessage::factory()->for($other, 'conversation')->create(['platform_created_at' => now()]);

    $this->actingAs($this->user)
        ->get(route('app.inbox.list.index', ['status' => 'all', 'live_conversation' => $this->conversation->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('liveMessages')
            ->reloadOnly('liveMessages', fn (AssertableInertia $reload) => $reload
                ->has('liveMessages', 1)
                ->where('liveMessages.0.id', $comment->id)));
});

test('the list view on the messages tab refuses a user outside the workspace like the by post view', function (): void {
    Queue::fake();
    $outsider = SocialAccount::factory()->create()->workspace->owner;
    $outsider->update(['current_workspace_id' => $this->conversation->workspace_id]);

    $this->actingAs($outsider->fresh())->get(route('app.inbox.index', ['tab' => 'messages']))->assertForbidden();
    $this->actingAs($outsider->fresh())->get(route('app.inbox.list.index', ['tab' => 'messages']))->assertForbidden();
});
