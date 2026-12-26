<?php

declare(strict_types=1);

use App\Actions\Inbox\RecountInboxConversation;
use App\Dto\Inbox\ReplyTarget\InstagramReplyTarget;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\MessageDirection;
use App\Enums\SocialAccount\Status;
use App\Jobs\Inbox\SendOutboundInboxMessage;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Analytics\YouTubeScopes;
use App\Support\Inbox\PlatformIdHash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;

beforeEach(function (): void {
    Queue::fake();
    setInboxNetworksEnabled(true);
    $this->conversation = InboxConversation::factory()->create(['subject_text' => 'My launch post']);
    $this->comment = InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Love it', 'author_username' => 'fan.bsky.social']);
    RecountInboxConversation::execute($this->conversation);
    $this->user = $this->conversation->workspace->owner;
    $this->user->update(['current_workspace_id' => $this->conversation->workspace_id]);
    connectAiTo($this->user->fresh());
    $this->actingAs($this->user->fresh());
});

test('a reply sent from the inbox shows as sending and is queued', function (): void {
    $page = visit(route('app.inbox.index'));

    waitForText($page, "@inbox-post-card-{$this->conversation->id}", 'My launch post');
    waitForText($page, '@inbox-message-body', 'Love it');
    waitForState($page, '@inbox-reply-input', "element.value === '@fan.bsky.social '");
    $page->assertValue('@inbox-reply-input', '@fan.bsky.social ');

    waitForState($page, '@inbox-reply-send', inViewport());
    $page->fill('@inbox-reply-input', '@fan.bsky.social thanks!')->click('@inbox-reply-send');

    waitForState($page, '@inbox-outbound-message', "element.dataset.status === 'sending'");
    expect(InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->value('body'))->toBe('@fan.bsky.social thanks!');
    Queue::assertPushed(SendOutboundInboxMessage::class);
    $page->assertNoJavaScriptErrors();
});

test('a reply refused for its comment says why under the reply box', function (): void {
    $page = visit(route('app.inbox.index'));
    waitForState($page, '@inbox-reply-input', "element.value === '@fan.bsky.social '");
    $this->comment->update(['removed_at' => now()]);

    waitForState($page, '@inbox-reply-send', inViewport());
    $page->fill('@inbox-reply-input', '@fan.bsky.social thanks!')->click('@inbox-reply-send');

    waitForText($page, '@inbox-reply-error', __('inbox.errors.not_replyable'));
    $page->assertNoJavaScriptErrors();
    Queue::assertNotPushed(SendOutboundInboxMessage::class);
});

test('resolve and undo update the open count', function (): void {
    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-comments-count', "element.textContent.trim() === '1'");
    waitForState($page, '@inbox-resolve', inViewport());
    $page->click('@inbox-resolve');
    waitForState($page, '@inbox-comments-count', "element.textContent.trim() === '0'");
    $page->assertSeeIn('@inbox-comments-count', '0');
    expect($this->comment->fresh()->resolved_at)->not->toBeNull();

    waitForState($page, '@inbox-resolve', "element.dataset.resolved === 'true' && !element.disabled");
    waitForState($page, '@inbox-resolve', inViewport());
    $page->click('@inbox-resolve');
    waitForState($page, '@inbox-comments-count', "element.textContent.trim() === '1'");
    $page->assertSeeIn('@inbox-comments-count', '1')->assertNoJavaScriptErrors();

    expect($this->comment->fresh()->resolved_at)->toBeNull();
});

test('switching to the list view shows the comment feed', function (): void {
    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-view-list', inViewport());
    $page->click('@inbox-view-list');
    waitForPath($page, route('app.inbox.list.index', absolute: false));
    waitForText($page, '@inbox-comment-card', 'Love it');
    waitForText($page, '@inbox-comment-card', 'My launch post');
    $page->assertNoJavaScriptErrors();
});

test('on mobile the posts panel takes the place of the conversation and picks a post', function (): void {
    $second = createSecondInboxConversation($this->conversation);

    $page = visit(route('app.inbox.index'))->resize(390, 844);

    waitForState($page, '@inbox-post-navigator', inViewport());
    $page->assertMissing('@inbox-post-list');

    $page->click('@inbox-posts-show');
    waitForState($page, '@inbox-post-list', inViewport());
    waitForGone($page, '@inbox-post-navigator');
    waitForState($page, '@inbox-conversation-column', 'element.getBoundingClientRect().height === 0');

    $page->click("@inbox-post-card-{$second->id}");
    waitForText($page, '@inbox-subject-card', 'Second post');
    waitForState($page, '@inbox-post-navigator', inViewport());
    waitForState($page, '@inbox-post-list', 'element.getBoundingClientRect().height === 0');

    $page->click('@inbox-posts-show');
    waitForState($page, "@inbox-post-card-{$second->id}", "element.getAttribute('aria-current') === 'true'");
    $page->click('@inbox-posts-hide');
    waitForState($page, '@inbox-post-navigator', inViewport());
    $page->assertMissing('@inbox-post-list')->assertNoJavaScriptErrors();
});

test('on mobile the post navigator moves between posts', function (): void {
    createSecondInboxConversation($this->conversation);

    $page = visit(route('app.inbox.index'))->resize(390, 844);

    waitForState($page, '@inbox-post-previous', 'element.disabled');
    waitForState($page, '@inbox-post-next', '!element.disabled');
    waitFor($page, '@inbox-subject-card');
    [$first] = elementsMap($page, '@inbox-subject-card', 'element.textContent.trim()');

    $page->click('@inbox-post-next');
    waitForState($page, '@inbox-post-previous', '!element.disabled');
    waitForState($page, '@inbox-post-next', 'element.disabled');
    waitForState($page, '@inbox-subject-card', 'element.textContent.trim() !== '.json_encode($first));

    $page->click('@inbox-post-previous');
    waitForState($page, '@inbox-post-previous', 'element.disabled');
    waitForState($page, '@inbox-subject-card', 'element.textContent.trim() === '.json_encode($first));
    $page->assertNoJavaScriptErrors();
});

test('picking a status updates the filter it was picked from', function (): void {
    $page = visit(route('app.inbox.index'));

    waitFor($page, '@inbox-status-filter');
    $page->click('@inbox-status-filter');
    waitForState($page, '@inbox-status-resolved', inViewport());
    $page->click('@inbox-status-resolved');
    waitForCondition($page, "location.search.includes('status=resolved')");
    waitForText($page, '@inbox-status-filter', __('inbox.filters.status.resolved'));
    $page->assertSeeIn('@inbox-status-filter', __('inbox.filters.status.resolved'))->assertNoJavaScriptErrors();
});

test('on mobile the tabs open in a bottom sheet', function (): void {
    $page = visit(route('app.inbox.index'))->resize(390, 844);

    waitForState($page, '@inbox-tab-menu', inViewport());
    $page->assertMissing('@inbox-tab-comments')->assertMissing('@inbox-status-filter');
    waitForState($page, '@inbox-filters @inbox-view-post', inViewport());
    waitForState($page, '@inbox-channel-filter', inViewport());
    waitForWebFonts($page);
    expect(elementsMap($page, '@inbox-channel-filter', 'element.innerText.trim()'))->toBe([''])
        ->and(elementsMap($page, '@inbox-tab-menu', "((clipped) => clipped.length > 0 && clipped.every((node) => node.scrollWidth <= node.clientWidth + 1))([element, ...element.querySelectorAll('*')].filter((node) => getComputedStyle(node).textOverflow === 'ellipsis'))"))->toBe([true]);

    $page->click('@inbox-tab-menu');
    waitForState($page, '@inbox-tab-sheet', inViewport());
    waitForState($page, '@inbox-tab-sheet', 'Math.round(element.getBoundingClientRect().bottom) === window.innerHeight');

    $page->click('@inbox-tab-sheet-comments');
    waitForGone($page, '@inbox-tab-sheet');
    $page->assertVisible('@inbox-tab-menu')->assertNoJavaScriptErrors();
});

