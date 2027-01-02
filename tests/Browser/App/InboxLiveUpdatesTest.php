<?php

declare(strict_types=1);

use App\Actions\Inbox\RecountInboxConversation;
use App\Actions\Inbox\UpsertInboxMessage;
use App\Enums\Inbox\MessageDirection;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();
    setInboxNetworksEnabled(true);
    $this->conversation = InboxConversation::factory()->create(['subject_text' => 'My launch post', 'last_message_at' => now()]);
    $this->comment = InboxMessage::factory()->for($this->conversation, 'conversation')->create([
        'body' => 'Love it',
        'author_username' => 'fan.bsky.social',
        'platform_created_at' => now(),
    ]);
    RecountInboxConversation::execute($this->conversation);
    $this->user = $this->conversation->workspace->owner;
    $this->user->update(['current_workspace_id' => $this->conversation->workspace_id]);
    connectAiTo($this->user->fresh());
    $this->actingAs($this->user->fresh());
});

/**
 * Keeps the props each Inertia partial reload asks for as
 * `window.__inboxPartialReloads`, one list of keys per request.
 */
function recordInboxPartialReloads(mixed $page): void
{
    $page->script(<<<'JS'
        (() => {
            const prototype = XMLHttpRequest.prototype;
            const { setRequestHeader } = prototype;
            window.__inboxPartialReloads = [];
            prototype.setRequestHeader = function (name, value) {
                if (String(name).toLowerCase() === 'x-inertia-partial-data') window.__inboxPartialReloads.push(String(value).split(','));
                return setRequestHeader.call(this, name, value);
            };
        })();
    JS);
}

function outboundBodies(): array
{
    return InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->pluck('body')->all();
}

test('a reply sent right before picking another post is stored once and its draft is cleared', function (): void {
    $second = createSecondInboxConversation($this->conversation);
    $second->update(['last_message_at' => now()->subHour()]);

    $page = visit(route('app.inbox.conversations.show', $this->conversation));

    waitForState($page, '@inbox-reply-input', "element.value === '@fan.bsky.social '");
    $page->fill('@inbox-reply-input', '@fan.bsky.social thanks!');
    waitForState($page, '@inbox-reply-send', '!element.disabled');
    $page->assertEnabled('@inbox-reply-send');

    onElement($page, '@inbox-reply-send', 'element.click()');
    onElement($page, "@inbox-post-card-{$second->id}", 'element.click()');

    waitForText($page, '@inbox-subject-card', 'Second post');
    $page->assertSeeIn('@inbox-subject-card', 'Second post');

    $page->click("@inbox-post-card-{$this->conversation->id}");
    waitFor($page, '@inbox-outbound-message');
    $page->assertVisible('@inbox-outbound-message');
    expect(outboundBodies())->toBe(['@fan.bsky.social thanks!']);

    $page->click('@inbox-message-author');
    waitFor($page, '@inbox-reply-input');
    $page->assertValue('@inbox-reply-input', '@fan.bsky.social ')->assertNoJavaScriptErrors();
});

test('a reply sent right before resolving the comment is stored and the comment is resolved', function (): void {
    $page = visit(route('app.inbox.conversations.show', $this->conversation));

    waitForState($page, '@inbox-reply-input', "element.value === '@fan.bsky.social '");
    $page->fill('@inbox-reply-input', '@fan.bsky.social thanks!');
    waitForState($page, '@inbox-reply-send', '!element.disabled');
    $page->assertEnabled('@inbox-reply-send');

    onElement($page, '@inbox-reply-send', 'element.click()');
    onElement($page, '@inbox-resolve', 'element.click()');

    waitForState($page, '@inbox-resolve', "element.dataset.resolved === 'true' && !element.disabled");
    waitFor($page, '@inbox-outbound-message');
    $page->assertVisible('@inbox-outbound-message')->assertAttribute('@inbox-resolve', 'data-resolved', 'true');
    expect(outboundBodies())->toBe(['@fan.bsky.social thanks!'])
        ->and($this->comment->fresh()->resolved_at)->not->toBeNull();
    $page->assertNoJavaScriptErrors();
});

