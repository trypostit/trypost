<?php

declare(strict_types=1);

use App\Models\User;

test('an admin blocks and unblocks a user while staying on the activity tab', function (): void {
    $admin = admin();
    $user = User::factory()->create(['name' => 'Spammer']);

    $this->actingAs($admin);

    $page = visit(route('admin.users.show', ['user' => $user, 'tab' => 'activity']));

    waitFor($page, '@admin-user-activity');
    waitFor($page, '@admin-block-user');
    $page->click('@admin-block-user');
    waitForOpen($page, '@block-user-dialog');
    $page->fill('@block-user-reason', 'Posting spam links');
    $page->click('@block-user-submit');

    waitFor($page, '@admin-user-blocked');
    waitForGone($page, '@block-user-dialog');
    waitFor($page, '@admin-user-activity');
    $page->assertSeeIn('@admin-user-blocked', 'Posting spam links')
        ->assertVisible('@admin-unblock-user')
        ->assertNoJavaScriptErrors();

    expect($user->fresh()->isBlocked())->toBeTrue();

    $page->click('@admin-unblock-user');
    waitForGone($page, '@admin-user-blocked');
    waitFor($page, '@admin-user-activity');
    $page->assertVisible('@admin-block-user')->assertNoJavaScriptErrors();

    expect($user->fresh()->isBlocked())->toBeFalse();
});

test('the users tabs follow the selected status', function (): void {
    $admin = admin();
    $blocked = User::factory()->blocked()->create();
    $this->actingAs($admin);

    $page = visit(route('admin.users.index'));

    waitFor($page, '@admin-users-filter-blocked');
    $page->click('@admin-users-filter-blocked');

    waitForState($page, '@admin-users-filter-blocked', "element.dataset.state === 'active'");
    waitForCondition($page, "location.search.includes('status=blocked')");
    waitForGone($page, "@admin-user-{$admin->id}");
    waitForCount($page, '@admin-users [data-testid^="admin-user-blocked-"]', 1);
    letPageRun($page, 1000);

    waitForState($page, '@admin-users-filter-blocked', "element.dataset.state === 'active'");
    $page->assertVisible("@admin-user-blocked-{$blocked->id}")
        ->assertNoJavaScriptErrors();
});

test('a blocked user offers Unblock but never View as', function (): void {
    $admin = admin();
    $blocked = workspaceOwner(['blocked_at' => now(), 'blocked_reason' => 'Spam']);
    $this->actingAs($admin);

    $page = visit(route('admin.users.show', $blocked));

    waitFor($page, '@admin-unblock-user');
    $page->assertMissing('@admin-impersonate-user')
        ->assertMissing('@admin-block-user')
        ->assertNoJavaScriptErrors();
});

test('another admin\'s page offers no action', function (): void {
    $admin = admin();
    $otherAdmin = User::factory()->create();
    config()->set('admin.emails', [$admin->email, $otherAdmin->email]);
    $this->actingAs($admin);

    $page = visit(route('admin.users.show', $otherAdmin));

    waitFor($page, '@admin-user');
    $page->assertMissing('@admin-impersonate-user')
        ->assertMissing('@admin-block-user')
        ->assertMissing('@admin-unblock-user')
        ->assertNoJavaScriptErrors();
});
