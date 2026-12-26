<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Enums\SocialAccount\Platform;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    $this->conversation = InboxConversation::factory()->create();
    InboxMessage::factory()->for($this->conversation, 'conversation')->create();
    $this->channel = $this->conversation->socialAccount;
    $this->workspace = $this->conversation->workspace;
    $this->user = $this->workspace->owner;
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
    $this->other = InboxConversation::factory()->create(['workspace_id' => $this->workspace->id, 'social_account_id' => SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->workspace->id])->id]);
    InboxMessage::factory()->for($this->other, 'conversation')->create();
});

test('a channel inbox lists only that channel, holds it in the URL and offers no channel filter', function (string $route, string $list, string $channelKey): void {
    $this->actingAs($this->user)->get(route($route, $this->channel))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('app/inbox/Index', false)
            ->where('filters.channel', $this->channel->id)
            ->where('filters.channels', [])
            ->has('inboxChannels', 1)
            ->where('inboxChannels.0.id', $this->channel->id)
            ->has("{$list}.data", 1)
            ->where("{$list}.data.0.{$channelKey}", $this->channel->id));
})->with([
    'by post' => ['app.channels.inbox', 'conversations', 'channel.id'],
    'list' => ['app.channels.inbox.list', 'messages', 'conversation.channel.id'],
]);

test('the workspace inbox keeps every channel and no channel scope', function (): void {
    $this->actingAs($this->user)->get(route('app.inbox.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('filters.channel', null)->has('inboxChannels', 2)->has('conversations.data', 2));
});

test('a channel inbox opened by post on the mentions tab redirects to that channel\'s list view', function (): void {
    $this->actingAs($this->user)->get(route('app.channels.inbox', [$this->channel, 'tab' => 'mentions']))
        ->assertRedirect(route('app.channels.inbox.list', [$this->channel, 'tab' => 'mentions']));
});

test('a conversation opens under its own channel only', function (): void {
    $this->actingAs($this->user)->get(route('app.channels.inbox.conversations.show', [$this->channel, $this->conversation]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('filters.channel', $this->channel->id)->where('conversation.id', $this->conversation->id));

    $this->actingAs($this->user)->get(route('app.channels.inbox.conversations.show', [$this->channel, $this->other]))->assertNotFound();
});

test('a channel conversation link of another workspace the user belongs to switches to it and opens on that channel', function (): void {
    $other = Workspace::factory()->create(['account_id' => $this->user->account_id, 'user_id' => $this->user->id]);
    $other->members()->attach($this->user->id, membershipPivot('admin'));
    $this->workspace->members()->syncWithoutDetaching([$this->user->id => membershipPivot('admin')]);
    $this->user->update(['current_workspace_id' => $other->id]);
    $link = route('app.channels.inbox.conversations.show', [$this->channel, $this->conversation]);

    $this->actingAs($this->user)->get($link)->assertRedirect($link);

    expect($this->user->fresh()->current_workspace_id)->toBe($this->workspace->id);

    $this->actingAs($this->user->fresh())->get($link)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('filters.channel', $this->channel->id)->where('conversation.id', $this->conversation->id));
});

test('the channel list view on the messages tab goes to that channel inbox', function (): void {
    $channel = SocialAccount::factory()->instagram()->withDirectMessageScopes()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->user)->get(route('app.channels.inbox.list', [$channel, 'tab' => 'messages']))
        ->assertRedirect(route('app.channels.inbox', [$channel, 'tab' => 'messages']));
});

test('a channel without an inbox or of another workspace has no inbox page', function (Closure $channel): void {
    $this->actingAs($this->user)->get(route('app.channels.inbox', $channel($this->workspace)))->assertNotFound();
})->with([
    'no inbox on its network' => [fn (Workspace $workspace) => SocialAccount::factory()->tiktok()->create(['workspace_id' => $workspace->id])],
    'another workspace' => [fn () => SocialAccount::factory()->bluesky()->create()],
]);

test('a channel inbox shows only the tabs its channel has', function (): void {
    $youtube = SocialAccount::factory()->youtube()->withInboxCommentScopes()->create(['workspace_id' => $this->workspace->id]);
    InboxConversation::factory()->create(['workspace_id' => $this->workspace->id, 'social_account_id' => $youtube->id, 'kind' => ConversationKind::Comment]);

    $this->actingAs($this->user)->get(route('app.channels.inbox', $youtube))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('visibleTabs', [['tab' => 'comments', 'count' => 0]]));
});