test('resolving a card in the List view keeps every page loaded and updates the card in place', function (): void {
    config()->set('app.pagination.default', 2);
    createSecondInboxConversation($this->conversation, 'Second post')->update(['last_message_at' => now()->subHour()]);
    createSecondInboxConversation($this->conversation, 'Third post')->update(['last_message_at' => now()->subHours(2)]);
    InboxMessage::query()->where('inbox_conversation_id', '!=', $this->conversation->id)->get()
        ->each(fn (InboxMessage $message, int $index) => $message->update(['platform_created_at' => now()->subHours($index + 1)]));

    $page = visit(route('app.inbox.list.index', ['status' => 'all', 'sort' => 'newest']));

    waitForCount($page, '@inbox-comment-card', 3);

    $resolve = "[data-testid=\"inbox-comment-card-{$this->comment->id}\"] [data-testid=\"inbox-resolve\"]";
    waitForState($page, $resolve, inViewport());
    watchMatches($page, '@inbox-comment-card', 'cards');
    $page->click($resolve);
    waitForState($page, $resolve, "element.dataset.resolved === 'true' && !element.disabled");

    $page->assertAttribute($resolve, 'data-resolved', 'true')->assertCount('@inbox-comment-card', 3)->assertNoJavaScriptErrors();
    expect(watchedMatches($page, 'cards')['fewest'])->toBe(3);
    expect($this->comment->fresh()->resolved_at)->not->toBeNull();
});

test('a conversation that was not loaded joins the top of the List view without starting it over', function (): void {
    config()->set('app.pagination.default', 2);
    createSecondInboxConversation($this->conversation, 'Second post')->update(['last_message_at' => now()->subHour()]);
    createSecondInboxConversation($this->conversation, 'Third post')->update(['last_message_at' => now()->subHours(2)]);
    InboxMessage::query()->where('inbox_conversation_id', '!=', $this->conversation->id)->get()
        ->each(fn (InboxMessage $message, int $index) => $message->update(['platform_created_at' => now()->subHours($index + 1)]));

    $page = visit(route('app.inbox.list.index', ['status' => 'all', 'sort' => 'newest']));

    waitForCount($page, '@inbox-comment-card', 3);

    watchMatches($page, '@inbox-comment-card', 'cards');
    $fresh = createSecondInboxConversation($this->conversation, 'Fresh post');
    InboxMessage::query()->where('inbox_conversation_id', $fresh->id)->update(['platform_created_at' => now()->addMinute()]);
    broadcastToPage($page, "workspace.{$this->conversation->workspace_id}", 'inbox.updated', ['conversation_id' => $fresh->id]);

    waitForText($page, '@inbox-comment-card:first-child', 'Fresh post');
    waitForState($page, '@inbox-comments-count', "element.textContent.trim() === '4'");
    $page->assertCount('@inbox-comment-card', 4)->assertNoJavaScriptErrors();
    expect(watchedMatches($page, 'cards')['fewest'])->toBe(3);
});

test('sending a message keeps every loaded conversation in the Messages list', function (): void {
    config()->set('app.pagination.default', 2);
    $account = SocialAccount::factory()->instagram()->create([
        'workspace_id' => $this->conversation->workspace_id,
        'username' => 'brand',
        'token_expires_at' => null,
        'scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_insights', 'instagram_business_manage_comments', 'instagram_business_manage_messages'],
    ]);
    collect(['igsid-1', 'igsid-2', 'igsid-3'])->each(fn (string $participant, int $index) => UpsertInboxMessage::execute(
        $account,
        incomingDirectMessage("m{$index}", at: now()->subMinutes(10 + $index), participant: $participant),
    ));

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForCount($page, '@inbox-direct-message-item', 3);

    waitForState($page, '@inbox-direct-message-input', inViewport());
    $page->fill('@inbox-direct-message-input', 'Thanks for writing!');
    waitForState($page, '@inbox-direct-message-send', '!element.disabled');
    watchMatches($page, '@inbox-direct-message-item', 'conversations');
    $page->click('@inbox-direct-message-send');
    waitForState($page, '@inbox-direct-message-message[data-direction="outbound"]', "element.dataset.status === 'sending'");
    waitForState($page, '@inbox-direct-message-input', "element.value === ''");

    $page->assertValue('@inbox-direct-message-input', '')->assertCount('@inbox-direct-message-item', 3)->assertNoJavaScriptErrors();
    expect(watchedMatches($page, 'conversations')['fewest'])->toBe(3);
});

test('an unsent direct message never shows its text in the conversation list', function (): void {
    $account = SocialAccount::factory()->instagram()->create([
        'workspace_id' => $this->conversation->workspace_id,
        'username' => 'brand',
        'token_expires_at' => null,
        'scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_insights', 'instagram_business_manage_comments', 'instagram_business_manage_messages'],
    ]);
    UpsertInboxMessage::execute($account, incomingDirectMessage('m1', at: now()->subHour()));
    $conversation = InboxConversation::query()->where('social_account_id', $account->id)->sole();
    InboxMessage::query()->where('inbox_conversation_id', $conversation->id)->update(['body' => 'Secret text', 'removed_at' => now()]);

    $page = visit(route('app.inbox.index', ['tab' => 'messages']));

    waitForText($page, "@inbox-direct-message-card-{$conversation->id} @inbox-direct-message-card-preview", __('inbox.direct_messages.removed'));
    $page->assertSeeIn("@inbox-direct-message-card-{$conversation->id}", __('inbox.direct_messages.removed'))
        ->assertDontSeeIn("@inbox-direct-message-card-{$conversation->id}", 'Secret text')
        ->assertNoJavaScriptErrors();
});