test('resolving a comment in the unanswered list removes its card', function (): void {
    $page = visit(route('app.inbox.list.index', ['status' => 'unanswered']));

    waitFor($page, '@inbox-comment-card');
    waitForState($page, '@inbox-resolve', inViewport());
    $page->click('@inbox-resolve');
    waitForGone($page, '@inbox-comment-card');
    $page->assertNoJavaScriptErrors();

    expect($this->comment->fresh()->resolved_at)->not->toBeNull();
});

test('try again sends the same failed reply instead of a new one', function (): void {
    $failed = InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create([
        'parent_id' => $this->comment->id,
        'root_id' => $this->comment->id,
        'delivery_status' => DeliveryStatus::Failed,
        'delivery_error' => 'delivery_failed',
    ]);

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-message-failed-reason', __('inbox.errors.delivery_failed', ['network' => 'Bluesky']));
    $page->click('@inbox-message-retry');
    waitForState($page, '@inbox-outbound-message', "element.dataset.status === 'sending'");
    $page->assertAttribute('@inbox-outbound-message', 'data-status', 'sending')->assertNoJavaScriptErrors();

    expect($failed->fresh()->delivery_status)->toBe(DeliveryStatus::Sending)
        ->and(InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->count())->toBe(1);
    Queue::assertPushed(SendOutboundInboxMessage::class);
});

test('with no inbox channel connected the tabs stay and each tab shows its connect state', function (): void {
    InboxMessage::query()->delete();
    InboxConversation::query()->delete();
    SocialAccount::query()->delete();

    $page = visit(route('app.inbox.index'));

    waitFor($page, '@inbox-empty');
    $page->assertVisible('@inbox-filters')
        ->assertVisible('@inbox-tab-comments')
        ->assertVisible('@inbox-tab-mentions')
        ->assertVisible('@inbox-tab-messages')
        ->assertVisible('@inbox-listening-illustration-comments')
        ->assertVisible('@inbox-empty-connect')
        ->assertMissing('@inbox-filters-menu')
        ->assertMissing('@inbox-status-filter');
    waitForLayout($page, '@inbox-empty', '@inbox-filters', 'a.top >= b.bottom');

    $page->click('@inbox-tab-messages');
    waitFor($page, '@inbox-listening-illustration-messages');
    $page->assertSeeIn('@inbox-empty', __('inbox.empty.messages_title'))
        ->assertVisible('@inbox-tab-comments');

    $page->click('@inbox-tab-mentions');
    waitForPath($page, route('app.inbox.list.index', absolute: false));
    waitFor($page, '@inbox-listening-illustration-mentions');
    waitForText($page, '@inbox-empty', __('inbox.empty.mentions_title'));
    $page->assertVisible('@inbox-tab-comments')->assertNoJavaScriptErrors();
});

test('a connected channel without comments shows the listening state inside the inbox layout', function (): void {
    InboxMessage::query()->delete();
    InboxConversation::query()->delete();

    $page = visit(route('app.inbox.index'));

    waitFor($page, '@inbox-listening');
    $page->assertVisible('@inbox-view-list')
        ->assertVisible('@inbox-filters')
        ->assertVisible('@inbox-posts-empty')
        ->assertVisible('@inbox-listening-illustration-comments')
        ->assertMissing('@inbox-empty')
        ->assertNoJavaScriptErrors();

    waitForState($page, '@inbox-view-list', inViewport());
    $page->click('@inbox-view-list');
    waitForPath($page, route('app.inbox.list.index', absolute: false));
    waitFor($page, '@inbox-listening');
    $page->assertMissing('@inbox-caught-up')->assertNoJavaScriptErrors();
});

test('a new comment brings its post to the top of a newest-first list on its own, keeping the pages scrolled to', function (): void {
    $this->conversation->update(['last_message_at' => now()->subHour()]);
    $second = InboxConversation::factory()->create(['social_account_id' => $this->conversation->social_account_id, 'workspace_id' => $this->conversation->workspace_id]);
    InboxMessage::factory()->for($second, 'conversation')->create(['platform_created_at' => now()->subDays(2)]);
    RecountInboxConversation::execute($second);
    foreach (range(1, 10) as $index) {
        InboxConversation::factory()->create(['social_account_id' => $this->conversation->social_account_id, 'workspace_id' => $this->conversation->workspace_id, 'last_message_at' => now()->subDays(3)]);
    }

    $page = visit(route('app.inbox.index', ['sort' => 'newest']));

    waitFor($page, "@inbox-post-item:first-child @inbox-post-card-{$this->conversation->id}");
    watchMatches($page, '@inbox-post-item', 'posts');
    $loaded = elementsMap($page, '@inbox-post-item', 'element.dataset.testid');

    InboxMessage::factory()->for($second, 'conversation')->create(['platform_created_at' => now()]);
    RecountInboxConversation::execute($second);
    broadcastToPage($page, "workspace.{$this->conversation->workspace_id}", 'inbox.updated', ['conversation_id' => $second->id, 'kind' => 'comment', 'channel_id' => $second->social_account_id]);

    waitFor($page, "@inbox-post-item:first-child @inbox-post-card-{$second->id}");
    $page->assertCount('@inbox-post-item', count($loaded))
        ->assertScript("new URLSearchParams(location.search).has('live_conversation')", false)
        ->assertNoJavaScriptErrors();
    expect(watchedMatches($page, 'posts')['fewest'])->toBe(count($loaded));
});

function pickInboxPostsFilter(mixed $page, string $filter): void
{
    waitForState($page, '@inbox-all-posts', inViewport());
    $page->click('@inbox-all-posts');
    waitForOpen($page, '@inbox-posts-filter-menu');
    waitForState($page, '@inbox-posts-filter-menu', inViewport());
    waitForState($page, "@inbox-posts-filter-{$filter}", inViewport());
    $page->click("@inbox-posts-filter-{$filter}");
    waitForGone($page, '@inbox-posts-filter-menu');
    waitForText($page, '@inbox-all-posts', __("inbox.posts.filter.{$filter}"));
}

test('the posts filter names the current option and opens both options under it, inside the viewport', function (int $width): void {
    createSecondInboxConversation($this->conversation);

    $page = visit(route('app.inbox.index'))->resize($width, 844);

    if ($width < 768) {
        waitForState($page, '@inbox-posts-show', inViewport());
        $page->click('@inbox-posts-show');
    }

    waitForState($page, '@inbox-all-posts', inViewport());
    waitForText($page, '@inbox-all-posts', __('inbox.posts.filter.commented'));
    $page->click('@inbox-all-posts');
    waitForOpen($page, '@inbox-posts-filter-menu');
    waitForState($page, '@inbox-posts-filter-menu', inViewport());
    waitForLayout($page, '@inbox-posts-filter-menu', '@inbox-all-posts', 'a.top >= b.bottom');
    waitForText($page, '@inbox-posts-filter-commented', __('inbox.posts.filter.commented'));
    waitForText($page, '@inbox-posts-filter-all', __('inbox.posts.filter.all'));
    waitForState($page, '@inbox-posts-filter-commented', inViewport());
    waitForState($page, '@inbox-posts-filter-all', inViewport());
    waitForLayout($page, '@inbox-all-posts', '@inbox-post-list', 'a.left >= b.left && a.right <= b.right + 1');

    $page->assertNoJavaScriptErrors();
})->with(['desktop' => 1280, 'mobile' => 390]);

test('by post keeps the posts filter while no post has comments, so all posts can still be listed', function (): void {
    $quiet = Post::factory()->forAccount($this->conversation->socialAccount)->published()->create(['content' => '<p>Quiet launch</p>']);
    InboxMessage::query()->delete();
    InboxConversation::query()->delete();

    $page = visit(route('app.inbox.index'))->resize(1280, 900);

    waitForState($page, '@inbox-posts-empty', inViewport());
    waitForState($page, '@inbox-conversation-column @inbox-listening', inViewport());
    $page->assertSeeIn('@inbox-posts-empty', __('inbox.posts.empty_title'));
    pickInboxPostsFilter($page, 'all');

    waitForCondition($page, "new URLSearchParams(location.search).get('posts') === 'all'");
    waitForState($page, "@inbox-post-card-post-{$quiet->id}", inViewport());
    $page->assertSeeIn("@inbox-post-card-post-{$quiet->id}", 'Quiet launch')->assertNoJavaScriptErrors();
});

