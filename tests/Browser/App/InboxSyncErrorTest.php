<?php

declare(strict_types=1);

use App\Actions\Inbox\RecountInboxConversation;
use App\Actions\Inbox\UpsertInboxMessage;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\SyncError;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();
    setInboxNetworksEnabled(true);
    $this->account = SocialAccount::factory()->instagram()->create([
        'username' => 'brand',
        'token_expires_at' => null,
        'scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_insights', 'instagram_business_manage_comments', 'instagram_business_manage_messages'],
    ]);
    UpsertInboxMessage::execute($this->account, incomingDirectMessage('m1', at: now()->subHour()));
    $post = InboxConversation::factory()->create(['social_account_id' => $this->account->id, 'subject_text' => 'My launch post']);
    InboxMessage::factory()->for($post, 'conversation')->create(['body' => 'Love it']);
    RecountInboxConversation::execute($post);
    $this->user = $this->account->workspace->owner;
    $this->user->update(['current_workspace_id' => $this->account->workspace_id]);
    connectAiTo($this->user->fresh());
    $this->actingAs($this->user->fresh());
});

function createInboxSyncState(SocialAccount $account, ConversationKind $kind, array $attributes): InboxSyncState
{
    return InboxSyncState::factory()->create([
        'social_account_id' => $account->id,
        'kind' => $kind,
        'last_synced_at' => now()->subDay(),
        ...$attributes,
    ]);
}

function openInboxNotices(mixed $page): void
{
    waitForState($page, '@inbox-notices-link', inViewport());
    $page->click('@inbox-notices-link');
    waitForOpen($page, '@inbox-notices-popover');
}

test('a channel not sharing its messages says how to turn them on, on the Messages tab only', function (): void {
    createInboxSyncState($this->account, ConversationKind::DirectMessage, ['sync_error' => SyncError::MessagesUnavailable]);
    $row = "@inbox-notice-row-{$this->account->id}";

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForText($page, '@inbox-notices-text', __('inbox.sync_error.messages_unavailable_title', ['name' => '@brand']));
    $page->assertSeeIn('@inbox-notices-link', __('inbox.notices.see_details'))
        ->assertMissing('@inbox-notices-avatars');
    openInboxNotices($page);
    waitForState($page, $row, inViewport());
    $page->assertAttribute($row, 'data-category', 'messages_unavailable')
        ->assertAttribute($row, 'data-type', 'sync_error')
        ->assertSeeIn("@inbox-sync-error-reason-{$this->account->id}", __('inbox.notices.reasons.messages_unavailable'))
        ->assertMissing("@inbox-sync-error-reconnect-{$this->account->id}")
        ->assertVisible("@inbox-sync-error-dismiss-{$this->account->id}");
    waitForState($page, "@inbox-sync-error-how-to-{$this->account->id}", inViewport());
    $page->assertSeeIn("@inbox-sync-error-how-to-{$this->account->id}", __('inbox.sync_error.messages_unavailable_instagram'))
        ->assertMissing("@inbox-sync-error-next-step-{$this->account->id}");

    $page->click('@inbox-tab-comments');
    waitForCondition($page, "!location.search.includes('tab=messages')");
    waitFor($page, '@inbox-comment-card');
    waitForGone($page, '@inbox-notices');
    $page->assertMissing('@inbox-notices')->assertNoJavaScriptErrors();
});

test('Not now hides the notice', function (): void {
    createInboxSyncState($this->account, ConversationKind::DirectMessage, ['sync_error' => SyncError::MessagesUnavailable]);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    openInboxNotices($page);
    waitForState($page, "@inbox-sync-error-dismiss-{$this->account->id}", inViewport());
    $page->click("@inbox-sync-error-dismiss-{$this->account->id}");
    waitForGone($page, '@inbox-notices');
    $page->assertMissing('@inbox-notices-popover')->assertNoJavaScriptErrors();
});