test('a link a network sent that is not http(s) is never rendered', function (): void {
    $this->comment->update(['platform_url' => 'javascript:alert(1)']);
    $this->conversation->update(['subject_url' => 'javascript:alert(2)']);

    $page = visit(route('app.inbox.conversations.show', $this->conversation));

    waitFor($page, '@inbox-comment-footer');
    $page->assertVisible('@inbox-comment-footer')
        ->assertMissing('@inbox-comment-view')
        ->assertMissing('@inbox-subject-link')
        ->assertNoJavaScriptErrors();
    expect(elementsMap($page, '[href]', "element.getAttribute('href')"))->each->not->toStartWith('javascript:');
});

test('an instagram-only filter keeps full post cards that show their text', function (): void {
    $account = SocialAccount::factory()->instagram()->create([
        'workspace_id' => $this->conversation->workspace_id,
        'username' => 'brand',
        'token_expires_at' => null,
        'scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_insights', 'instagram_business_manage_comments'],
    ]);
    $post = InboxConversation::factory()->create([
        'social_account_id' => $account->id,
        'subject_text' => 'Sunset reel',
        'subject_media' => [['type' => 'image', 'path' => 'inbox/sunset.jpg']],
    ]);
    InboxMessage::factory()->for($post, 'conversation')->create(['body' => 'Wow']);
    RecountInboxConversation::execute($post);

    $page = visit(route('app.inbox.index', ['channels' => [$account->id]]));

    waitForText($page, "@inbox-post-card-{$post->id}", 'Sunset reel');
    $page->assertSeeIn("@inbox-post-card-{$post->id}", 'Sunset reel')->assertNoJavaScriptErrors();
});

test('news from another tab only refreshes the counts and leaves the list as it is', function (): void {
    $page = visit(route('app.inbox.list.index'));

    waitForCount($page, '@inbox-comment-card', 1);
    $other = createSecondInboxConversation($this->conversation, 'Elsewhere');
    broadcastToPage($page, "workspace.{$this->conversation->workspace_id}", 'inbox.updated', ['conversation_id' => $other->id, 'kind' => 'mention', 'channel_id' => $other->social_account_id]);
    waitForState($page, '@inbox-comments-count', "element.textContent.trim() === '2'");
    letPageRun($page, 500);
    $page->assertCount('@inbox-comment-card', 1)->assertDontSeeIn('@inbox-feed', 'Elsewhere');

    broadcastToPage($page, "workspace.{$this->conversation->workspace_id}", 'inbox.updated', ['conversation_id' => $other->id, 'kind' => 'comment', 'channel_id' => $other->social_account_id]);
    waitForText($page, '@inbox-feed', 'Elsewhere');
    $page->assertCount('@inbox-comment-card', 2)->assertNoJavaScriptErrors();
});

test('news from a channel outside the filter only refreshes the counts', function (): void {
    $channel = $this->conversation->socialAccount;
    $otherChannel = SocialAccount::factory()->create([
        'workspace_id' => $channel->workspace_id,
        'platform' => $channel->platform,
        'scopes' => $channel->scopes,
        'token_expires_at' => null,
    ]);

    $page = visit(route('app.inbox.list.index', ['channels' => [$channel->id]]));

    waitForCount($page, '@inbox-comment-card', 1);
    waitForState($page, '@sidebar-inbox-count', "element.textContent.trim() === '1'");
    recordInboxPartialReloads($page);
    $other = InboxConversation::factory()->create([
        'social_account_id' => $otherChannel->id,
        'workspace_id' => $channel->workspace_id,
        'subject_text' => 'Elsewhere',
        'last_message_at' => now(),
    ]);
    InboxMessage::factory()->for($other, 'conversation')->create(['body' => 'From the other channel', 'platform_created_at' => now()]);
    RecountInboxConversation::execute($other);
    broadcastToPage($page, "workspace.{$channel->workspace_id}", 'inbox.updated', ['conversation_id' => $other->id, 'kind' => 'comment', 'channel_id' => $otherChannel->id]);

    waitForState($page, '@sidebar-inbox-count', "element.textContent.trim() === '2'");
    letPageRun($page, 500);
    expect($page->script("window.__inboxPartialReloads.some((keys) => keys.includes('liveMessages'))"))->toBeFalse();
    $page->assertCount('@inbox-comment-card', 1)
        ->assertDontSeeIn('@inbox-feed', 'From the other channel')
        ->assertNoJavaScriptErrors();
});

