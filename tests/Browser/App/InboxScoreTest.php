<?php

declare(strict_types=1);

use App\Actions\Inbox\RecountInboxConversation;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->travelTo(now('UTC')->startOfDay()->addHours(12));
    Queue::fake();
    setInboxNetworksEnabled(true);
    $this->conversation = InboxConversation::factory()->create(['subject_text' => 'My launch post']);
    $this->user = $this->conversation->workspace->owner;
    $this->user->update(['current_workspace_id' => $this->conversation->workspace_id, 'timezone' => 'UTC']);
    connectAiTo($this->user->fresh());
    $this->actingAs($this->user->fresh());
});

function seedScoredComments(InboxConversation $conversation): void
{
    InboxMessage::factory()->for($conversation, 'conversation')->count(7)->create([
        'platform_created_at' => now()->subMinutes(30),
        'answered_at' => now()->subMinutes(10),
    ]);
    InboxMessage::factory()->for($conversation, 'conversation')->count(3)->create([
        'platform_created_at' => now()->subMinutes(30),
    ]);
    RecountInboxConversation::execute($conversation);
}

test('the comment score sits next to the title, colored by its level, and opens its breakdown inside the viewport', function (int $width): void {
    seedScoredComments($this->conversation);

    $page = visit(route('app.inbox.index'))->resize($width, 900);

    waitForText($page, '@inbox-score-summary', '85/100');
    waitForState($page, '@inbox-score-badge', "element.getAttribute('aria-label') === ".json_encode(__('inbox.score.badge', ['score' => '85/100'])));
    waitForState($page, '@inbox-score-badge', inViewport());
    waitForLayout($page, '@inbox-score-badge', '@header-title', 'a.left >= b.right && a.top < b.bottom && a.bottom > b.top');
    $page->assertAttribute('@inbox-score-pie', 'data-percent', '85');
    waitForState($page, '@inbox-score-pie circle', "element.classList.contains('stroke-success')");
    $page->click('@inbox-score-badge');

    waitForState($page, '@inbox-score-popover', inViewport());
    waitForState($page, '@inbox-score-popover', 'element.getBoundingClientRect().width === 352');
    $page->assertSeeIn('@inbox-score-title', __('inbox.score.title_all'))
        ->assertSeeIn('@inbox-score-value', '85')
        ->assertSeeIn('@inbox-score-metric-response_rate', __('inbox.score.metrics.response_rate'))
        ->assertSeeIn('@inbox-score-metric-response_rate', '70%')
        ->assertSeeIn('@inbox-score-metric-response_speed', '100%')
        ->assertSeeIn('@inbox-score-metric-consistency', '100%')
        ->assertSeeIn('@inbox-score-quality-response_rate', __('inbox.score.quality.good'))
        ->assertSeeIn('@inbox-score-quality-response_speed', __('inbox.score.quality.great'))
        ->assertAttribute('@inbox-score-marker', 'data-score', '85')
        ->assertSeeIn('@inbox-score-window', __('inbox.filters.range.7d'))
        ->assertMissing('@inbox-score-empty');
    waitForState($page, '@inbox-score-tip', inViewport());

    $page->assertSeeIn('@inbox-score-tip', __('inbox.score.tips.response_rate'))
        ->assertNoJavaScriptErrors();
})->with(['desktop' => 1280, 'mobile' => 390]);

test('the popover names the channel picked in the filter or whose own inbox this is', function (string $route): void {
    seedScoredComments($this->conversation);
    $account = $this->conversation->socialAccount;

    $page = visit($route === 'filter' ? route('app.inbox.index', ['channels' => [$account->id]]) : route('app.channels.inbox', $account));

    waitForText($page, '@inbox-score-summary', '85/100');
    $page->click('@inbox-score-badge');
    waitForState($page, '@inbox-score-popover', inViewport());
    $page->assertSeeIn('@inbox-score-title', $account->display_name ?: $account->username)
        ->assertNoJavaScriptErrors();
})->with(['filter', 'channel page']);

test('a low score keeps the chip in the brand color and points the scale at the start', function (): void {
    InboxMessage::factory()->for($this->conversation, 'conversation')->count(10)->create(['platform_created_at' => now()->subMinutes(30)]);
    RecountInboxConversation::execute($this->conversation);

    $page = visit(route('app.inbox.index'));

    waitForState($page, '@inbox-score-pie circle', "element.classList.contains('stroke-primary')");
    $page->click('@inbox-score-badge');
    waitForState($page, '@inbox-score-popover', inViewport());
    $page->assertAttribute('@inbox-score-marker', 'data-score', '0')
        ->assertSeeIn('@inbox-score-quality-response_rate', __('inbox.score.quality.low'))
        ->assertNoJavaScriptErrors();
});

test('the popover names the selected channels when several are filtered', function (): void {
    seedScoredComments($this->conversation);
    $other = SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->conversation->workspace_id]);
    seedScoredComments(InboxConversation::factory()->create(['social_account_id' => $other->id]));

    $page = visit(route('app.inbox.index', ['channels' => [$this->conversation->social_account_id, $other->id]]));

    waitFor($page, '@inbox-score-badge');
    $page->click('@inbox-score-badge');
    waitForState($page, '@inbox-score-popover', inViewport());
    $page->assertSeeIn('@inbox-score-title', __('inbox.score.title_selected'))->assertNoJavaScriptErrors();
});

test('without comments this week the chip stays and says the score shows up with the first comment', function (): void {
    InboxMessage::factory()->for($this->conversation, 'conversation')->create(['platform_created_at' => now()->subDays(10)]);
    RecountInboxConversation::execute($this->conversation);

    $page = visit(route('app.inbox.index'));

    waitFor($page, '@inbox-score-badge');
    $page->assertSeeIn('@inbox-score-summary', '—/100');
    $page->click('@inbox-score-badge');
    waitForState($page, '@inbox-score-popover', inViewport());
    $page->assertSeeIn('@inbox-score-value', '—')
        ->assertSeeIn('@inbox-score-empty', __('inbox.score.empty'))
        ->assertMissing('@inbox-score-scale')
        ->assertMissing('@inbox-score-tip')
        ->assertNoJavaScriptErrors();
});

test('the score shows a placeholder while it loads', function (): void {
    seedScoredComments($this->conversation);

    $page = visit(route('app.inbox.list.index'))->resize(1280, 900);

    waitFor($page, '@inbox-score-badge');
    holdInboxPartialReloads($page, 'inboxScore');
    $page->click('@nav-/inbox');

    waitFor($page, '@inbox-score-skeleton');
    $page->assertMissing('@inbox-score-badge');
    releaseHeldRequests($page);
    waitForGone($page, '@inbox-score-skeleton');
    waitForText($page, '@inbox-score-summary', '85/100');
    $page->assertNoJavaScriptErrors();
});
