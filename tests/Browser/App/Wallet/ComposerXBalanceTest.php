<?php

declare(strict_types=1);

use App\Enums\Post\Status as PostStatus;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Wallet;
use App\Support\PostingSchedule;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->owner = workspaceOwner(['name' => 'Ana Owner']);
    subscribeAccount($this->owner->account);
    $this->x = SocialAccount::factory()->x()->create(['workspace_id' => $this->owner->current_workspace_id]);
    Wallet::factory()->withBalance(100_000)->create(['account_id' => $this->owner->account_id]);
    Http::fake();
});

function openXComposer(User $user, SocialAccount $x, string $text): mixed
{
    connectAiTo($user);
    test()->actingAs($user->fresh());

    $page = visit(route('app.posts.create'));
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, '@composer-add-account');
    $page->click('@composer-add-account')
        ->click("@composer-account-option-{$x->id}");
    waitFor($page, "@composer-caption-{$x->id}");
    $page->fill("@composer-caption-{$x->id}", $text);

    return $page;
}

test('a post the balance does not cover holds back Publish now, and the owner can add funds in a new tab', function (): void {
    $page = openXComposer($this->owner, $this->x, 'Read https://acme.com/post');
    waitForText($page, '@x-balance-warning', '$0.10');

    $page->assertDontSeeIn('@x-balance-warning', '$0.20')
        ->assertVisible('@x-balance-top-up');
    waitForState($page, '@composer-submit', "element.dataset.scheduleMode === 'now' && element.getAttribute('aria-disabled') === 'true'");

    $page->assertAttribute('@x-balance-top-up', 'href', route('app.billing.index', ['tab' => 'balance'], absolute: false))
        ->assertAttribute('@x-balance-top-up', 'target', '_blank')
        ->assertNoJavaScriptErrors();
});

test('coming back from adding funds in another tab lets the post be published now', function (): void {
    $page = openXComposer($this->owner, $this->x, 'Read https://acme.com/post');
    waitForText($page, '@x-balance-warning', '$0.10');
    waitForState($page, '@composer-submit', "element.dataset.scheduleMode === 'now' && element.getAttribute('aria-disabled') === 'true'");

    setSignedInWalletBalance(5_000_000);
    $page->script("window.dispatchEvent(new Event('focus'))");

    waitForGone($page, '@x-balance-warning');
    waitForState($page, '@composer-submit', "element.dataset.scheduleMode === 'now' && !element.hasAttribute('aria-disabled')");

    $page->assertNoJavaScriptErrors();
});

test('a short balance is read again while the composer stays open, until it covers the post', function (): void {
    $page = openXComposer($this->owner, $this->x, 'Read https://acme.com/post');
    waitForText($page, '@x-balance-warning', '$0.10');

    setSignedInWalletBalance(5_000_000);

    waitForGone($page, '@x-balance-warning', seconds: 40);
    waitForState($page, '@composer-submit', "element.dataset.scheduleMode === 'now' && !element.hasAttribute('aria-disabled')");

    $page->assertNoJavaScriptErrors();
});

test('an owner without a subscription is sent to the plan tab from the X balance warning', function (): void {
    putOnGenericTrial($this->owner->account);

    $page = openXComposer($this->owner, $this->x, 'Read https://acme.com/post');
    waitFor($page, '@x-balance-subscribe');
    waitForState($page, '@composer-submit', "element.dataset.scheduleMode === 'now' && element.getAttribute('aria-disabled') === 'true'");

    $page->assertMissing('@x-balance-top-up')
        ->assertAttribute('@x-balance-subscribe', 'href', route('app.billing.index', ['tab' => 'plan'], absolute: false))
        ->assertNoJavaScriptErrors();
});

test('a post the balance does not cover can still be scheduled', function (): void {
    $page = openXComposer($this->owner, $this->x, 'Read https://acme.com/post');
    waitFor($page, '@x-balance-warning');

    $page->click('@composer-schedule-trigger')
        ->click('@composer-schedule-custom');
    waitFor($page, '@composer-schedule-done');
    $page->click('@composer-schedule-done');
    waitForState($page, '@composer-submit', "element.dataset.scheduleMode === 'custom' && !element.hasAttribute('aria-disabled')");
    waitForText($page, '@x-balance-warning', 'before its scheduled time');

    $page->click('@composer-submit');
    waitForDatabase($page, fn (): bool => Post::query()->where('status', PostStatus::Scheduled)->exists());

    $page->assertNoJavaScriptErrors();
});

