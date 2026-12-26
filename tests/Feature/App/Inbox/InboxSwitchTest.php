<?php

declare(strict_types=1);

use App\Actions\Inbox\CalculateInboxScore;
use App\Actions\Inbox\CountOpenInboxMessages;
use App\Actions\Inbox\RecountInboxConversation;
use App\Dto\Inbox\ChannelSelection;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxDateRange;
use App\Enums\Inbox\InboxTab;
use App\Enums\SocialAccount\Platform;
use App\Jobs\Inbox\SubscribeInboxWebhooks;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\Account;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use App\Services\Inbox\InboxDrivers;
use App\Support\ChannelPermissions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;

dataset('inbox channels', [
    'instagram' => [fn () => SocialAccount::factory()->instagram()->withDirectMessageScopes()->create(), [ConversationKind::Comment, ConversationKind::Mention, ConversationKind::DirectMessage]],
    'instagram via facebook' => [fn () => SocialAccount::factory()->instagramFacebook()->withDirectMessageScopes()->create(), [ConversationKind::Comment, ConversationKind::Mention, ConversationKind::DirectMessage]],
    'facebook' => [fn () => SocialAccount::factory()->facebook()->withDirectMessageScopes()->create(), [ConversationKind::Comment, ConversationKind::Mention, ConversationKind::DirectMessage]],
    'threads' => [fn () => SocialAccount::factory()->threads()->create(['scopes' => ['threads_basic', 'threads_read_replies', 'threads_manage_replies', 'threads_manage_mentions']]), [ConversationKind::Comment, ConversationKind::Mention]],
    'bluesky' => [fn () => SocialAccount::factory()->bluesky()->create(['access_token' => blueskyJwtWithScope('com.atproto.appPassPrivileged')]), [ConversationKind::Comment, ConversationKind::Mention, ConversationKind::DirectMessage]],
    'mastodon' => [fn () => SocialAccount::factory()->mastodon()->withDirectMessageScopes()->create(), [ConversationKind::Comment, ConversationKind::Mention, ConversationKind::DirectMessage]],
]);

test('with the inbox on, a channel that granted the scopes syncs its mentions and messages', function (Closure $channel, array $kinds): void {
    Queue::fake();
    setInboxNetworksEnabled(true);

    expect(app(InboxDrivers::class)->enabledKinds($channel()))->toBe($kinds);
})->with('inbox channels');

test('with the inbox on, the dispatcher queues every kind the channel granted', function (Closure $channel, array $kinds): void {
    Queue::fake();
    setInboxNetworksEnabled(true);
    $account = $channel();

    Artisan::call('inbox:dispatch-sync');

    foreach ($kinds as $kind) {
        Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => $job->socialAccountId === $account->id && $job->kind === $kind);
    }
})->with('inbox channels');

test('with the inbox off, nothing syncs', function (Closure $channel): void {
    Queue::fake();
    $channel();

    Artisan::call('inbox:dispatch-sync');

    Queue::assertNotPushed(SyncInboxAccount::class);
})->with('inbox channels');

test('a threads channel connected before mentions were asked for keeps its comments and shows reconnect for mentions', function (): void {
    Queue::fake();
    setInboxNetworksEnabled(true);
    $account = SocialAccount::factory()->threads()->withInboxCommentScopes()->create();

    expect($account->hasInboxCommentAccess())->toBeTrue()
        ->and($account->hasInboxMentionAccess())->toBeFalse()
        ->and(app(InboxDrivers::class)->enabledKinds($account))->toBe([ConversationKind::Comment]);
});

test('with one network on, another network of the workspace stays out of the inbox', function (): void {
    Queue::fake();
    enableInboxOnlyFor(Platform::Bluesky);
    $bluesky = SocialAccount::factory()->bluesky()->create();
    $youtube = SocialAccount::factory()->youtube()->withInboxCommentScopes()->create(['workspace_id' => $bluesky->workspace_id]);
    $user = $bluesky->workspace->owner;
    $user->update(['current_workspace_id' => $bluesky->workspace_id]);
    [$shown, $hidden] = collect([$bluesky, $youtube])->map(function (SocialAccount $account): InboxConversation {
        $conversation = InboxConversation::factory()->create(['workspace_id' => $account->workspace_id, 'social_account_id' => $account->id]);
        InboxMessage::factory()->create(['inbox_conversation_id' => $conversation->id, 'social_account_id' => $account->id]);
        RecountInboxConversation::execute($conversation);

        return $conversation;
    })->all();

    Artisan::call('inbox:dispatch-sync');

    expect(CountOpenInboxMessages::forSidebar($bluesky->workspace)['channels'])->toBe([$bluesky->id => 1])
        ->and(CalculateInboxScore::execute($bluesky->workspace, $user, ChannelSelection::every(), InboxDateRange::DEFAULT)['comments_count'])->toBe(1);
    Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => $job->socialAccountId === $bluesky->id);
    Queue::assertNotPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => $job->socialAccountId === $youtube->id);

    $this->actingAs($user->fresh());
    $this->get(route('app.inbox.conversations.show', $shown))->assertOk();
    $this->get(route('app.inbox.conversations.show', $hidden))->assertNotFound();
    $this->postJson(route('app.inbox.replies.store', $hidden->messages()->first()), ['text' => 'Thanks!'])->assertNotFound();
});