test('show all posts lists a post without comments and opens it with an empty state', function (): void {
    createSecondInboxConversation($this->conversation);
    $quiet = Post::factory()->forAccount($this->conversation->socialAccount)->published()->create(['content' => '<p>Quiet launch</p>']);
    $card = "@inbox-post-card-post-{$quiet->id}";

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-all-posts', __('inbox.posts.filter.commented'));
    $page->assertMissing($card);
    pickInboxPostsFilter($page, 'all');

    waitForCondition($page, "new URLSearchParams(location.search).get('posts') === 'all'");
    waitFor($page, $card);
    $page->assertSeeIn($card, 'Quiet launch')
        ->assertSeeIn("[data-testid=\"inbox-post-card-post-{$quiet->id}\"] [data-testid=\"inbox-post-card-no-comments\"]", __('inbox.posts.no_comments'));

    $page->click($card);
    waitForState($page, $card, "element.getAttribute('aria-current') === 'true'");
    waitForText($page, '@inbox-subject-card', 'Quiet launch');
    waitForState($page, '@inbox-post-no-comments', inViewport());
    $page->assertSeeIn('@inbox-post-no-comments', __('inbox.conversation.no_comments_title'))
        ->assertVisible('@inbox-subject-details')
        ->assertMissing('@inbox-comment-card')
        ->assertScript("new URLSearchParams(location.search).get('post')", $quiet->id);

    $page = visit(route('app.inbox.index', ['posts' => 'all']));
    waitForText($page, '@inbox-all-posts', __('inbox.posts.filter.all'));
    waitFor($page, $card);

    pickInboxPostsFilter($page, 'commented');
    waitForGone($page, $card);
    $page->assertScript("new URLSearchParams(location.search).has('posts')", false)
        ->assertVisible("@inbox-post-card-{$this->conversation->id}")
        ->assertNoJavaScriptErrors();
});

test('show all posts on mobile opens a post without comments with its empty state', function (): void {
    createSecondInboxConversation($this->conversation);
    $quiet = Post::factory()->forAccount($this->conversation->socialAccount)->published()->create(['content' => '<p>Quiet launch</p>']);
    $card = "@inbox-post-card-post-{$quiet->id}";

    $page = visit(route('app.inbox.index'))->resize(390, 844);

    waitForState($page, '@inbox-posts-show', inViewport());
    $page->click('@inbox-posts-show');
    pickInboxPostsFilter($page, 'all');

    waitForState($page, $card, inViewport());
    $page->click($card);
    waitForState($page, $card, "element.getAttribute('aria-current') === 'true'");
    waitFor($page, '@inbox-post-no-comments');
    $page->assertSeeIn('@inbox-post-no-comments', __('inbox.conversation.no_comments_title'))
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
});

test('show all posts is left out of the list view and comes back on by post', function (): void {
    createSecondInboxConversation($this->conversation);

    $page = visit(route('app.inbox.index', ['posts' => 'all']));

    waitForState($page, '@inbox-view-list', inViewport());
    $page->click('@inbox-view-list');
    waitForPath($page, route('app.inbox.list.index', absolute: false));
    waitFor($page, '@inbox-comment-card');
    $page->assertMissing('@inbox-all-posts')
        ->assertScript("new URLSearchParams(location.search).has('posts')", false);

    $page->click('@inbox-view-post');
    waitForPath($page, route('app.inbox.index', absolute: false));
    waitForText($page, '@inbox-all-posts', __('inbox.posts.filter.all'));
    $page->assertNoJavaScriptErrors();
});

test('the sidebar shows the open inbox count as a highlighted pill', function (): void {
    $page = visit(route('app.inbox.index'));

    waitForState($page, '@sidebar-inbox-count', "element.textContent.trim() === '1'");
    $page->assertSeeIn('@sidebar-inbox-count', '1')
        ->assertNoJavaScriptErrors();
    expect(elementsMap($page, '@sidebar-inbox-count', 'getComputedStyle(element).backgroundColor'))->not->toBe(['rgba(0, 0, 0, 0)'])
        ->and(elementsMap($page, '@sidebar-publish-count', 'getComputedStyle(element).backgroundColor'))->toBe(['rgba(0, 0, 0, 0)']);
});

test('icon buttons explain themselves on hover', function (): void {
    $page = visit(route('app.inbox.index'));

    waitFor($page, '@inbox-filters-menu');
    $page->hover('@inbox-filters-menu');
    waitForText($page, '@inbox-tooltip', __('inbox.filters.menu'));
    waitForLayout($page, '@inbox-tooltip', '@inbox-filters-menu', 'a.bottom <= b.top');
    $page->assertSeeIn('@inbox-tooltip', __('inbox.filters.menu'))->assertNoJavaScriptErrors();
});

test('every header menu opens anchored inside the viewport', function (string $trigger, string $option, string $query): void {
    $page = visit(route('app.inbox.index'));

    waitFor($page, "@{$trigger}");
    $page->click("@{$trigger}");
    waitForState($page, '[role="menu"]', inViewport());
    waitForState($page, "@{$trigger}", "element.getAttribute('aria-expanded') === 'true'");

    if ($option !== '') {
        $page->click("@{$option}");
        waitForGone($page, '[role="menu"]');
        if ($query !== '') {
            waitForCondition($page, "location.search.includes('{$query}')");
        }
    }
    $page->assertNoJavaScriptErrors();
})->with([
    'status filter' => ['inbox-status-filter', 'inbox-status-resolved', 'status=resolved'],
    'filter and sort menu' => ['inbox-filters-menu', 'inbox-sort-oldest', 'sort=oldest'],
    'bulk resolve menu' => ['inbox-bulk-resolve', '', ''],
]);

test('the channel filter searches, selects every channel and clears them', function (): void {
    $this->conversation->socialAccount->update(['display_name' => 'Acme Launch']);
    $second = SocialAccount::factory()->bluesky()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id, 'display_name' => 'Zephyr Studio']);
    $first = $this->conversation->social_account_id;

    $page = visit(route('app.inbox.index'));
    waitForState($page, '@inbox-channel-filter', inViewport());
    $page->click('@inbox-channel-filter');
    waitForState($page, '[data-slot="popover-content"]', inViewport());
    waitForState($page, '@inbox-channel-search', inViewport());
    waitForState($page, "@inbox-channel-option-{$first}", inViewport());
    waitForState($page, "@inbox-channel-option-{$second->id}", inViewport());

    $page->fill('@inbox-channel-search', 'zephyr');
    waitForGone($page, "@inbox-channel-option-{$first}");
    $page->assertVisible("@inbox-channel-option-{$second->id}");
    $page->fill('@inbox-channel-search', '');
    waitForState($page, "@inbox-channel-option-{$first}", inViewport());

    waitForState($page, '@inbox-channel-toggle-all', inViewport());
    $page->click('@inbox-channel-toggle-all');
    waitForCondition($page, "location.search.includes('{$first}') && location.search.includes('{$second->id}')");
    waitForState($page, '@inbox-channel-count', "element.textContent.trim() === '2'");
    $page->assertSeeIn('@inbox-channel-count', '2');

    $page->click('@inbox-channel-toggle-all');
    waitForCondition($page, "!location.search.includes('channels')");
    waitForGone($page, '@inbox-channel-count');
    $page->assertScript("location.search.includes('channels')", false)->assertNoJavaScriptErrors();
});

