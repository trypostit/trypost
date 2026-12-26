<?php

declare(strict_types=1);

use App\Actions\Inbox\RecountInboxConversation;
use App\Enums\SocialAccount\Status;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();
    setInboxNetworksEnabled(true);
    $this->conversation = InboxConversation::factory()->create(['subject_text' => 'My launch post']);
    $this->comment = InboxMessage::factory()->for($this->conversation, 'conversation')->create([
        'body' => 'Love it',
        'author_username' => 'fan.bsky.social',
        'platform_url' => route('app.inbox.index'),
    ]);
    RecountInboxConversation::execute($this->conversation);
    $this->user = $this->conversation->workspace->owner;
    $this->user->update(['current_workspace_id' => $this->conversation->workspace_id]);
    connectAiTo($this->user->fresh());
    $this->actingAs($this->user->fresh());
});

test('copy link in the card menu copies the comment address', function (int $width): void {
    $page = visit(route('app.inbox.index'))->resize($width, 900);

    waitForState($page, '@inbox-comment-menu', inViewport());
    $page->script('window.__copied = null; navigator.clipboard.writeText = async (text) => { window.__copied = text; }; true;');
    $page->click('@inbox-comment-menu');
    waitForState($page, '@inbox-comment-copy-link', inViewport());
    $page->click('@inbox-comment-copy-link');
    waitForCondition($page, 'window.__copied !== null');

    $page->assertScript('window.__copied', $this->comment->platform_url)->assertNoJavaScriptErrors();
})->with(['desktop' => 1280, 'mobile' => 390]);

test('view comment opens the comment on its network in a new tab', function (int $width): void {
    $page = visit(route('app.inbox.index'))->resize($width, 900);

    waitForState($page, '@inbox-comment-view', inViewport());
    $page->assertAttribute('@inbox-comment-view', 'href', $this->comment->platform_url)
        ->assertAttribute('@inbox-comment-view', 'target', '_blank')
        ->assertSeeIn('@inbox-comment-view', __('inbox.message.view.comment'));
    $page->click('@inbox-comment-view');
    $page->assertPathIs(route('app.inbox.index', absolute: false))
        ->assertNoJavaScriptErrors();
})->with(['desktop' => 1280, 'mobile' => 390]);

test('see more opens a long comment and see less closes it', function (): void {
    $this->comment->update(['body' => implode("\n", array_fill(0, 8, 'A long line of a long comment'))]);

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-message-see-more', inViewport());
    waitForState($page, '@inbox-message-body', 'element.scrollHeight > element.clientHeight + 1');
    $page->click('@inbox-message-see-more');
    waitForState($page, '@inbox-message-body', 'element.scrollHeight <= element.clientHeight + 1');
    $page->assertSeeIn('@inbox-message-see-more', __('inbox.message.see_less'));
    $page->click('@inbox-message-see-more');
    waitForState($page, '@inbox-message-body', 'element.scrollHeight > element.clientHeight + 1');
    $page->assertSeeIn('@inbox-message-see-more', __('inbox.message.see_more'))->assertNoJavaScriptErrors();
});

test('the sort menu changes the date range and resets every filter', function (): void {
    $page = visit(route('app.inbox.index', ['status' => 'resolved', 'sort' => 'oldest']));

    waitForState($page, '@inbox-filters-menu', inViewport());
    $page->click('@inbox-filters-menu');
    waitForState($page, '@inbox-range-30d', inViewport());
    $page->click('@inbox-range-30d');
    waitForCondition($page, "location.search.includes('range=30d')");

    waitForState($page, '@inbox-filters-menu', inViewport());
    $page->click('@inbox-filters-menu');
    waitForState($page, '@inbox-reset-filters', inViewport());
    $page->click('@inbox-reset-filters');
    waitForCondition($page, "location.search === ''");
    $page->assertNoJavaScriptErrors();
});

test('resetting the filters of a channel inbox stays on that channel', function (): void {
    $channelInbox = route('app.channels.inbox', ['account' => $this->conversation->social_account_id], absolute: false);
    $page = visit(route('app.channels.inbox', ['account' => $this->conversation->social_account_id, 'status' => 'resolved', 'sort' => 'oldest']));

    waitForState($page, '@inbox-filters-menu', inViewport());
    $page->click('@inbox-filters-menu');
    waitForState($page, '@inbox-reset-filters', inViewport());
    $page->click('@inbox-reset-filters');
    waitForCondition($page, "location.search === ''");
    $page->assertPathIs($channelInbox)->assertNoJavaScriptErrors();
});