test('the first comment on an open post that had none shows in place', function (): void {
    $quiet = Post::factory()->forAccount($this->conversation->socialAccount)->published()->create(['content' => '<p>Quiet launch</p>']);

    $page = visit(route('app.inbox.index', ['posts' => 'all', 'post' => $quiet->id]));

    waitForState($page, '@inbox-post-no-comments', inViewport());
    $started = InboxConversation::factory()->linkedTo($quiet)->create(['last_message_at' => now()]);
    InboxMessage::factory()->for($started, 'conversation')->create(['body' => 'First!', 'platform_created_at' => now()]);
    RecountInboxConversation::execute($started);
    broadcastToPage($page, "workspace.{$this->conversation->workspace_id}", 'inbox.updated', ['conversation_id' => $started->id, 'kind' => 'comment', 'channel_id' => $started->social_account_id, 'post_id' => $quiet->id]);

    waitForText($page, '@inbox-comment-card', 'First!');
    waitForGone($page, '@inbox-post-no-comments');
    $page->assertNoJavaScriptErrors();
});

test('news without a conversation reloads the lists and counts and keeps the open post', function (): void {
    createSecondInboxConversation($this->conversation, 'Second post')->update(['last_message_at' => now()->addMinute()]);

    $page = visit(route('app.inbox.conversations.show', $this->conversation));

    waitForState($page, '@inbox-comments-count', "element.textContent.trim() === '2'");
    InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Fresh comment', 'platform_created_at' => now()->addSeconds(5)]);
    RecountInboxConversation::execute($this->conversation);
    broadcastToPage($page, "workspace.{$this->conversation->workspace_id}", 'inbox.updated', ['conversation_id' => null]);

    waitForState($page, '@inbox-comments-count', "element.textContent.trim() === '3'");
    waitForText($page, '@inbox-conversation', 'Fresh comment');
    waitForState($page, "@inbox-post-card-{$this->conversation->id}", "element.getAttribute('aria-current') === 'true'");
    $page->assertSeeIn('@inbox-subject-card', 'My launch post')->assertNoJavaScriptErrors();
});

test('news about a card already loaded in the List view updates that card in place', function (): void {
    $page = visit(route('app.inbox.list.index', ['status' => 'all', 'sort' => 'newest']));

    waitForCount($page, '@inbox-comment-card', 1);
    watchMatches($page, '@inbox-comment-card', 'cards');
    InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create([
        'parent_id' => $this->comment->id,
        'root_id' => $this->comment->id,
        'body' => 'Answered from the app',
        'platform_created_at' => now()->addSeconds(5),
    ]);
    RecountInboxConversation::execute($this->conversation);
    broadcastToPage($page, "workspace.{$this->conversation->workspace_id}", 'inbox.updated', ['conversation_id' => $this->conversation->id, 'kind' => 'comment', 'channel_id' => $this->conversation->social_account_id]);

    waitForText($page, "@inbox-comment-card-{$this->comment->id}", 'Answered from the app');
    $page->assertCount('@inbox-comment-card', 1)->assertNoJavaScriptErrors();
    expect(watchedMatches($page, 'cards')['fewest'])->toBe(1);
});

test('under unanswered first a post with new comments goes to the top and a post answered elsewhere stays where it is', function (): void {
    $second = createSecondInboxConversation($this->conversation);
    InboxMessage::query()->where('inbox_conversation_id', $second->id)->update(['platform_created_at' => now()->subHour()]);
    RecountInboxConversation::execute($second);

    $page = visit(route('app.inbox.index'));

    waitFor($page, "@inbox-post-item:first-child @inbox-post-card-{$this->conversation->id}");
    InboxMessage::factory()->for($second, 'conversation')->create(['body' => 'Another one', 'platform_created_at' => now()->addMinute()]);
    RecountInboxConversation::execute($second);
    broadcastToPage($page, "workspace.{$this->conversation->workspace_id}", 'inbox.updated', ['conversation_id' => $second->id, 'kind' => 'comment', 'channel_id' => $second->social_account_id]);
    waitFor($page, "@inbox-post-item:first-child @inbox-post-card-{$second->id}");

    $this->comment->update(['answered_at' => now()]);
    InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create([
        'parent_id' => $this->comment->id,
        'root_id' => $this->comment->id,
        'body' => 'Answered on the network',
        'platform_created_at' => now()->addMinutes(2),
    ]);
    RecountInboxConversation::execute($this->conversation);
    broadcastToPage($page, "workspace.{$this->conversation->workspace_id}", 'inbox.updated', ['conversation_id' => $this->conversation->id, 'kind' => 'comment', 'channel_id' => $this->conversation->social_account_id]);

    waitFor($page, "@inbox-post-item:nth-child(2) @inbox-post-card-{$this->conversation->id} @inbox-post-card-answered");
    waitFor($page, "@inbox-post-item:first-child @inbox-post-card-{$second->id}");
    $page->assertCount('@inbox-post-item', 2)->assertNoJavaScriptErrors();
});