test('picking two channels lists only their posts', function (): void {
    $createConversationOnNewChannel = function (string $subject): InboxConversation {
        $account = SocialAccount::factory()->bluesky()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id]);
        $conversation = InboxConversation::factory()->create(['social_account_id' => $account->id, 'workspace_id' => $this->conversation->workspace_id, 'subject_text' => $subject]);
        InboxMessage::factory()->for($conversation, 'conversation')->create();
        RecountInboxConversation::execute($conversation);

        return $conversation;
    };
    $secondConversation = $createConversationOnNewChannel('Second post');
    $thirdConversation = $createConversationOnNewChannel('Third post');

    $page = visit(route('app.inbox.index'));
    waitFor($page, "@inbox-post-card-{$thirdConversation->id}");
    $page->click('@inbox-channel-filter');
    waitForState($page, '[data-slot="popover-content"]', inViewport());
    waitForState($page, "@inbox-channel-option-{$this->conversation->social_account_id}", inViewport());
    $page->click("@inbox-channel-option-{$this->conversation->social_account_id}");
    waitForCondition($page, "location.search.includes('{$this->conversation->social_account_id}')");
    waitForState($page, "@inbox-channel-option-{$secondConversation->social_account_id}", inViewport());
    $page->click("@inbox-channel-option-{$secondConversation->social_account_id}");
    waitForCondition($page, "location.search.includes('{$this->conversation->social_account_id}') && location.search.includes('{$secondConversation->social_account_id}')");

    waitForGone($page, "@inbox-post-card-{$thirdConversation->id}");
    waitFor($page, "@inbox-post-card-{$secondConversation->id}");
    $page->assertVisible("@inbox-post-card-{$this->conversation->id}")
        ->assertVisible("@inbox-post-card-{$secondConversation->id}")
        ->assertMissing("@inbox-post-card-{$thirdConversation->id}")
        ->assertScript("location.search.includes('{$thirdConversation->social_account_id}')", false)
        ->assertNoJavaScriptErrors();
});

test('the header menus stay inside the viewport on mobile', function (): void {
    $page = visit(route('app.inbox.index'))->resize(390, 844);

    waitFor($page, '@inbox-filters-menu');
    $page->click('@inbox-filters-menu');
    waitForState($page, '[role="menu"]', inViewport());
    waitForState($page, '@inbox-menu-status-resolved', inViewport());
    $page->click('@inbox-menu-status-resolved');
    waitForCondition($page, "location.search.includes('status=resolved')");
    $page->assertNoJavaScriptErrors();
});

test('the emoji picker opens inside the viewport', function (): void {
    $page = visit(route('app.inbox.index'));

    waitFor($page, '@inbox-reply-emoji');
    $page->click('@inbox-reply-emoji');
    waitForState($page, '[data-slot="popover-content"]', inViewport());
    $page->assertNoJavaScriptErrors();
});

test('an expired channel keeps its conversations and shows the reconnect banner', function (): void {
    $this->conversation->socialAccount->forceFill(['status' => Status::TokenExpired])->saveQuietly();

    $page = visit(route('app.inbox.index'));

    waitForState($page, "@inbox-reconnect-button-{$this->conversation->social_account_id}", inViewport());
    $page->assertVisible("@inbox-post-card-{$this->conversation->id}")
        ->assertMissing('@inbox-empty')
        ->assertNoJavaScriptErrors();
});

test('the notices sit under the tabs at their width where there is no list column', function (string $route, array $query, int $width): void {
    $this->conversation->socialAccount->forceFill(['status' => Status::TokenExpired])->saveQuietly();

    $page = visit(route($route, $query))->resize($width, 900);

    waitFor($page, '@inbox-notices');
    waitForLayout($page, '@inbox-notices', '@inbox-filters', 'a.top >= b.bottom && a.left >= b.left && a.right <= b.right');
    waitForLayout($page, '@inbox-notices', '@inbox-panes', 'a.bottom <= b.top');
    $page->assertNoJavaScriptErrors();
})->with([
    'by post on mobile' => ['app.inbox.index', ['status' => 'all'], 390],
    'list' => ['app.inbox.list.index', ['status' => 'all'], 1440],
    'list on mobile' => ['app.inbox.list.index', ['status' => 'all'], 390],
    'mentions' => ['app.inbox.list.index', ['tab' => 'mentions'], 1440],
    'messages without conversations' => ['app.inbox.index', ['tab' => 'messages'], 1440],
]);

test('beside the posts column the notices sit at the top of the conversation, leaving the posts column where it was', function (bool $hasConversations): void {
    $this->conversation->socialAccount->forceFill(['status' => Status::TokenExpired])->saveQuietly();

    if (! $hasConversations) {
        InboxMessage::query()->delete();
        InboxConversation::query()->delete();
    }

    $page = visit(route('app.inbox.index', ['status' => 'all']))->resize(1440, 900);

    waitForState($page, '@inbox-conversation-column @inbox-notices', inViewport());
    waitForLayout($page, '@inbox-notices', '@inbox-conversation-column', 'a.left > b.left && a.right < b.right && a.top >= b.top');
    waitForLayout($page, '@inbox-filters', '@inbox-panes', 'b.top - a.bottom <= 2');
    $page->assertCount('@inbox-notices', 1)->assertNoJavaScriptErrors();
})->with(['with conversations' => [true], 'without conversations' => [false]]);

test('a channel that must be reconnected offers to reconnect instead of a reply box', function (): void {
    $this->conversation->socialAccount->forceFill(['status' => Status::TokenExpired])->saveQuietly();

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-reply-reconnect', inViewport());
    $page->assertSeeIn('@inbox-reply-reconnect', __('inbox.reconnect.reply', ['name' => '@'.$this->conversation->socialAccount->username]))
        ->assertVisible('@inbox-reply-reconnect-button')
        ->assertMissing('@inbox-reply-input')
        ->assertNoJavaScriptErrors();
});

test('the mentions tab opens the mentions feed and resolves a mention', function (): void {
    $mention = createInboxMention($this->conversation);

    $page = visit(route('app.inbox.index'));
    waitForState($page, '@inbox-mentions-count', "element.textContent.trim() === '1'");
    $page->click('@inbox-tab-mentions');
    waitForCondition($page, "location.search.includes('tab=mentions')");
    waitForState($page, "@inbox-comment-card-{$mention->id}", inViewport());
    waitForState($page, '@inbox-tab-mentions', "element.getAttribute('aria-current') === 'page'");
    waitForText($page, "@inbox-comment-card-{$mention->id}", 'Shoutout to @me');
    $page->assertDontSee('Love it')
        ->assertMissing('@inbox-view-post')
        ->assertMissing('@inbox-subject-card')
        ->assertSeeIn('@inbox-comments-count', '1');

    $page->click("[data-testid=\"inbox-comment-card-{$mention->id}\"] [data-testid=\"inbox-resolve\"]");
    waitForState($page, '@inbox-mentions-count', "element.textContent.trim() === '0'");
    $page->assertSeeIn('@inbox-comments-count', '1')->assertNoJavaScriptErrors();

    expect($mention->fresh()->resolved_at)->not->toBeNull()
        ->and($this->comment->fresh()->resolved_at)->toBeNull();
});

test('the comments tab opens the by post view from mentions', function (): void {
    createInboxMention($this->conversation);

    $page = visit(route('app.inbox.list.index', ['tab' => 'mentions']));
    waitFor($page, '@inbox-tab-comments');
    $page->click('@inbox-tab-comments');
    waitForPath($page, route('app.inbox.index', absolute: false));
    waitForState($page, "@inbox-post-card-{$this->conversation->id}", inViewport());
    waitForText($page, '@inbox-message-body', 'Love it');
    $page->assertNoJavaScriptErrors();
});

test('resolving all mentions from the menu leaves comments open', function (): void {
    $mention = createInboxMention($this->conversation);

    $page = visit(route('app.inbox.list.index', ['tab' => 'mentions']));
    waitFor($page, '@inbox-bulk-resolve');
    waitForState($page, '@inbox-bulk-resolve', inViewport());
    $page->click('@inbox-bulk-resolve');
    waitForState($page, '@inbox-resolve-all', inViewport());
    $page->assertSeeIn('@inbox-resolve-all', 'Resolve all mentions')
        ->assertSeeIn('@inbox-resolve-older', 'Resolve older mentions')
        ->assertMissing('@inbox-resolve-conversation');

    $page->click('@inbox-resolve-all');
    waitForState($page, '@inbox-mentions-count', "element.textContent.trim() === '0'");
    $page->assertNoJavaScriptErrors();

    expect($mention->fresh()->resolved_at)->not->toBeNull()
        ->and($this->comment->fresh()->resolved_at)->toBeNull();
});