test('resetting the filters keeps every post on screen', function (): void {
    $page = visit(route('app.inbox.index', ['posts' => 'all', 'status' => 'resolved', 'sort' => 'oldest']));

    waitForState($page, '@inbox-filters-menu', inViewport());
    $page->click('@inbox-filters-menu');
    waitForState($page, '@inbox-reset-filters', inViewport());
    $page->click('@inbox-reset-filters');
    waitForCondition($page, "location.search === '?posts=all'");
    $page->assertNoJavaScriptErrors();
});

test('resetting the filters from the empty list keeps every post on screen', function (): void {
    $page = visit(route('app.inbox.index', ['posts' => 'all', 'status' => 'answered']));

    waitForState($page, '@inbox-empty-reset', inViewport());
    $page->click('@inbox-empty-reset');
    waitForCondition($page, "location.search === '?posts=all'");
    $page->assertNoJavaScriptErrors();
});

test('the listening state offers no action of its own', function (): void {
    InboxMessage::query()->delete();
    InboxConversation::query()->delete();

    $page = visit(route('app.inbox.index'));

    waitFor($page, '@inbox-listening');
    $page->assertSeeIn('@inbox-listening', __('inbox.listening.title'))
        ->assertMissing('@inbox-listening button')
        ->assertNoJavaScriptErrors();
});

test('when every channel of the inbox needs reconnecting the empty state asks to reconnect instead of listening', function (): void {
    InboxMessage::query()->delete();
    InboxConversation::query()->delete();
    $this->conversation->socialAccount->forceFill(['status' => Status::TokenExpired])->saveQuietly();

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-listening-reconnect', __('inbox.listening.waiting_title'));
    $page->assertSeeIn('@inbox-listening-reconnect', __('inbox.listening.waiting_description'))
        ->assertMissing('@inbox-listening')
        ->assertMissing('@inbox-listening-reconnect button')
        ->assertNoJavaScriptErrors();
});

test('a member whose channels need reconnecting is told a workspace admin needs to reconnect them', function (): void {
    InboxMessage::query()->delete();
    InboxConversation::query()->delete();
    $this->conversation->socialAccount->forceFill(['status' => Status::TokenExpired])->saveQuietly();
    $member = workspaceMember($this->conversation->workspace);
    connectAiTo($member->fresh());
    $this->actingAs($member->fresh());

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-listening-reconnect', __('inbox.listening.waiting_title'));
    $page->assertSeeIn('@inbox-listening-reconnect', __('inbox.listening.waiting_member_description'))
        ->assertDontSeeIn('@inbox-listening-reconnect', __('inbox.listening.waiting_description'))
        ->assertNoJavaScriptErrors();
});

test('connect a channel in the first-use state opens the connect dialog', function (): void {
    InboxMessage::query()->delete();
    InboxConversation::query()->delete();
    SocialAccount::query()->delete();

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-empty-connect', inViewport());
    $page->click('@inbox-empty-connect');
    waitForState($page, '@connect-channel-dialog', inViewport());
    $page->assertNoJavaScriptErrors();
});

test('a comment that arrives on the open post shows in place under the new comments divider', function (): void {
    $older = InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Older comment', 'platform_created_at' => now()->subHours(3)]);
    RecountInboxConversation::execute($this->conversation);

    $page = visit(route('app.inbox.conversations.show', $this->conversation));
    waitForState($page, "@inbox-comment-card-{$older->id}", inViewport());

    InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Brand new comment', 'platform_created_at' => now()]);
    RecountInboxConversation::execute($this->conversation);
    broadcastToPage($page, "workspace.{$this->conversation->workspace_id}", 'inbox.updated', ['conversation_id' => $this->conversation->id]);

    waitForText($page, '@inbox-conversation-items', 'Brand new comment');
    waitFor($page, '@inbox-new-comments-divider');
    waitForLayout($page, '@inbox-new-comments-divider', "@inbox-comment-card-{$older->id}", 'a.bottom <= b.top');
    $page->assertNoJavaScriptErrors();
});

