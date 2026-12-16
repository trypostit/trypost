<?php

declare(strict_types=1);

use App\Actions\Inbox\CalculateInboxScore;
use App\Actions\Inbox\CountOpenInboxMessages;
use App\Actions\Inbox\RecountInboxConversation;
use App\Enums\Inbox\ConversationKind;
use App\Enums\SocialAccount\Platform;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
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
    'bluesky' => [fn () => SocialAccount::factory()->bluesky()->create(['access_token' => inboxBlueskyJwt('com.atproto.appPassPrivileged')]), [ConversationKind::Comment, ConversationKind::Mention, ConversationKind::DirectMessage]],
    'mastodon' => [fn () => SocialAccount::factory()->mastodon()->withDirectMessageScopes()->create(), [ConversationKind::Comment, ConversationKind::Mention, ConversationKind::DirectMessage]],
]);

test('with the inbox on, a channel that granted the scopes syncs its mentions and messages', function (Closure $channel, array $kinds) {
    Queue::fake();
    switchInbox(true);

    expect(app(InboxDrivers::class)->kindsFor($channel()))->toBe($kinds);
})->with('inbox channels');

test('with the inbox on, the dispatcher queues every kind the channel granted', function (Closure $channel, array $kinds) {
    Queue::fake();
    switchInbox(true);
    $account = $channel();

    Artisan::call('inbox:dispatch-sync');

    foreach ($kinds as $kind) {
        Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => $job->socialAccountId === $account->id && $job->kind === $kind);
    }
})->with('inbox channels');

test('with the inbox off, nothing syncs', function (Closure $channel) {
    Queue::fake();
    $channel();

    Artisan::call('inbox:dispatch-sync');

    Queue::assertNotPushed(SyncInboxAccount::class);
})->with('inbox channels');

test('a threads channel connected before mentions were asked for keeps its comments and shows reconnect for mentions', function () {
    Queue::fake();
    switchInbox(true);
    $account = SocialAccount::factory()->threads()->withInboxScopes()->create();

    expect($account->hasInboxAccess())->toBeTrue()
        ->and($account->hasInboxMentionAccess())->toBeFalse()
        ->and(app(InboxDrivers::class)->kindsFor($account))->toBe([ConversationKind::Comment]);
});

test('with one network on, another network of the workspace stays out of the inbox', function () {
    Queue::fake();
    switchInboxOnlyOn(Platform::Bluesky);
    $bluesky = SocialAccount::factory()->bluesky()->create();
    $youtube = SocialAccount::factory()->youtube()->withInboxScopes()->create(['workspace_id' => $bluesky->workspace_id]);
    $user = $bluesky->workspace->owner;
    $user->update(['current_workspace_id' => $bluesky->workspace_id]);
    [$shown, $hidden] = collect([$bluesky, $youtube])->map(function (SocialAccount $account): InboxConversation {
        $conversation = InboxConversation::factory()->create(['workspace_id' => $account->workspace_id, 'social_account_id' => $account->id]);
        InboxMessage::factory()->create(['inbox_conversation_id' => $conversation->id, 'social_account_id' => $account->id]);
        RecountInboxConversation::execute($conversation);

        return $conversation;
    })->all();

    Artisan::call('inbox:dispatch-sync');

    expect(CountOpenInboxMessages::execute($bluesky->workspace)['channels'])->toBe([$bluesky->id => 1])
        ->and(CalculateInboxScore::execute($bluesky->workspace, $user)['comments_count'])->toBe(1);
    Queue::assertPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => $job->socialAccountId === $bluesky->id);
    Queue::assertNotPushed(SyncInboxAccount::class, fn (SyncInboxAccount $job): bool => $job->socialAccountId === $youtube->id);

    $this->actingAs($user->fresh());
    $this->get(route('app.inbox.conversations.show', $shown))->assertOk();
    $this->get(route('app.inbox.conversations.show', $hidden))->assertNotFound();
    $this->postJson(route('app.inbox.replies.store', $hidden->messages()->first()), ['text' => 'Thanks!'])->assertNotFound();
});

test('a network asks for its inbox scopes only while its own switch is on', function () {
    switchInboxOnlyOn(Platform::Threads);

    expect(ChannelPermissions::requestedScopes(Platform::Threads))->toContain('threads_read_replies')
        ->and(ChannelPermissions::requestedScopes(Platform::Instagram))->not->toContain('instagram_business_manage_messages')
        ->and(ChannelPermissions::requestedScopes(Platform::Facebook))->not->toContain('pages_messaging');
});