test('resolving all mentions from a channel inbox leaves the other channels open', function (): void {
    $mention = createInboxMention($this->conversation);
    $otherChannel = SocialAccount::factory()->bluesky()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id]);
    $otherMention = createInboxMention(InboxConversation::factory()->create(['social_account_id' => $otherChannel->id]));

    $page = visit(route('app.channels.inbox.list', ['account' => $this->conversation->social_account_id, 'tab' => 'mentions']));
    waitFor($page, '@inbox-bulk-resolve');
    waitForState($page, '@inbox-bulk-resolve', inViewport());
    $page->click('@inbox-bulk-resolve');
    waitForState($page, '@inbox-resolve-all', inViewport());
    $page->click('@inbox-resolve-all');
    waitForState($page, '@inbox-mentions-count', "element.textContent.trim() === '0'");
    $page->assertNoJavaScriptErrors();

    expect($mention->fresh()->resolved_at)->not->toBeNull()
        ->and($otherMention->fresh()->resolved_at)->toBeNull();
});

test('on mentions a channel without mentions is shown but cannot be picked', function (): void {
    createInboxMention($this->conversation);
    $youtube = SocialAccount::factory()->youtube()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id]);

    $page = visit(route('app.inbox.list.index', ['tab' => 'mentions']));
    waitFor($page, '@inbox-channel-filter');
    $page->click('@inbox-channel-filter');
    waitForState($page, '[data-slot="popover-content"]', inViewport());
    waitForState($page, "@inbox-channel-option-{$youtube->id}", inViewport());
    waitForState($page, "@inbox-channel-option-{$youtube->id}", "element.hasAttribute('data-disabled')");
    $page->hover("@inbox-channel-option-{$youtube->id}");
    waitForState($page, "@inbox-channel-reason-{$youtube->id}", inViewport());
    $page->assertSeeIn("@inbox-channel-reason-{$youtube->id}", 'YouTube');

    $page->click("@inbox-channel-option-{$youtube->id}");
    $page->click('@inbox-channel-toggle-all');
    waitForCondition($page, "location.search.includes('{$this->conversation->social_account_id}')");
    waitForState($page, "@inbox-channel-checkbox-{$this->conversation->social_account_id}", "element.dataset.state === 'checked'");
    $page->assertAttribute("@inbox-channel-checkbox-{$youtube->id}", 'data-state', 'unchecked')
        ->assertAttribute("@inbox-channel-checkbox-{$this->conversation->social_account_id}", 'data-state', 'checked')
        ->assertScript("location.search.includes('{$youtube->id}')", false)
        ->assertScript("location.search.includes('{$this->conversation->social_account_id}')", true)
        ->assertNoJavaScriptErrors();
});

test('the mentions tab explains which networks have mentions when no channel has them', function (): void {
    $this->conversation->socialAccount->update(['platform' => 'youtube', 'scopes' => YouTubeScopes::COMMENTS]);

    $page = visit(route('app.inbox.list.index', ['tab' => 'mentions']));
    waitForState($page, '@inbox-mentions-availability', inViewport());
    waitForState($page, '@inbox-mentions-network-x', inViewport());
    $page->assertSeeIn('@inbox-mentions-network-x', 'X')
        ->assertDontSeeIn('@inbox-mentions-network-x', 'Coming soon')
        ->assertVisible('@inbox-mentions-connect-x')
        ->assertMissing('@inbox-channel-filter')
        ->assertMissing('@inbox-view-list')
        ->assertNoJavaScriptErrors();
});

test('a network tile on the mentions availability card starts its connection', function (): void {
    $this->conversation->socialAccount->update(['platform' => 'youtube', 'scopes' => YouTubeScopes::COMMENTS]);

    $page = visit(route('app.inbox.list.index', ['tab' => 'mentions']));
    waitForState($page, '@inbox-mentions-connect-bluesky', inViewport());
    $page->click('@inbox-mentions-connect-bluesky');
    waitForPath($page, route('app.social.bluesky.connect', absolute: false));
    $page->assertNoJavaScriptErrors();
});

test('on mobile the tab sheet switches to mentions', function (): void {
    $mention = createInboxMention($this->conversation);

    $page = visit(route('app.inbox.index'))->resize(390, 844);
    waitForState($page, '@inbox-tab-menu', inViewport());
    $page->click('@inbox-tab-menu');
    waitForState($page, '@inbox-tab-sheet-mentions', inViewport());
    $page->click('@inbox-tab-sheet-mentions');
    waitForGone($page, '@inbox-tab-sheet');
    waitForCondition($page, "location.search.includes('tab=mentions')");
    waitForState($page, "@inbox-comment-card-{$mention->id}", inViewport());
    $page->assertSeeIn('@inbox-tab-menu', __('inbox.tabs.mentions'))->assertNoJavaScriptErrors();
});

test('resolving older mentions from the menu resolves only the old ones', function (): void {
    $old = createInboxMention($this->conversation);
    $old->update(['platform_created_at' => now()->subMonths(2)]);
    $recent = createInboxMention($this->conversation);

    $page = visit(route('app.inbox.list.index', ['tab' => 'mentions']));
    waitFor($page, '@inbox-bulk-resolve');
    waitForState($page, '@inbox-bulk-resolve', inViewport());
    $page->click('@inbox-bulk-resolve');
    waitForState($page, '@inbox-resolve-older', inViewport());
    $page->click('@inbox-resolve-older');
    waitForState($page, '@inbox-mentions-count', "element.textContent.trim() === '1'");
    $page->assertNoJavaScriptErrors();

    expect($old->fresh()->resolved_at)->not->toBeNull()
        ->and($recent->fresh()->resolved_at)->toBeNull();
});

test('a Threads channel without the mentions permission shows the mentions reconnect banner', function (): void {
    config()->set('trypost.platforms.threads.oauth_url', '');
    $threads = SocialAccount::factory()->threads()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id, 'username' => 'brand.threads']);

    $page = visit(route('app.inbox.list.index', ['tab' => 'mentions']));
    waitForText($page, '@inbox-notices-text', __('inbox.notices.reconnect_one.mentions', ['name' => '@brand.threads']));
    $page->assertNoJavaScriptErrors();

    waitForState($page, "@inbox-reconnect-button-{$threads->id}", inViewport());
    $page->click("@inbox-reconnect-button-{$threads->id}");
    $authorize = Str::start(Uri::of(config('trypost.platforms.threads.oauth_url').'/oauth/authorize')->path(), '/');
    waitForPath($page, $authorize);
    $page->assertPathIs($authorize);
});

test('the mentions tab asks to reconnect instead of listening when no channel can read mentions', function (): void {
    InboxMessage::query()->delete();
    InboxConversation::query()->delete();
    SocialAccount::query()->delete();
    SocialAccount::factory()->threads()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id, 'username' => 'brand.threads']);

    $page = visit(route('app.inbox.list.index', ['tab' => 'mentions']));

    waitForText($page, '@inbox-listening-reconnect', __('inbox.mentions.waiting_title'));
    $page->assertSeeIn('@inbox-listening-reconnect', __('inbox.listening.waiting_description'))
        ->assertVisible('@inbox-listening-illustration-mentions')
        ->assertMissing('@inbox-listening')
        ->assertNoJavaScriptErrors();
});

test('the mentions tab listens before the first mention arrives', function (): void {
    $page = visit(route('app.inbox.list.index', ['tab' => 'mentions']));
    waitForState($page, '@inbox-listening', inViewport());
    $page->assertSeeIn('@inbox-listening', __('inbox.mentions.listening_title'))
        ->assertVisible('@inbox-listening-illustration-mentions')
        ->assertNoJavaScriptErrors();
});