test('under the unanswered filter a post resolved elsewhere leaves the list', function (): void {
    $second = createSecondInboxConversation($this->conversation);

    $page = visit(route('app.inbox.index', ['status' => 'unanswered']));

    waitForCount($page, '@inbox-post-item', 2);
    resolveInboxConversationElsewhere($page, $this->conversation);

    waitForGone($page, "@inbox-post-card-{$this->conversation->id}");
    $page->assertCount('@inbox-post-item', 1)
        ->assertPresent("@inbox-post-card-{$second->id}")
        ->assertNoJavaScriptErrors();
});

test('a post resolved elsewhere leaves the list when the open post lands right after its row', function (): void {
    $second = createSecondInboxConversation($this->conversation);

    $page = visit(route('app.inbox.index', ['status' => 'unanswered']));

    waitForCount($page, '@inbox-post-item', 2);
    holdInboxReloadResponses($page, ['liveConversation', 'conversation']);
    resolveInboxConversationElsewhere($page, $this->conversation);
    releaseHeldResponses($page);

    waitForGone($page, "@inbox-post-card-{$this->conversation->id}");
    $page->assertCount('@inbox-post-item', 1)
        ->assertPresent("@inbox-post-card-{$second->id}")
        ->assertNoJavaScriptErrors();
});

test('two posts resolved elsewhere at once both leave the list', function (): void {
    $second = createSecondInboxConversation($this->conversation);
    $third = createSecondInboxConversation($this->conversation, 'Third post');

    $page = visit(route('app.inbox.index', ['status' => 'unanswered']));

    waitForCount($page, '@inbox-post-item', 3);
    holdInboxReloadResponses($page, ['liveConversation', 'liveConversation']);
    resolveInboxConversationElsewhere($page, $this->conversation);
    resolveInboxConversationElsewhere($page, $second);
    releaseHeldResponses($page);

    waitForCount($page, '@inbox-post-item', 1);
    $page->assertPresent("@inbox-post-card-{$third->id}")->assertNoJavaScriptErrors();
});

test('a new post joins the top of the list when the counts land right after its row', function (): void {
    $page = visit(route('app.inbox.index', ['status' => 'all', 'sort' => 'newest']));

    waitForCount($page, '@inbox-post-item', 1);
    holdInboxReloadResponses($page, ['liveConversation', 'inboxCounts']);
    $fresh = createSecondInboxConversation($this->conversation, 'Fresh post');
    InboxMessage::query()->where('inbox_conversation_id', $fresh->id)->update(['platform_created_at' => now()->addMinute()]);
    RecountInboxConversation::execute($fresh);
    broadcastInboxUpdate($page, $fresh);
    releaseHeldResponses($page);

    waitFor($page, "@inbox-post-item:first-child @inbox-post-card-{$fresh->id}");
    $page->assertCount('@inbox-post-item', 2)->assertNoJavaScriptErrors();
});

test('a comment resolved elsewhere leaves the List view when the counts land right after its card', function (): void {
    $second = createSecondInboxConversation($this->conversation);
    $secondComment = InboxMessage::query()->where('inbox_conversation_id', $second->id)->sole();

    $page = visit(route('app.inbox.list.index', ['status' => 'unanswered']));

    waitForCount($page, '@inbox-comment-card', 2);
    holdInboxReloadResponses($page, ['liveMessages', 'inboxCounts']);
    resolveInboxConversationElsewhere($page, $this->conversation);
    releaseHeldResponses($page);

    waitForGone($page, "@inbox-comment-card-{$this->comment->id}");
    $page->assertCount('@inbox-comment-card', 1)
        ->assertPresent("@inbox-comment-card-{$secondComment->id}")
        ->assertNoJavaScriptErrors();
});

test('a new comment joins the top of the List view when the counts land right after its card', function (): void {
    $page = visit(route('app.inbox.list.index', ['status' => 'all', 'sort' => 'newest']));

    waitForCount($page, '@inbox-comment-card', 1);
    holdInboxReloadResponses($page, ['liveMessages', 'inboxCounts']);
    $fresh = createSecondInboxConversation($this->conversation, 'Fresh post');
    InboxMessage::query()->where('inbox_conversation_id', $fresh->id)->update(['platform_created_at' => now()->addMinute()]);
    broadcastInboxUpdate($page, $fresh);
    releaseHeldResponses($page);

    waitForText($page, '@inbox-comment-card:first-child', 'Fresh post');
    $page->assertCount('@inbox-comment-card', 2)->assertNoJavaScriptErrors();
});