test('a channel inbox keeps the messages tab of a channel that has not granted it, so it can ask for the permission', function (): void {
    $x = SocialAccount::factory()->x()->withInboxCommentScopes()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->user)->get(route('app.channels.inbox', $x))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('visibleTabs', fn ($tabs): bool => $tabs->pluck('tab')->contains('messages'))
            ->where('inboxChannels.0.direct_messages.has_access', false));
});

test('the sidebar channels say which ones have an inbox', function (): void {
    $tiktok = SocialAccount::factory()->tiktok()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->user)->get(route('app.inbox.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('channels', fn ($channels) => collect($channels)->firstWhere('id', $this->channel->id)['has_inbox'] === true
                && collect($channels)->firstWhere('id', $tiktok->id)['has_inbox'] === false));
});

test('an x channel whose inbox switch is off opens its inbox page with nothing syncing', function (): void {
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    enableInboxOnlyFor(Platform::X);
    subscribeAccount($this->workspace->account);
    $channel = SocialAccount::factory()->x()->withDirectMessageScopes()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->user)->get(route('app.channels.inbox.list', $channel))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('app/inbox/Index', false)
            ->where('filters.channel', $channel->id)
            ->where('inboxChannels.0.id', $channel->id)
            ->where('inboxChannels.0.kinds', [])
            ->where('inboxChannels.0.sync_states', [])
            ->where('visibleTabs', [['tab' => 'comments', 'count' => 0]])
            ->has('messages.data', 0));

    $channel->forceFill(['x_inbox_enabled_at' => now()])->save();

    $this->actingAs($this->user)->get(route('app.channels.inbox.list', $channel))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('inboxChannels.0.kinds', ['comment', 'mention', 'direct_message'])
            ->where('visibleTabs', [['tab' => 'comments', 'count' => 0], ['tab' => 'mentions', 'count' => 0], ['tab' => 'messages', 'count' => 0]]));
});

test('a channel inbox never opens a conversation or post of another channel', function (string $query): void {
    $otherPost = Post::factory()->forAccount($this->other->socialAccount)->published()->create(['published_at' => now()->subHour()]);
    $this->other->update(['post_id' => $otherPost->id]);
    $parameters = ['open_conversation' => ['open_conversation' => $this->other->id], 'post' => ['post' => $otherPost->id]][$query];

    $this->actingAs($this->user)->get(route('app.channels.inbox', [$this->channel, ...$parameters]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('conversation.id', $this->conversation->id));
})->with(['open_conversation', 'post']);

test('a mention or review opened on its channel inbox goes to that channel list view', function (string $network, ConversationKind $kind, array $query): void {
    $channel = match ($network) {
        'bluesky' => $this->channel,
        'google business' => SocialAccount::factory()->googleBusiness()->create(['workspace_id' => $this->workspace->id]),
    };
    $conversation = InboxConversation::factory()->create(['social_account_id' => $channel->id, 'kind' => $kind]);

    $this->actingAs($this->user)->get(route('app.channels.inbox.conversations.show', [$channel, $conversation]))
        ->assertRedirect(route('app.channels.inbox.list', [$channel, ...$query, 'status' => 'all']));
})->with([
    'mention' => ['bluesky', ConversationKind::Mention, ['tab' => 'mentions']],
    'review' => ['google business', ConversationKind::Review, []],
]);