test('the mentions tab says when every mention is handled and when filters match none', function (): void {
    $mention = createInboxMention($this->conversation);
    $mention->update(['resolved_at' => now()]);
    RecountInboxConversation::execute($mention->conversation);

    $page = visit(route('app.inbox.list.index', ['tab' => 'mentions']));
    waitForState($page, '@inbox-caught-up', inViewport());
    $page->assertSeeIn('@inbox-caught-up', __('inbox.mentions.caught_up_description'))
        ->assertMissing('@inbox-replied-recently');

    $filtered = visit(route('app.inbox.list.index', ['tab' => 'mentions', 'status' => 'answered']));
    waitForState($filtered, '@inbox-empty-filtered', inViewport());
    $filtered->assertSeeIn('@inbox-empty-filtered', __('inbox.mentions.filtered_title'))->assertNoJavaScriptErrors();
});

test('a filtered empty list sits in the middle of the page and resets its filters', function (): void {
    $page = visit(route('app.inbox.list.index', ['status' => 'answered']))->resize(1440, 900);

    waitForState($page, '@inbox-empty-filtered', inViewport());
    waitForLayout($page, '@inbox-empty-filtered', '@inbox-list', 'Math.abs((a.top + a.bottom) / 2 - (b.top + b.bottom) / 2) <= 2');
    $page->click('@inbox-empty-reset');

    waitFor($page, '@inbox-message-body');
    $page->assertQueryStringMissing('status')->assertNoJavaScriptErrors();
});

test('on mobile the menu shows a channel without mentions as unavailable', function (): void {
    createInboxMention($this->conversation);
    $youtube = SocialAccount::factory()->youtube()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id]);

    $page = visit(route('app.inbox.list.index', ['tab' => 'mentions']))->resize(390, 844);
    waitForState($page, '@inbox-channel-filter', inViewport());
    $page->click('@inbox-channel-filter');
    waitForState($page, '[data-slot="popover-content"]', inViewport());
    waitForState($page, "@inbox-channel-option-{$youtube->id}", inViewport());
    waitForState($page, "@inbox-channel-option-{$youtube->id}", "element.hasAttribute('data-disabled')");
    $page->hover("@inbox-channel-option-{$youtube->id}");
    waitForState($page, "@inbox-channel-reason-{$youtube->id}", inViewport());
    $page->assertSeeIn("@inbox-channel-reason-{$youtube->id}", 'YouTube')->assertNoJavaScriptErrors();
});

test('a channel whose network has no inbox is listed but cannot be picked', function (): void {
    $pinterest = SocialAccount::factory()->pinterest()->create(['workspace_id' => $this->conversation->workspace_id]);
    $inboxChannel = $this->conversation->social_account_id;

    $page = visit(route('app.inbox.index'));
    waitForState($page, '@inbox-channel-filter', inViewport());
    $page->click('@inbox-channel-filter');
    waitForState($page, '[data-slot="popover-content"]', inViewport());
    waitForState($page, "@inbox-channel-option-{$pinterest->id}", inViewport());
    waitForState($page, "@inbox-channel-option-{$pinterest->id}", "element.getAttribute('aria-disabled') === 'true'");

    $page->hover("@inbox-channel-option-{$pinterest->id}");
    waitForState($page, "@inbox-channel-reason-{$pinterest->id}", inViewport());
    $page->assertSeeIn("@inbox-channel-reason-{$pinterest->id}", __('inbox.filters.unavailable.network'));

    $page->click("@inbox-channel-option-{$pinterest->id}");
    $page->assertAttribute("@inbox-channel-checkbox-{$pinterest->id}", 'data-state', 'unchecked');

    $page->click('@inbox-channel-toggle-all');
    waitForCondition($page, "location.search.includes('{$inboxChannel}')");
    waitForState($page, "@inbox-channel-checkbox-{$inboxChannel}", "element.dataset.state === 'checked'");
    $page->assertAttribute("@inbox-channel-checkbox-{$pinterest->id}", 'data-state', 'unchecked')
        ->assertScript("location.search.includes('{$pinterest->id}')", false)
        ->assertNoJavaScriptErrors();
});

test('picking a channel on the mentions tab shows its mentions', function (): void {
    $mention = createInboxMention($this->conversation);
    $channelId = $this->conversation->social_account_id;

    $page = visit(route('app.inbox.list.index', ['tab' => 'mentions']));
    waitFor($page, '@inbox-channel-filter');
    $page->click('@inbox-channel-filter');
    waitForState($page, "@inbox-channel-option-{$channelId}", inViewport());
    $page->click("@inbox-channel-option-{$channelId}");
    waitForCondition($page, "location.search.includes('{$channelId}') && location.search.includes('tab=mentions')");
    waitForState($page, "@inbox-comment-card-{$mention->id}", inViewport());
    waitForText($page, "@inbox-comment-card-{$mention->id}", 'Shoutout to @me');
    $page->assertScript("location.search.includes('{$channelId}')", true)
        ->assertNoJavaScriptErrors();
});

test('switching to mentions drops a channel filter mentions do not cover', function (): void {
    $youtube = SocialAccount::factory()->youtube()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id]);

    $page = visit(route('app.inbox.list.index', ['channels' => [$youtube->id]]));
    waitFor($page, '@inbox-tab-mentions');
    $page->click('@inbox-tab-mentions');
    waitForCondition($page, "location.search.includes('tab=mentions')");
    waitForState($page, '@inbox-tab-mentions', "element.getAttribute('aria-current') === 'page'");
    $page->assertScript('location.search.includes("channels")', false)->assertNoJavaScriptErrors();
});

test('a busy post loads its next comments as the conversation scrolls', function (): void {
    config()->set('app.pagination.default', 6);
    $older = collect(range(1, 11))->map(fn (int $hours): InboxMessage => InboxMessage::factory()->for($this->conversation, 'conversation')->create([
        'body' => "Older comment {$hours}\n".str_repeat("A long line that keeps the first page taller than the pane.\n", 6),
        'platform_created_at' => now()->subHours(1 + $hours),
    ]));
    RecountInboxConversation::execute($this->conversation);
    $oldest = $older->last();

    $page = visit(route('app.inbox.conversations.show', $this->conversation));
    waitFor($page, '@inbox-conversation');
    $page->assertMissing("@inbox-comment-card-{$oldest->id}");

    onElement($page, '@inbox-conversation-column', 'element.scrollTo(0, 99999)');
    waitFor($page, "@inbox-comment-card-{$oldest->id}");
    onElement($page, "@inbox-comment-card-{$oldest->id}", 'element.scrollIntoView()');
    waitForState($page, "@inbox-comment-card-{$oldest->id}", inViewport());
    waitForText($page, "@inbox-comment-card-{$oldest->id}", 'Older comment 11');
    $page->assertNoJavaScriptErrors();
});

test('resolving a comment on a later page keeps the page and the reply draft', function (): void {
    config()->set('app.pagination.default', 2);
    $older = collect(range(1, 3))->map(fn (int $hours): InboxMessage => InboxMessage::factory()->for($this->conversation, 'conversation')->create([
        'body' => "Older comment {$hours}",
        'platform_created_at' => now()->subHours(1 + $hours),
    ]));
    RecountInboxConversation::execute($this->conversation);
    $oldest = $older->last();
    $draftTarget = $older->get(1);

    $page = visit(route('app.inbox.conversations.show', $this->conversation));
    waitFor($page, '@inbox-conversation');
    onElement($page, '@inbox-conversation-column', 'element.scrollTo(0, 99999)');
    waitFor($page, "@inbox-comment-card-{$oldest->id}");

    onElement($page, "@inbox-comment-card-{$draftTarget->id}", 'element.scrollIntoView()');
    $page->click("[data-testid=\"inbox-comment-card-{$draftTarget->id}\"] [data-testid=\"inbox-message\"]");
    waitFor($page, "@inbox-comment-card-{$draftTarget->id} @inbox-reply-input");
    $page->fill("[data-testid=\"inbox-comment-card-{$draftTarget->id}\"] [data-testid=\"inbox-reply-input\"]", 'Half written reply');

    onElement($page, "@inbox-comment-card-{$oldest->id}", 'element.scrollIntoView()');
    $page->click("[data-testid=\"inbox-comment-card-{$oldest->id}\"] [data-testid=\"inbox-resolve\"]");
    waitForState($page, "@inbox-comment-card-{$oldest->id} @inbox-resolve", "element.dataset.resolved === 'true'");

    $page->assertValue("[data-testid=\"inbox-comment-card-{$draftTarget->id}\"] [data-testid=\"inbox-reply-input\"]", 'Half written reply')
        ->assertNoJavaScriptErrors();
    waitForState($page, "@inbox-comment-card-{$oldest->id}", inViewport());

    expect($oldest->fresh()->resolved_at)->not->toBeNull();
});