test('a comment resolved here leaves the List view when news of another card lands right after it', function (): void {
    $second = createSecondInboxConversation($this->conversation);
    $secondComment = InboxMessage::query()->where('inbox_conversation_id', $second->id)->sole();
    $resolve = "[data-testid=\"inbox-comment-card-{$this->comment->id}\"] [data-testid=\"inbox-resolve\"]";

    $page = visit(route('app.inbox.list.index', ['status' => 'unanswered']));

    waitForCount($page, '@inbox-comment-card', 2);
    waitForState($page, $resolve, inViewport());
    holdInboxReloadResponses($page, ['messages', 'liveMessages']);
    $page->click($resolve);
    broadcastInboxUpdate($page, $second);
    releaseHeldResponses($page);

    waitForGone($page, "@inbox-comment-card-{$this->comment->id}");
    $page->assertCount('@inbox-comment-card', 1)
        ->assertPresent("@inbox-comment-card-{$secondComment->id}")
        ->assertNoJavaScriptErrors();
});

test('under the unanswered filter a comment resolved elsewhere leaves the List view', function (): void {
    $second = createSecondInboxConversation($this->conversation);
    $secondComment = InboxMessage::query()->where('inbox_conversation_id', $second->id)->sole();

    $page = visit(route('app.inbox.list.index', ['status' => 'unanswered']));

    waitForCount($page, '@inbox-comment-card', 2);
    resolveInboxConversationElsewhere($page, $this->conversation);

    waitForGone($page, "@inbox-comment-card-{$this->comment->id}");
    $page->assertCount('@inbox-comment-card', 1)
        ->assertPresent("@inbox-comment-card-{$secondComment->id}")
        ->assertNoJavaScriptErrors();
});

test('under oldest first a new post joins the end once every page is loaded', function (): void {
    createSecondInboxConversation($this->conversation)->update(['last_message_at' => now()->subHour()]);
    InboxMessage::query()->where('inbox_conversation_id', '!=', $this->conversation->id)->update(['platform_created_at' => now()->subHour()]);

    $page = visit(route('app.inbox.index', ['sort' => 'oldest']));

    waitFor($page, "@inbox-post-item:last-child @inbox-post-card-{$this->conversation->id}");
    $fresh = createSecondInboxConversation($this->conversation, 'Fresh post');
    InboxMessage::query()->where('inbox_conversation_id', $fresh->id)->update(['platform_created_at' => now()->addMinute()]);
    RecountInboxConversation::execute($fresh);
    broadcastToPage($page, "workspace.{$this->conversation->workspace_id}", 'inbox.updated', ['conversation_id' => $fresh->id, 'kind' => 'comment', 'channel_id' => $fresh->social_account_id]);

    waitFor($page, "@inbox-post-item:last-child @inbox-post-card-{$fresh->id}");
    $page->assertCount('@inbox-post-item', 3)->assertNoJavaScriptErrors();
});

test('under oldest first a new post waits for the pages still to load', function (): void {
    config()->set('app.pagination.default', 2);
    foreach (range(1, 24) as $hoursAgo) {
        $older = createSecondInboxConversation($this->conversation, "Older post {$hoursAgo}");
        InboxMessage::query()->where('inbox_conversation_id', $older->id)->update(['platform_created_at' => now()->subHours($hoursAgo)]);
        RecountInboxConversation::execute($older);
    }

    $page = visit(route('app.inbox.index', ['sort' => 'oldest']));

    waitForText($page, '@inbox-post-item:first-child', 'Older post 24');
    waitForState($page, '@sidebar-inbox-count', "element.textContent.trim() === '25'");
    recordInboxPartialReloads($page);
    $fresh = createSecondInboxConversation($this->conversation, 'Fresh post');
    InboxMessage::query()->where('inbox_conversation_id', $fresh->id)->update(['platform_created_at' => now()->addMinute()]);
    RecountInboxConversation::execute($fresh);
    broadcastToPage($page, "workspace.{$this->conversation->workspace_id}", 'inbox.updated', ['conversation_id' => $fresh->id, 'kind' => 'comment', 'channel_id' => $fresh->social_account_id]);

    waitForState($page, '@sidebar-inbox-count', "element.textContent.trim() === '26'");
    waitForCondition($page, "window.__inboxPartialReloads.some((keys) => keys.includes('liveConversation'))");
    letPageRun($page, 500);
    $page->assertMissing("@inbox-post-card-{$fresh->id}")
        ->assertMissing("@inbox-post-card-{$this->conversation->id}")
        ->assertNoJavaScriptErrors();
});