test('resolving on the post the index opened keeps that post and only its comments', function (): void {
    $this->conversation->update(['last_message_at' => now()->subHours(2)]);
    InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Second on launch', 'platform_created_at' => now()->subHours(2)]);
    RecountInboxConversation::execute($this->conversation);
    $other = createSecondInboxConversation($this->conversation, 'Another post');
    $other->update(['last_message_at' => now()->subDay()]);
    $otherComment = InboxMessage::query()->where('inbox_conversation_id', $other->id)->sole();

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-subject-card', 'My launch post');
    waitForState($page, "@inbox-comment-card-{$this->comment->id} @inbox-resolve", inViewport());
    $page->click("[data-testid=\"inbox-comment-card-{$this->comment->id}\"] [data-testid=\"inbox-resolve\"]");
    waitForState($page, "@inbox-comment-card-{$this->comment->id} @inbox-resolve", "element.dataset.resolved === 'true' && !element.disabled");
    waitForState($page, "@inbox-post-card-{$this->conversation->id}", "element.getAttribute('aria-current') === 'true'");

    $page->assertSeeIn('@inbox-subject-card', 'My launch post')
        ->assertMissing("@inbox-comment-card-{$otherComment->id}")
        ->assertNoJavaScriptErrors();
});

test('on mobile next loads the next page of posts', function (): void {
    config()->set('app.pagination.default', 1);
    $second = createSecondInboxConversation($this->conversation);
    $second->update(['open_count' => 0, 'last_message_at' => now()->subDay()]);

    $page = visit(route('app.inbox.index'))->resize(390, 844);

    waitForState($page, '@inbox-post-next', '!element.disabled');
    $page->click('@inbox-post-next');
    waitForText($page, '@inbox-subject-card', 'Second post');
    $page->assertNoJavaScriptErrors();
});

test('a comment card picked with the keyboard opens its reply box', function (): void {
    $second = InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Another comment', 'platform_created_at' => now()->subHours(2)]);
    RecountInboxConversation::execute($this->conversation);

    $page = visit(route('app.inbox.index'));

    waitForState($page, "@inbox-comment-card-{$second->id} @inbox-comment-card", inViewport());
    $page->assertMissing("[data-testid=\"inbox-comment-card-{$second->id}\"] [data-testid=\"inbox-reply-box\"]");
    $page->assertAttribute("[data-testid=\"inbox-comment-card-{$second->id}\"] [data-testid=\"inbox-comment-card\"]", 'tabindex', '0');
    $page->keys("[data-testid=\"inbox-comment-card-{$second->id}\"] [data-testid=\"inbox-comment-card\"]", 'Enter');
    waitForState($page, "@inbox-comment-card-{$second->id} @inbox-reply-input", inViewport());
    $page->assertNoJavaScriptErrors();
});

test('coming back to comments from mentions opens the view the user had', function (): void {
    createInboxMention($this->conversation);

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-tab-mentions', inViewport());
    $page->click('@inbox-tab-mentions');
    waitForCondition($page, "location.search.includes('tab=mentions')");
    waitForState($page, '@inbox-tab-comments', inViewport());
    $page->click('@inbox-tab-comments');
    waitForCondition($page, "!location.search.includes('tab=mentions')");
    waitForPath($page, route('app.inbox.index', absolute: false));
    waitFor($page, '@inbox-by-post');
    $page->assertPathIs(route('app.inbox.index', absolute: false))->assertNoJavaScriptErrors();
});

test('the list says all caught up only when nothing is open in the tab', function (): void {
    config()->set('app.pagination.default', 1);
    $this->comment->update(['platform_created_at' => now()->subDays(2)]);
    InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Answered', 'platform_created_at' => now(), 'answered_at' => now()]);
    RecountInboxConversation::execute($this->conversation);

    $page = visit(route('app.inbox.list.index', ['sort' => 'newest']));

    waitForText($page, '@inbox-comment-card', 'Answered');
    $page->assertMissing('@inbox-caught-up')->assertNoJavaScriptErrors();
});

test('the status filter names what the tab shows', function (): void {
    createInboxMention($this->conversation);

    $page = visit(route('app.inbox.list.index', ['tab' => 'mentions']));

    waitForState($page, '@inbox-status-filter', inViewport());
    $page->assertAttribute('@inbox-status-filter', 'aria-label', __('inbox.filters.status_label_mentions').': '.__('inbox.filters.status.all'))->assertNoJavaScriptErrors();
});