test('the sidebar opens the list view when every inbox channel has reviews only', function (): void {
    $workspaceId = $this->conversation->workspace_id;
    SocialAccount::query()->whereKey($this->conversation->social_account_id)->delete();
    SocialAccount::factory()->googleBusiness()->withInboxCommentScopes()->create(['workspace_id' => $workspaceId]);

    $page = visit(route('app.calendar'));
    waitFor($page, '[data-testid="nav-/inbox"]');
    $page->click('[data-testid="nav-/inbox"]');
    waitForPath($page, route('app.inbox.list.index', absolute: false));
    waitForState($page, '@inbox-list', inViewport());
    $page->assertPathIs(route('app.inbox.list.index', absolute: false))->assertNoJavaScriptErrors();
});

test('a comment that arrives while the post is open shows on top after a reload', function (): void {
    config()->set('app.pagination.default', 2);
    $older = InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Older comment', 'platform_created_at' => now()->subHours(3)]);
    RecountInboxConversation::execute($this->conversation);

    $page = visit(route('app.inbox.conversations.show', $this->conversation));
    waitFor($page, "@inbox-comment-card-{$older->id}");

    $arrived = InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Brand new comment', 'platform_created_at' => now()]);
    RecountInboxConversation::execute($this->conversation);
    $page->click("[data-testid=\"inbox-comment-card-{$older->id}\"] [data-testid=\"inbox-resolve\"]");
    waitFor($page, "@inbox-comment-card-{$arrived->id}");

    waitForState($page, '@inbox-conversation-items > :first-child', "element.dataset.testid === 'inbox-comment-card-{$arrived->id}'");
    $page->assertNoJavaScriptErrors();
});

test('a channel opens its own inbox from the sidebar, with its open count, and stays there', function (): void {
    $other = InboxConversation::factory()->create(['workspace_id' => $this->conversation->workspace_id, 'social_account_id' => SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->conversation->workspace_id])->id, 'subject_text' => 'Another channel post']);
    InboxMessage::factory()->for($other, 'conversation')->create(['body' => 'Elsewhere']);
    RecountInboxConversation::execute($other);
    $channel = $this->conversation->socialAccount;

    $page = visit(route('app.channels.publish', $channel));

    waitForText($page, "@sidebar-channel-{$channel->id}-inbox-count", '1');
    $page->click("@sidebar-channel-{$channel->id}-inbox");
    waitForPath($page, route('app.channels.inbox', $channel, absolute: false));
    waitFor($page, "@inbox-post-card-{$this->conversation->id}");
    $page->assertMissing("@inbox-post-card-{$other->id}")
        ->assertMissing('@inbox-channel-filter')
        ->assertAttribute("@sidebar-channel-{$channel->id}-inbox", 'data-active', 'true');

    $page->click('@inbox-view-list');
    waitForPath($page, route('app.channels.inbox.list', $channel, absolute: false));
    waitForText($page, '@inbox-comment-card', 'Love it');
    $page->assertDontSee('Elsewhere')->assertNoJavaScriptErrors();
});

test('the channel deletes its own Threads reply from the inbox after confirming', function (): void {
    $graph = config('trypost.platforms.threads.graph_api');
    Http::fake(["{$graph}/threads-reply-1*" => Http::response(['success' => true, 'deleted_id' => 'threads-reply-1'])]);
    $threads = SocialAccount::factory()->threads()->withInboxCommentScopes()->create([
        'workspace_id' => $this->conversation->workspace_id,
        'scopes' => ['threads_basic', 'threads_delete'],
        'token_expires_at' => now()->addDays(30),
    ]);
    $conversation = InboxConversation::factory()->create([
        'social_account_id' => $threads->id,
        'workspace_id' => $threads->workspace_id,
        'subject_text' => 'My Threads post',
    ]);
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

    $page = visit(route('app.inbox.conversations.show', $conversation));
    waitFor($page, '@inbox-message-delete');
    $page->hover('@inbox-message-delete')->click('@inbox-message-delete');
    waitForOpen($page, '@confirm-delete-modal');
    $page->assertSeeIn('@confirm-delete-modal', __('inbox.message.delete_title'));
    $page->click('@inbox-delete-reply-confirm');
    waitForGone($page, '@confirm-delete-modal');
    waitForGone($page, '@inbox-message-delete');
    $page->assertDontSee('Thanks a lot')->assertNoJavaScriptErrors();

    expect($reply->fresh()->removed_at)->not->toBeNull();
});

test('resolving every or every older comment from the menu stays on the picked channel and off mentions', function (string $item, bool $resolvesRecent): void {
    $this->comment->update(['platform_created_at' => now()->subMonths(2)]);
    $recent = InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Fresh one', 'platform_created_at' => now()->subHour()]);
    RecountInboxConversation::execute($this->conversation);
    $mention = createInboxMention($this->conversation);
    $mention->update(['platform_created_at' => now()->subMonths(2)]);
    $other = SocialAccount::factory()->bluesky()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id]);
    $elsewhere = InboxConversation::factory()->create(['social_account_id' => $other->id, 'subject_text' => 'Other channel post']);
    $otherComment = InboxMessage::factory()->for($elsewhere, 'conversation')->create(['platform_created_at' => now()->subMonths(2)]);
    RecountInboxConversation::execute($elsewhere);

    $page = visit(route('app.inbox.index', ['channels' => [$this->conversation->social_account_id]]));

    waitForState($page, '@inbox-bulk-resolve', inViewport());
    $page->click('@inbox-bulk-resolve');
    waitForState($page, "@{$item}", inViewport());
    $page->click("@{$item}");

    waitForDatabase($page, fn (): bool => filled($this->comment->fresh()->resolved_at));
    waitForGone($page, '[role="menu"]');
    $page->assertNoJavaScriptErrors();

    expect(filled($recent->fresh()->resolved_at))->toBe($resolvesRecent)
        ->and($otherComment->fresh()->resolved_at)->toBeNull()
        ->and($mention->fresh()->resolved_at)->toBeNull();
})->with([
    'all' => ['inbox-resolve-all', true],
    'older' => ['inbox-resolve-older', false],
]);

test('resolving this post from the menu resolves only the open post', function (): void {
    $second = createSecondInboxConversation($this->conversation);
    $other = InboxMessage::factory()->for($this->conversation, 'conversation')->create(['body' => 'Another comment']);
    RecountInboxConversation::execute($this->conversation);

    $page = visit(route('app.inbox.conversations.show', $this->conversation));

    waitForText($page, '@inbox-subject-card', 'My launch post');
    $page->click('@inbox-bulk-resolve');
    waitForState($page, '@inbox-resolve-conversation', inViewport());
    $page->assertSeeIn('@inbox-resolve-conversation', __('inbox.resolve_menu.conversation'));
    $page->click('@inbox-resolve-conversation');

    waitForDatabase($page, fn (): bool => filled($this->comment->fresh()->resolved_at) && filled($other->fresh()->resolved_at));
    waitForState($page, '@inbox-comments-count', "element.textContent.trim() === '1'");
    $page->assertNoJavaScriptErrors();

    expect($second->messages()->sole()->resolved_at)->toBeNull();
});

test('a member who cannot connect channels is told an admin will, without a connect button', function (): void {
    InboxMessage::query()->delete();
    InboxConversation::query()->delete();
    SocialAccount::query()->delete();
    $member = workspaceMember($this->conversation->workspace);
    connectAiTo($member);
    $this->actingAs($member->fresh());

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-empty', __('inbox.empty.member_description'));
    $page->assertMissing('@inbox-empty-connect')->assertNoJavaScriptErrors();
});