test('news from another channel on a channel inbox only refreshes the counts', function (): void {
    $channel = $this->conversation->socialAccount;
    $otherChannel = SocialAccount::factory()->create([
        'workspace_id' => $channel->workspace_id,
        'platform' => $channel->platform,
        'scopes' => $channel->scopes,
        'token_expires_at' => null,
    ]);

    $page = visit(route('app.channels.inbox', $channel));

    waitForCount($page, '@inbox-post-item', 1);
    waitForState($page, '@sidebar-inbox-count', "element.textContent.trim() === '1'");
    recordInboxPartialReloads($page);
    $other = InboxConversation::factory()->create([
        'social_account_id' => $otherChannel->id,
        'workspace_id' => $channel->workspace_id,
        'subject_text' => 'Elsewhere',
        'last_message_at' => now(),
    ]);
    InboxMessage::factory()->for($other, 'conversation')->create(['body' => 'From the other channel', 'platform_created_at' => now()]);
    RecountInboxConversation::execute($other);
    broadcastToPage($page, "workspace.{$channel->workspace_id}", 'inbox.updated', ['conversation_id' => $other->id, 'kind' => 'comment', 'channel_id' => $otherChannel->id]);

    waitForState($page, '@sidebar-inbox-count', "element.textContent.trim() === '2'");
    letPageRun($page, 500);
    expect($page->script("window.__inboxPartialReloads.some((keys) => keys.includes('liveConversation') || keys.includes('liveMessages'))"))->toBeFalse();
    $page->assertCount('@inbox-post-item', 1)
        ->assertMissing("@inbox-post-card-{$other->id}")
        ->assertNoJavaScriptErrors();
});