test('comments that keep failing to load say so on the Comments tab with when they last loaded', function (): void {
    createInboxSyncState($this->account, ConversationKind::Comment, ['consecutive_failures' => InboxSyncState::FAILING_AFTER_ATTEMPTS]);
    $row = "@inbox-notice-row-{$this->account->id}";

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-notices-text', __('inbox.sync_error.title_comments', ['name' => '@brand']));
    openInboxNotices($page);
    waitForState($page, $row, inViewport());
    $page->assertAttribute($row, 'data-category', 'failing')
        ->assertSeeIn("@inbox-sync-error-reason-{$this->account->id}", __('inbox.notices.reasons.failing'))
        ->assertSeeIn("@inbox-sync-error-next-step-{$this->account->id}", __('inbox.sync_error.failing_description'))
        ->assertMissing("@inbox-sync-error-how-to-{$this->account->id}")
        ->assertVisible("@inbox-sync-error-reconnect-{$this->account->id}");

    $page->click('@inbox-tab-messages');
    waitForCondition($page, "location.search.includes('tab=messages')");
    waitFor($page, '@inbox-direct-message-thread');
    waitForGone($page, '@inbox-notices');
    $page->assertMissing('@inbox-notices')->assertNoJavaScriptErrors();
});

test('a channel that lost a permission offers to reconnect it', function (): void {
    createInboxSyncState($this->account, ConversationKind::Comment, ['sync_error' => SyncError::PermissionMissing]);

    $page = visit(route('app.inbox.index'));

    openInboxNotices($page);
    waitForState($page, "@inbox-notice-row-{$this->account->id}", inViewport());
    $page->assertSeeIn("@inbox-sync-error-reason-{$this->account->id}", __('inbox.notices.reasons.permission_missing'))
        ->assertSeeIn("@inbox-sync-error-next-step-{$this->account->id}", __('inbox.sync_error.permission_description'))
        ->assertVisible("@inbox-sync-error-reconnect-{$this->account->id}")
        ->assertMissing("@inbox-sync-error-retry-{$this->account->id}")
        ->assertNoJavaScriptErrors();
});

test('a member is told a workspace admin needs to reconnect a channel that lost a permission or keeps failing, with no reconnect', function (array $attributes, string $nextStepKey): void {
    createInboxSyncState($this->account, ConversationKind::Comment, $attributes);
    $member = workspaceMember($this->account->workspace);
    connectAiTo($member->fresh());
    $this->actingAs($member->fresh());

    $page = visit(route('app.inbox.index'));

    openInboxNotices($page);
    waitForState($page, "@inbox-sync-error-next-step-{$this->account->id}", inViewport());
    $page->assertSeeIn("@inbox-sync-error-next-step-{$this->account->id}", __($nextStepKey))
        ->assertMissing("@inbox-sync-error-reconnect-{$this->account->id}")
        ->assertVisible("@inbox-sync-error-dismiss-{$this->account->id}")
        ->assertNoJavaScriptErrors();
})->with([
    'a lost permission' => [['sync_error' => SyncError::PermissionMissing], 'inbox.sync_error.permission_member'],
    'a sync that keeps failing' => [['consecutive_failures' => InboxSyncState::FAILING_AFTER_ATTEMPTS], 'inbox.sync_error.failing_member'],
]);

test('a member sees where to turn on Instagram messages, and no reconnect', function (): void {
    createInboxSyncState($this->account, ConversationKind::DirectMessage, ['sync_error' => SyncError::MessagesUnavailable]);
    $member = workspaceMember($this->account->workspace);
    connectAiTo($member->fresh());
    $this->actingAs($member->fresh());

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    openInboxNotices($page);
    waitForState($page, "@inbox-notice-row-{$this->account->id}", inViewport());
    $page->assertSeeIn("@inbox-sync-error-reason-{$this->account->id}", __('inbox.notices.reasons.messages_unavailable'))
        ->assertVisible("@inbox-sync-error-how-to-{$this->account->id}")
        ->assertMissing("@inbox-sync-error-reconnect-{$this->account->id}")
        ->assertVisible("@inbox-sync-error-dismiss-{$this->account->id}")
        ->assertNoJavaScriptErrors();
});