test('a reply delete the server refuses says why and keeps the reply and the confirmation open', function (): void {
    $threads = SocialAccount::factory()->threads()->withInboxCommentScopes()->create([
        'workspace_id' => $this->conversation->workspace_id,
        'scopes' => ['threads_basic', 'threads_delete'],
        'token_expires_at' => now()->addDays(30),
    ]);
    $conversation = InboxConversation::factory()->create(['social_account_id' => $threads->id, 'subject_text' => 'My Threads post']);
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

    $page = visit(route('app.inbox.conversations.show', $conversation));
    waitFor($page, '@inbox-message-delete');
    $threads->update(['scopes' => ['threads_basic']]);
    $page->hover('@inbox-message-delete')->click('@inbox-message-delete');
    waitForOpen($page, '@confirm-delete-modal');
    $page->click('@inbox-delete-reply-confirm');

    waitForText($page, '[data-sonner-toast]', __('inbox.errors.not_deletable'));
    waitForState($page, '@inbox-delete-reply-confirm', '!element.disabled');
    $page->assertVisible('@confirm-delete-modal')->assertSee('Thanks a lot')->assertNoJavaScriptErrors();
    expect($reply->fresh()->removed_at)->toBeNull();
});

test('filters that match no comment say so on Comments', function (): void {
    $page = visit(route('app.inbox.index', ['status' => 'resolved']));

    waitForText($page, '@inbox-empty-filtered', __('inbox.empty.filtered_title'));
    $page->assertMissing('@inbox-comment-card')->assertNoJavaScriptErrors();
});

test('the conversation and messages panes scroll at the edge of the page, like Publish', function (): void {
    $page = visit(route('app.inbox.index'))->resize(1440, 900);

    waitFor($page, '@inbox-conversation-column');
    waitForLayout($page, '@inbox-conversation-column', '@inbox-page', 'Math.abs(a.right - b.right) <= 1');
    $page->assertNoJavaScriptErrors();
});

test('the status line counts one comment in the singular', function (): void {
    $page = visit(route('app.inbox.index'))->resize(1280, 800);

    waitForText($page, '@inbox-status-line', '0 of 1 comment replied');
    $page->assertNoJavaScriptErrors();
});

test('switching tab dims the panes until the new tab arrives', function (): void {
    $page = visit(route('app.inbox.index'))->resize(1440, 900);
    waitForText($page, '@inbox-message-body', 'Love it');

    watchState($page, '@inbox-panes', "element.getAttribute('aria-busy') === 'true'", 'panesBusy');
    $page->click('@inbox-tab-mentions');

    waitForStateSeen($page, 'panesBusy');
    waitForState($page, '@inbox-panes', "element.getAttribute('aria-busy') === 'false'");
    $page->assertNoJavaScriptErrors();
});

test('the view toggle shows no tooltip on a wide screen, where its label shows', function (): void {
    $desktop = visit(route('app.inbox.index'))->resize(1280, 800);
    waitForState($desktop, '@inbox-view-list', inViewport());
    $desktop->hover('@inbox-view-list');
    letPageRun($desktop, 800);
    $desktop->assertMissing('@inbox-tooltip')->assertNoJavaScriptErrors();
});

test('the posts column scrolls right up to its divider', function (): void {
    $page = visit(route('app.inbox.index'))->resize(1440, 900);

    waitFor($page, '@inbox-post-items-scroller');
    waitForLayout($page, '@inbox-post-items-scroller', '@inbox-post-list', 'Math.abs(a.right - b.right) <= 1');
    waitForState($page, '@inbox-post-list', "getComputedStyle(element).borderInlineEndWidth === '1px'");
    $page->assertNoJavaScriptErrors();
});

test('a try again the server refuses replaces the stored failure with its reason and sends nothing', function (): void {
    $failed = InboxMessage::factory()->outbound()->for($this->conversation, 'conversation')->create([
        'parent_id' => $this->comment->id,
        'root_id' => $this->comment->id,
        'delivery_status' => DeliveryStatus::Failed,
        'delivery_error' => 'delivery_failed',
    ]);
    config()->set('trypost.inbox.sends_per_account_per_minute', 1);
    RateLimiter::hit("inbox-send:account:{$this->conversation->workspace->account_id}", 60);

    $page = visit(route('app.inbox.index'));

    waitForText($page, '@inbox-message-failed-reason', __('inbox.errors.delivery_failed', ['network' => 'Bluesky']));
    $page->click('@inbox-message-retry');

    waitForText($page, '@inbox-message-failed-reason', Str::before(__('inbox.errors.too_many_sends'), ':seconds'));
    $page->assertDontSeeIn('@inbox-message-failed-reason', __('inbox.errors.delivery_failed', ['network' => 'Bluesky']))
        ->assertAttribute('@inbox-outbound-message', 'data-status', 'failed')
        ->assertNoJavaScriptErrors();
    expect($failed->fresh()->delivery_status)->toBe(DeliveryStatus::Failed)
        ->and(InboxMessage::query()->where('direction', MessageDirection::Outbound->value)->count())->toBe(1);
    Queue::assertNotPushed(SendOutboundInboxMessage::class);
});

test('an Instagram photo tag sends to Instagram instead of offering a reply box, while another mention keeps its box', function (): void {
    $instagram = SocialAccount::factory()->instagram()->withInboxCommentScopes()->create(['workspace_id' => $this->conversation->workspace_id]);
    $tags = InboxConversation::factory()->create(['social_account_id' => $instagram->id, 'kind' => ConversationKind::Mention, 'subject_text' => 'Tagged you in our photo']);
    $tag = InboxMessage::factory()->for($tags, 'conversation')->create(['body' => 'Look at this', 'reply_target' => InstagramReplyTarget::tagged('media-1')]);
    RecountInboxConversation::execute($tags);
    $mention = createInboxMention($this->conversation);

    $page = visit(route('app.inbox.list.index', ['tab' => 'mentions']));

    waitForState($page, "@inbox-comment-card-{$tag->id}", inViewport());
    $page->click("@inbox-comment-card-{$tag->id}");
    waitForText($page, "[data-testid=\"inbox-comment-card-{$tag->id}\"] [data-testid=\"inbox-reply-unsupported\"]", __('inbox.errors.tag_reply_unsupported'));
    $page->assertMissing("[data-testid=\"inbox-comment-card-{$tag->id}\"] [data-testid=\"inbox-reply-input\"]");

    $page->click("@inbox-comment-card-{$mention->id}");
    waitFor($page, "[data-testid=\"inbox-comment-card-{$mention->id}\"] [data-testid=\"inbox-reply-input\"]");
    $page->assertMissing("[data-testid=\"inbox-comment-card-{$mention->id}\"] [data-testid=\"inbox-reply-unsupported\"]")
        ->assertNoJavaScriptErrors();
});

test('switching between by post and the list keeps the status, sort, range and channels', function (): void {
    $channel = $this->conversation->social_account_id;
    $kept = "((query) => query.get('status') === 'unanswered' && query.get('sort') === 'oldest' && query.get('range') === '30d' && location.search.includes('{$channel}'))(new URLSearchParams(location.search))";

    $page = visit(route('app.inbox.index', ['status' => 'unanswered', 'sort' => 'oldest', 'range' => '30d', 'channels' => [$channel]]));

    waitForState($page, '@inbox-view-list', inViewport());
    $page->click('@inbox-view-list');
    waitForPath($page, route('app.inbox.list.index', absolute: false));
    waitForCondition($page, $kept);
    waitForText($page, '@inbox-comment-card', 'Love it');

    waitForState($page, '@inbox-view-post', inViewport());
    $page->click('@inbox-view-post');
    waitForPath($page, route('app.inbox.index', absolute: false));
    waitForCondition($page, $kept);
    waitForText($page, "@inbox-post-card-{$this->conversation->id}", 'My launch post');
    $page->assertNoJavaScriptErrors();
});