test('a facebook page that must be reconnected is named without an at sign', function (): void {
    $page = SocialAccount::factory()->facebook()->withInboxCommentScopes()->create([
        'workspace_id' => $this->conversation->workspace_id,
        'display_name' => 'Acme Coffee',
        'username' => 'acmecoffee',
        'status' => Status::TokenExpired,
    ]);

    $browser = visit(route('app.inbox.index'));

    waitForText($browser, '@inbox-notices-text', __('inbox.notices.reconnect_one.comments', ['name' => 'Acme Coffee']));
    waitForState($browser, "@inbox-reconnect-button-{$page->id}", inViewport());
    $browser->assertDontSeeIn('@inbox-notices-text', '@')
        ->assertNoJavaScriptErrors();
});

test('a member who needs approval reads the inbox without reply, resolve or bulk controls', function (): void {
    $member = workspaceMember($this->conversation->workspace, 'approval');
    $member->update(['current_workspace_id' => $this->conversation->workspace_id]);
    connectAiTo($member->fresh());
    $this->actingAs($member->fresh());

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-message', 'Love it');
    $page->assertMissing('@inbox-reply-box')
        ->assertMissing('@inbox-resolve')
        ->assertMissing('@inbox-bulk-resolve')
        ->assertNoJavaScriptErrors();

    $page->click('@inbox-comment-card');
    $page->assertMissing('@inbox-reply-input')->assertNoJavaScriptErrors();
});

test('a member who cannot reconnect a channel is told who can, without a reconnect button', function (): void {
    $this->conversation->socialAccount->forceFill(['status' => Status::TokenExpired])->saveQuietly();
    $member = workspaceMember($this->conversation->workspace);
    connectAiTo($member);
    $this->actingAs($member->fresh());
    $channel = $this->conversation->social_account_id;

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-notices-text', __('inbox.notices.reconnect_one_member', ['name' => '@'.$this->conversation->socialAccount->username]));
    $page->assertMissing("@inbox-reconnect-button-{$channel}")
        ->assertMissing('@inbox-notices-link')
        ->assertNoJavaScriptErrors();
});

test('the copy link button of a reply copies that reply, shows it was copied and leaves the reply box where it was', function (): void {
    $reply = InboxMessage::factory()->answered()->for($this->conversation, 'conversation')->create([
        'parent_id' => $this->comment->id,
        'root_id' => $this->comment->id,
        'author_username' => 'friend.bsky.social',
        'platform_url' => route('app.inbox.list.index'),
        'platform_created_at' => now()->subMinutes(10),
    ]);
    RecountInboxConversation::execute($this->conversation);
    $copy = "[data-message-id=\"{$reply->id}\"] [data-testid=\"inbox-message-copy-link\"]";

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-replying-to', '@fan.bsky.social');
    $page->assertMissing("[data-message-id=\"{$this->comment->id}\"] [data-testid=\"inbox-message-copy-link\"]");
    $page->script('window.__copied = null; navigator.clipboard.writeText = async (text) => { window.__copied = text; }; true;');
    $page->hover("[data-message-id=\"{$reply->id}\"]");
    waitForState($page, $copy, "element.dataset.copied === 'false'");
    $page->click($copy);

    waitForCondition($page, 'window.__copied !== null');
    $page->assertScript('window.__copied', $reply->platform_url);
    waitForState($page, $copy, "element.dataset.copied === 'true'");
    $page->assertSeeIn('@inbox-replying-to', '@fan.bsky.social');
    waitForState($page, $copy, "element.dataset.copied === 'false'");
    $page->assertNoJavaScriptErrors();
});

test('coming back to comments from mentions keeps all posts', function (): void {
    createInboxMention($this->conversation);

    $page = visit(route('app.inbox.index', ['posts' => 'all']));

    waitForText($page, '@inbox-all-posts', __('inbox.posts.filter.all'));
    $page->click('@inbox-tab-mentions');
    waitForCondition($page, "location.search.includes('tab=mentions')");
    waitForState($page, '@inbox-tab-comments', inViewport());
    $page->click('@inbox-tab-comments');
    waitForCondition($page, "new URLSearchParams(location.search).get('posts') === 'all'");

    waitForText($page, '@inbox-all-posts', __('inbox.posts.filter.all'));
    $page->assertNoJavaScriptErrors();
});