test('a steady stream of news still reloads the changed card before the stream stops', function (): void {
    $page = visit(route('app.inbox.list.index'));

    waitForCount($page, '@inbox-comment-card', 1);
    recordInboxPartialReloads($page);
    $channel = json_encode("private-workspace.{$this->conversation->workspace_id}");
    $payload = json_encode(['conversation_id' => $this->conversation->id, 'kind' => 'comment', 'channel_id' => $this->conversation->social_account_id]);
    waitForCondition($page, "Boolean(window.Pusher.instances[0]?.channel({$channel}))");

    $page->script(<<<JS
        (() => {
            const channel = window.Pusher.instances[0].channel({$channel});
            let sent = 0;
            window.__reloadedDuringStream = false;
            window.__streamEnded = false;
            const timer = setInterval(() => {
                window.__reloadedDuringStream ||= window.__inboxPartialReloads.some((keys) => keys.includes('liveMessages'));
                if (sent === 15) {
                    clearInterval(timer);
                    window.__streamEnded = true;
                    return;
                }
                channel.emit('inbox.updated', {$payload});
                sent++;
            }, 400);
        })()
    JS);

    waitForCondition($page, 'window.__streamEnded === true');
    expect($page->script('window.__reloadedDuringStream'))->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

test('a card read for the filters before they changed never joins the list of the new filters', function (): void {
    $resolved = createSecondInboxConversation($this->conversation, 'Resolved post');
    InboxMessage::query()->where('inbox_conversation_id', $resolved->id)->update(['resolved_at' => now(), 'platform_created_at' => now()->subHour()]);
    RecountInboxConversation::execute($resolved);

    $page = visit(route('app.inbox.list.index', ['sort' => 'newest']));

    waitForCount($page, '@inbox-comment-card', 2);
    holdInboxPartialReloads($page, 'liveMessages');
    $fresh = createSecondInboxConversation($this->conversation, 'Fresh post');
    InboxMessage::query()->where('inbox_conversation_id', $fresh->id)->update(['platform_created_at' => now()->addMinute()]);
    broadcastToPage($page, "workspace.{$this->conversation->workspace_id}", 'inbox.updated', ['conversation_id' => $fresh->id, 'kind' => 'comment', 'channel_id' => $this->conversation->social_account_id]);
    waitForCondition($page, 'window.__heldRequests.length > 0');

    $page->click('@inbox-status-filter');
    waitForState($page, '@inbox-status-resolved', inViewport());
    $page->click('@inbox-status-resolved');
    waitForCondition($page, "location.search.includes('status=resolved')");
    waitForCount($page, '@inbox-comment-card', 1);

    releaseHeldRequests($page);
    waitForCondition($page, 'window.__heldRequestsDone === 1');
    letPageRun($page, 300);
    $page->assertCount('@inbox-comment-card', 1)
        ->assertSeeIn('@inbox-feed', 'Resolved post')
        ->assertDontSeeIn('@inbox-feed', 'Fresh post')
        ->assertNoJavaScriptErrors();
});

test('a card resolved here right before the filters change brings no card of the old filters to the new list', function (): void {
    createSecondInboxConversation($this->conversation);
    $resolve = "[data-testid=\"inbox-comment-card-{$this->comment->id}\"] [data-testid=\"inbox-resolve\"]";

    $page = visit(route('app.inbox.list.index', ['status' => 'unanswered']));

    waitForCount($page, '@inbox-comment-card', 2);
    waitForState($page, $resolve, inViewport());
    holdInboxReloadResponses($page, ['messages']);
    $page->click($resolve);
    waitForCondition($page, 'window.__heldResponses[0].deliver !== null');

    $page->click('@inbox-status-filter');
    waitForState($page, '@inbox-status-resolved', inViewport());
    $page->click('@inbox-status-resolved');
    waitForCondition($page, "location.search.includes('status=resolved')");
    waitForCount($page, '@inbox-comment-card', 1);

    releaseHeldResponses($page);
    letPageRun($page, 300);
    $page->assertCount('@inbox-comment-card', 1)
        ->assertPresent("@inbox-comment-card-{$this->comment->id}")
        ->assertNoJavaScriptErrors();
});

test('a post read for the filters before they changed never joins the By post list of the new filters', function (): void {
    $resolved = createSecondInboxConversation($this->conversation, 'Resolved post');
    InboxMessage::query()->where('inbox_conversation_id', $resolved->id)->update(['resolved_at' => now(), 'platform_created_at' => now()->subHour()]);
    RecountInboxConversation::execute($resolved);

    $page = visit(route('app.inbox.index', ['sort' => 'newest']));

    waitFor($page, "@inbox-post-card-{$this->conversation->id}");
    holdInboxPartialReloads($page, 'liveConversation');
    $fresh = createSecondInboxConversation($this->conversation, 'Fresh post');
    $fresh->update(['last_message_at' => now()->addMinute()]);
    broadcastToPage($page, "workspace.{$this->conversation->workspace_id}", 'inbox.updated', ['conversation_id' => $fresh->id, 'kind' => 'comment', 'channel_id' => $this->conversation->social_account_id]);
    waitForCondition($page, 'window.__heldRequests.length > 0');

    $page->click('@inbox-status-filter');
    waitForState($page, '@inbox-status-resolved', inViewport());
    $page->click('@inbox-status-resolved');
    waitForCondition($page, "location.search.includes('status=resolved')");
    waitFor($page, "@inbox-post-card-{$resolved->id}");
    waitForGone($page, "@inbox-post-card-{$this->conversation->id}");

    releaseHeldRequests($page);
    waitForCondition($page, 'window.__heldRequestsDone === 1');
    letPageRun($page, 300);
    $page->assertMissing("@inbox-post-card-{$fresh->id}")
        ->assertPresent("@inbox-post-card-{$resolved->id}")
        ->assertNoJavaScriptErrors();
});

test('a reply sent while news of the open post loads still marks the comments that arrived', function (): void {
    $page = visit(route('app.inbox.conversations.show', $this->conversation));

    waitForState($page, '@inbox-reply-input', "element.value === '@fan.bsky.social '");
    holdInboxPartialReloads($page, 'conversationMessages');
    InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Brand new comment', 'platform_created_at' => now()->addMinute()]);
    RecountInboxConversation::execute($this->conversation);
    broadcastToPage($page, "workspace.{$this->conversation->workspace_id}", 'inbox.updated', ['conversation_id' => $this->conversation->id, 'kind' => 'comment', 'channel_id' => $this->conversation->social_account_id]);
    waitForCondition($page, 'window.__heldRequests.length === 1');

    $page->fill('@inbox-reply-input', '@fan.bsky.social thanks!');
    waitForState($page, '@inbox-reply-send', '!element.disabled');
    $page->click('@inbox-reply-send');
    waitForCondition($page, 'window.__heldRequests.length === 2');
    releaseHeldRequests($page);

    waitForText($page, '@inbox-conversation-items', 'Brand new comment');
    waitFor($page, '@inbox-new-comments-divider');
    waitFor($page, '@inbox-outbound-message');
    $page->assertNoJavaScriptErrors();
});

test('news of the open post arriving while an older card reloads after a resolve still updates that card', function (): void {
    config(['app.pagination.default' => 2]);
    InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Second comment', 'platform_created_at' => now()->subHour()]);
    $oldest = InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Oldest comment', 'platform_created_at' => now()->subHours(2)]);
    RecountInboxConversation::execute($this->conversation);
    $resolve = "@inbox-comment-card-{$oldest->id} @inbox-resolve";

    $page = visit(route('app.inbox.conversations.show', $this->conversation))->resize(1280, 1600);

    waitForState($page, $resolve, "element.dataset.resolved === 'false'");
    holdInboxPartialReloads($page, 'conversationMessages');
    onElement($page, $resolve, 'element.click()');
    releaseHeldRequests($page);
    waitForCondition($page, 'window.__heldRequests.length === 1');

    broadcastToPage($page, "workspace.{$this->conversation->workspace_id}", 'inbox.updated', ['conversation_id' => $this->conversation->id, 'kind' => 'comment', 'channel_id' => $this->conversation->social_account_id]);
    waitForCondition($page, 'window.__heldRequests.length === 2');
    releaseHeldRequests($page);

    waitForState($page, $resolve, "element.dataset.resolved === 'true'");
    expect($oldest->fresh()->resolved_at)->not->toBeNull();
    $page->assertNoJavaScriptErrors();
});