test('a collapsed X card counts the balance issue only while publishing now', function (): void {
    $bluesky = SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->owner->current_workspace_id]);
    connectAiTo($this->owner);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.posts.index'));
    waitFor($page, '@posts-new-post');
    $page->click('@posts-new-post');
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, '@composer-add-account');
    $page->click('@composer-add-account')
        ->click("@composer-account-option-{$this->x->id}")
        ->click("@composer-account-option-{$bluesky->id}")
        ->fill('@composer-base-content', 'Read https://acme.com/post')
        ->click('@composer-next');
    waitFor($page, "@composer-expand-{$bluesky->id}");
    $page->click("@composer-expand-{$bluesky->id}");
    waitFor($page, "@composer-expand-{$this->x->id}");
    $page->click('@composer-schedule-trigger')
        ->click('@composer-schedule-now');
    waitForText($page, "@composer-issues-{$this->x->id}", '1');

    $page->click('@composer-schedule-trigger')
        ->click('@composer-schedule-custom');
    waitFor($page, '@composer-schedule-done');
    $page->click('@composer-schedule-done');
    waitForGone($page, "@composer-issues-{$this->x->id}");

    $page->assertNoJavaScriptErrors();
});

test('a member is told who can add funds', function (): void {
    $member = workspaceMember($this->owner->currentWorkspace, 'member');

    $page = openXComposer($member, $this->x, 'Read acme.com');
    waitForText($page, '@x-balance-warning', 'Ana Owner');

    waitForState($page, '@composer-submit', "element.dataset.scheduleMode === 'now' && element.getAttribute('aria-disabled') === 'true'");

    $page->assertMissing('@x-balance-top-up')
        ->assertNoJavaScriptErrors();
});

test('a post the balance covers shows no warning and no cost', function (): void {
    $page = openXComposer($this->owner, $this->x, 'Hello from X');
    waitForState($page, "@composer-caption-{$this->x->id}", "element.value === 'Hello from X'");
    letPageRun($page, 300);

    $page->assertMissing('@x-balance-warning')
        ->assertDontSee('$0.015')
        ->click('@composer-schedule-trigger')
        ->click('@composer-schedule-now');
    waitForState($page, '@composer-submit', "element.dataset.scheduleMode === 'now'");

    $page->assertAttributeMissing('@composer-submit', 'aria-disabled')
        ->assertNoJavaScriptErrors();
});

test('with the wallet off the X card shows no balance warning', function (): void {
    config()->set('trypost.wallet.enabled', false);

    $page = openXComposer($this->owner, $this->x, 'Read https://acme.com/post');
    waitForState($page, "@composer-caption-{$this->x->id}", "element.value === 'Read https://acme.com/post'");
    letPageRun($page, 300);

    $page->assertMissing('@x-balance-warning')
        ->assertNoJavaScriptErrors();
});

test('a thread reply counts against the balance', function (): void {
    $page = openXComposer($this->owner, $this->x, 'Hello');
    waitFor($page, '@thread-start');
    $page->assertMissing('@x-balance-warning')
        ->click('@thread-start');
    waitFor($page, '@thread-reply-0');
    $page->fill('@thread-reply-0', 'see acme.io');
    waitForText($page, '@x-balance-warning', '$0.10');

    $page->assertNoJavaScriptErrors();
});

test('stored thread replies cost nothing on a channel whose replies are off', function (): void {
    config()->set('trypost.platforms.x.permissions.thread_replies', ['scopes' => ['tweet.moderate.write']]);
    $post = Post::factory()->forAccount($this->x)->create([
        'user_id' => $this->owner->id,
        'content' => '<p>Hello</p>',
        'meta' => ['thread_replies' => [['text' => 'see acme.io', 'media' => []]]],
    ]);
    connectAiTo($this->owner);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.posts.edit', $post));
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, "@composer-caption-{$this->x->id}");
    letPageRun($page, 300);

    $page->assertMissing('@x-balance-warning')
        ->assertNoJavaScriptErrors();
});

test('two X channels are summed against the balance', function (): void {
    Wallet::query()->update(['balance_micros' => 20_000]);
    $second = SocialAccount::factory()->x()->create(['workspace_id' => $this->owner->current_workspace_id]);
    connectAiTo($this->owner);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.posts.create'));
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, '@composer-add-account');
    $page->click('@composer-add-account')
        ->click("@composer-account-option-{$this->x->id}")
        ->click("@composer-account-option-{$second->id}");
    waitFor($page, "@composer-caption-{$this->x->id}");
    $page->fill("@composer-caption-{$this->x->id}", 'Hello');
    waitForText($page, '@x-balance-warning', '$0.02');

    $page->assertNoJavaScriptErrors();
});

test('a member whose posts need approval sees the warning and can still send the post for approval', function (): void {
    $schedule = PostingSchedule::empty();
    foreach (range(0, 6) as $day) {
        $schedule = $schedule->withTime($day, now()->utc()->addHours(6)->format('H:00'));
    }
    $this->x->update(['timezone' => 'UTC', 'posting_schedule' => $schedule]);
    $member = workspaceMember($this->owner->currentWorkspace, 'approval', ['timezone' => 'UTC']);

    $page = openXComposer($member, $this->x, 'Read https://acme.com/post');
    waitFor($page, '@x-balance-warning');
    waitForState($page, '@composer-submit', "!element.hasAttribute('aria-disabled')");

    $page->click('@composer-submit');
    waitForDatabase($page, fn (): bool => Post::query()->where('status', PostStatus::PendingApproval)->exists());

    $page->assertNoJavaScriptErrors();
});