test('a network asks for its inbox scopes only while its own switch is on', function (): void {
    enableInboxOnlyFor(Platform::Threads);
    $account = Account::factory()->create();

    expect(ChannelPermissions::scopesForConsent(Platform::Threads, $account))->toContain('threads_read_replies')
        ->and(ChannelPermissions::scopesForConsent(Platform::Instagram, $account))->not->toContain('instagram_business_manage_messages')
        ->and(ChannelPermissions::scopesForConsent(Platform::Facebook, $account))->not->toContain('pages_messaging');
});

test('with comments on and messages off, a channel that granted messages syncs and shows only its comments', function (): void {
    Queue::fake();
    enableInboxOnlyFor(Platform::Instagram, InboxTab::Comments);
    $account = SocialAccount::factory()->instagram()->withDirectMessageScopes()->create();
    $user = $account->workspace->owner;
    $user->update(['current_workspace_id' => $account->workspace_id]);
    $message = InboxConversation::factory()->create(['workspace_id' => $account->workspace_id, 'social_account_id' => $account->id, 'kind' => ConversationKind::DirectMessage]);

    expect(app(InboxDrivers::class)->enabledKinds($account))->toBe([ConversationKind::Comment]);

    Artisan::call('inbox:dispatch-sync');

    Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => $job->kind === ConversationKind::Comment);
    Queue::assertNotPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => $job->kind !== ConversationKind::Comment);
    $this->actingAs($user->fresh())->get(route('app.inbox.conversations.show', $message))->assertNotFound();
});

test('with comments on and messages off, the direct messages of that network are left out of the counts and lists', function (): void {
    enableInboxOnlyFor(Platform::Instagram, InboxTab::Comments);
    $account = SocialAccount::factory()->instagram()->withDirectMessageScopes()->create();
    $workspace = $account->workspace;
    collect([ConversationKind::Comment, ConversationKind::DirectMessage])->each(function (ConversationKind $kind) use ($account): void {
        $conversation = InboxConversation::factory()->create(['workspace_id' => $account->workspace_id, 'social_account_id' => $account->id, 'kind' => $kind]);
        InboxMessage::factory()->create(['inbox_conversation_id' => $conversation->id, 'social_account_id' => $account->id]);
        RecountInboxConversation::execute($conversation);
    });

    expect(CountOpenInboxMessages::forSidebar($workspace)['channels'])->toBe([$account->id => 1])
        ->and(CountOpenInboxMessages::inTab($workspace, InboxTab::Messages, InboxDateRange::DEFAULT, ChannelSelection::every())['total'])->toBe(0)
        ->and(CountOpenInboxMessages::inTab($workspace, InboxTab::Comments, InboxDateRange::DEFAULT, ChannelSelection::every())['total'])->toBe(1)
        ->and(InboxConversation::query()->visibleInTab($workspace, InboxTab::Messages)->exists())->toBeFalse()
        ->and(InboxConversation::query()->visibleInTab($workspace, InboxTab::Comments)->exists())->toBeTrue();
});

test('with only messages on, the channel subscribes to webhooks once its messages are backfilled', function (): void {
    Queue::fake();
    enableInboxOnlyFor(Platform::Facebook, InboxTab::Messages);
    $account = SocialAccount::factory()->facebook()->withDirectMessageScopes()->create();
    InboxSyncState::query()->create(['social_account_id' => $account->id, 'kind' => ConversationKind::DirectMessage, 'backfilled_at' => now(), 'next_sync_at' => now()->subMinute()]);

    Artisan::call('inbox:dispatch-sync');

    Queue::assertPushed(SubscribeInboxWebhooks::class, fn (SubscribeInboxWebhooks $job): bool => $job->socialAccountId === $account->id);
    Queue::assertNotPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => $job->kind !== ConversationKind::DirectMessage);
});