test('a Facebook page not sharing its messages says where to allow them, with no Instagram how-to', function (bool $isAdmin, string $nextStepKey): void {
    $facebookPage = SocialAccount::factory()->facebook()->withDirectMessageScopes()->create(['workspace_id' => $this->account->workspace_id, 'username' => 'acmecoffee', 'display_name' => 'Acme Coffee']);
    createInboxSyncState($facebookPage, ConversationKind::DirectMessage, ['sync_error' => SyncError::MessagesUnavailable]);

    if (! $isAdmin) {
        $member = workspaceMember($this->account->workspace);
        connectAiTo($member->fresh());
        $this->actingAs($member->fresh());
    }

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    openInboxNotices($page);
    waitForState($page, "@inbox-sync-error-next-step-{$facebookPage->id}", inViewport());
    $page->assertSeeIn("@inbox-sync-error-next-step-{$facebookPage->id}", __($nextStepKey, ['network' => 'Facebook']))
        ->assertMissing("@inbox-sync-error-how-to-{$facebookPage->id}")
        ->assertMissing("@inbox-sync-error-reconnect-{$facebookPage->id}")
        ->assertNoJavaScriptErrors();
})->with([
    'an admin' => [true, 'inbox.sync_error.messages_unavailable_description'],
    'a member' => [false, 'inbox.sync_error.messages_unavailable_member'],
]);

test('try again clears the error and syncs the channel again', function (): void {
    $state = createInboxSyncState($this->account, ConversationKind::DirectMessage, ['sync_error' => SyncError::MessagesUnavailable, 'consecutive_failures' => 4]);
    $retry = "@inbox-sync-error-retry-{$this->account->id}";

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    openInboxNotices($page);
    waitForState($page, $retry, inViewport());
    $page->click($retry);
    waitForGone($page, '@inbox-notices');

    expect($state->fresh())
        ->sync_error->toBeNull()
        ->consecutive_failures->toBe(0);
    Queue::assertPushed(SyncInboxAccount::class);
    $page->assertMissing("@inbox-notice-row-{$this->account->id}")->assertNoJavaScriptErrors();
});

test('a channel that must be reconnected for its messages shows one notice, not its sync error too', function (): void {
    $this->account->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_insights', 'instagram_business_manage_comments']]);
    createInboxSyncState($this->account, ConversationKind::DirectMessage, ['sync_error' => SyncError::PermissionMissing]);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForText($page, '@inbox-notices-text', __('inbox.notices.reconnect_one.message_access', ['name' => '@brand']));
    waitForState($page, "@inbox-reconnect-button-{$this->account->id}", inViewport());
    $page->assertMissing('@inbox-notices-link')
        ->assertMissing('@inbox-notices-avatars')
        ->assertNoJavaScriptErrors();
});

test('Not now keeps that failure hidden across tabs while another failure of the channel still shows', function (): void {
    createInboxSyncState($this->account, ConversationKind::DirectMessage, ['sync_error' => SyncError::MessagesUnavailable]);
    createInboxSyncState($this->account, ConversationKind::Comment, ['sync_error' => SyncError::PermissionMissing]);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    openInboxNotices($page);
    waitForState($page, "@inbox-sync-error-dismiss-{$this->account->id}", inViewport());
    $page->click("@inbox-sync-error-dismiss-{$this->account->id}");
    waitForGone($page, '@inbox-notices');

    $page->click('@inbox-tab-comments');
    waitForCondition($page, "!location.search.includes('tab=messages')");
    waitForText($page, '@inbox-notices-text', __('inbox.sync_error.title_comments', ['name' => '@brand']));

    $page->click('@inbox-tab-messages');
    waitForCondition($page, "location.search.includes('tab=messages')");
    waitFor($page, '@inbox-direct-message-thread');
    letPageRun($page, 300);
    $page->assertMissing('@inbox-notices')->assertNoJavaScriptErrors();
});
