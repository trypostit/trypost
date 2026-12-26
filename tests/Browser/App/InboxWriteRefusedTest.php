<?php

declare(strict_types=1);

use App\Actions\Inbox\RecountInboxConversation;
use App\Actions\Inbox\UpsertInboxMessage;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\SyncError;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Inbox\PlatformIdHash;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();
    setInboxNetworksEnabled(true);
});

function signInToInboxOf(InboxConversation $conversation): User
{
    $user = $conversation->workspace->owner;
    $user->update(['current_workspace_id' => $conversation->workspace_id]);
    connectAiTo($user->fresh());
    test()->actingAs($user->fresh());

    return $user;
}

function instagramMessagesAccount(): SocialAccount
{
    return SocialAccount::factory()->instagram()->create([
        'username' => 'brand',
        'token_expires_at' => null,
        'scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_insights', 'instagram_business_manage_comments', 'instagram_business_manage_messages'],
    ]);
}

function assertWriteRefusedWithoutErrorPage(mixed $page): void
{
    waitForText($page, '[data-sonner-toast]', __('inbox.errors.action_failed'));
    waitForGone($page, '#inertia-error-dialog');
}

test('a reply the server refuses says so, keeps the draft and leaves no error page', function (): void {
    $conversation = InboxConversation::factory()->create(['subject_text' => 'My launch post']);
    $comment = InboxMessage::factory()->for($conversation, 'conversation')->create(['body' => 'Love it', 'author_username' => 'fan.bsky.social']);
    RecountInboxConversation::execute($conversation);
    signInToInboxOf($conversation);

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-reply-input', "element.value === '@fan.bsky.social '");
    $page->fill('@inbox-reply-input', '@fan.bsky.social thanks!');
    $comment->delete();
    $page->keys('@inbox-reply-input', 'Enter');

    assertWriteRefusedWithoutErrorPage($page);
    waitForState($page, '@inbox-reply-input', "element.value === '@fan.bsky.social thanks!' && !element.disabled");
    $page->assertNoJavaScriptErrors();
});

test('a retry the server refuses says so and leaves no error page', function (): void {
    $conversation = InboxConversation::factory()->create(['subject_text' => 'My launch post']);
    $comment = InboxMessage::factory()->for($conversation, 'conversation')->create(['body' => 'Love it']);
    $failed = InboxMessage::factory()->outbound()->for($conversation, 'conversation')->create([
        'parent_id' => $comment->id,
        'root_id' => $comment->id,
        'delivery_status' => DeliveryStatus::Failed,
        'delivery_error' => 'delivery_failed',
    ]);
    RecountInboxConversation::execute($conversation);
    signInToInboxOf($conversation);

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-comment-menu', inViewport());
    $page->click('@inbox-comment-menu');
    waitForState($page, '@inbox-comment-retry', inViewport());
    $failed->delete();
    $page->click('@inbox-comment-retry');

    assertWriteRefusedWithoutErrorPage($page);
    $page->assertNoJavaScriptErrors();
});

test('deleting a reply the server refuses says so, keeps the dialog open and leaves no error page', function (): void {
    $threads = SocialAccount::factory()->threads()->withInboxCommentScopes()->create([
        'scopes' => ['threads_basic', 'threads_delete'],
        'token_expires_at' => now()->addDays(30),
    ]);
    $conversation = InboxConversation::factory()->create(['social_account_id' => $threads->id, 'workspace_id' => $threads->workspace_id, 'subject_text' => 'My Threads post']);
    $comment = InboxMessage::factory()->for($conversation, 'conversation')->answered()->create(['body' => 'Nice one']);
    $reply = InboxMessage::factory()->for($conversation, 'conversation')->sentFromTryPost()->create([
        'platform_message_id' => 'threads-reply-1',
        'platform_message_hash' => PlatformIdHash::hash('threads-reply-1'),
        'parent_id' => $comment->id,
        'root_id' => $comment->id,
        'body' => 'Thanks a lot',
        'platform_created_at' => now(),
    ]);
    RecountInboxConversation::execute($conversation);
    signInToInboxOf($conversation);

    $page = visit(route('app.inbox.conversations.show', $conversation));
    waitFor($page, '@inbox-message-delete');
    $page->hover('@inbox-message-delete')->click('@inbox-message-delete');
    waitForOpen($page, '@confirm-delete-modal');
    $reply->delete();
    $page->click('@inbox-delete-reply-confirm');

    assertWriteRefusedWithoutErrorPage($page);
    waitForState($page, '@inbox-delete-reply-confirm', '!element.disabled');
    $page->assertNoJavaScriptErrors();
});

test('a direct message the server refuses says so, keeps the draft and leaves no error page', function (): void {
    $account = instagramMessagesAccount();
    UpsertInboxMessage::execute($account, incomingDirectMessage('m1', at: now()->subHour()));
    $conversation = InboxConversation::query()->sole();
    signInToInboxOf($conversation);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, '@inbox-direct-message-input', inViewport());
    $page->fill('@inbox-direct-message-input', 'Thanks for writing!');
    waitForState($page, '@inbox-direct-message-send', '!element.disabled');
    $account->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_insights', 'instagram_business_manage_comments']]);
    $page->click('@inbox-direct-message-send');

    assertWriteRefusedWithoutErrorPage($page);
    waitForState($page, '@inbox-direct-message-input', "element.value === 'Thanks for writing!'");
    $page->assertNoJavaScriptErrors();
});

test('trying a sync again the server refuses says so and leaves no error page', function (): void {
    $account = instagramMessagesAccount();
    UpsertInboxMessage::execute($account, incomingDirectMessage('m1', at: now()->subHour()));
    $conversation = InboxConversation::query()->sole();
    InboxSyncState::factory()->create([
        'social_account_id' => $account->id,
        'kind' => ConversationKind::DirectMessage,
        'last_synced_at' => now()->subDay(),
        'sync_error' => SyncError::MessagesUnavailable,
        'consecutive_failures' => 4,
    ]);
    signInToInboxOf($conversation);
    $retry = "@inbox-sync-error-retry-{$account->id}";

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForState($page, '@inbox-notices-link', inViewport());
    $page->click('@inbox-notices-link');
    waitForOpen($page, '@inbox-notices-popover');
    waitForState($page, $retry, inViewport());
    $account->update(['workspace_id' => SocialAccount::factory()->create()->workspace_id]);
    $page->click($retry);

    assertWriteRefusedWithoutErrorPage($page);
    waitForState($page, $retry, '!element.disabled');
    $page->assertNoJavaScriptErrors();
});
