<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\User;
use App\Models\Workspace;

beforeEach(function () {
    config(['trypost.self_hosted' => false]);
});

function welcomeAccountOwner(): User
{
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create(['account_id' => $owner->account_id, 'user_id' => $owner->id]);
    $workspace->members()->attach($owner->id, membershipPivot('admin'));
    $owner->update(['current_workspace_id' => $workspace->id]);

    return $owner->fresh();
}

function welcomeAccountMember(User $owner): User
{
    $member = User::factory()->create(['account_id' => $owner->account_id]);
    $owner->currentWorkspace->members()->attach($member->id, membershipPivot('member'));
    $member->update(['current_workspace_id' => $owner->current_workspace_id]);

    return $member->fresh();
}

test('an owner who never subscribed deletes their account from Welcome', function (int $width, int $height) {
    $owner = welcomeAccountOwner();
    $this->actingAs($owner);

    $page = visit(route('app.welcome.persona'))->resize($width, $height);
    waitFor($page, '@welcome-account-menu');

    $page->click('@welcome-account-menu');
    waitForOpen($page, '@welcome-account-menu-content');
    waitForText($page, '@welcome-account-email', $owner->email);
    waitForState($page, '@welcome-account-menu-content', 'element.getBoundingClientRect().left >= 0 && element.getBoundingClientRect().right <= window.innerWidth');

    $page->click('@welcome-account-profile');
    waitFor($page, '@delete-account-button');
    $page->assertRoute('app.profile.edit')
        ->assertMissing('@settings-sidebar')
        ->assertMissing('@app-sidebar-trigger')
        ->assertNoJavaScriptErrors();

    $page->click('@delete-account-button');
    waitFor($page, '@delete-account-password');
    $page->fill('@delete-account-password', 'password')
        ->click('@delete-account-confirm');
    waitForPath($page, route('login', absolute: false));

    $page->assertNoJavaScriptErrors();
    expect(User::find($owner->id))->toBeNull()
        ->and(Account::find($owner->account_id))->toBeNull();
})->with([
    'desktop' => [1280, 900],
    'phone' => [390, 844],
]);

test('a member without app access goes to their profile and back to the subscription screen', function () {
    $this->actingAs(welcomeAccountMember(welcomeAccountOwner()));

    $page = visit(route('app.welcome.subscription-required'));
    waitFor($page, '@welcome-account-menu');

    $page->click('@welcome-account-menu');
    waitForOpen($page, '@welcome-account-menu-content');
    $page->click('@welcome-account-profile');
    waitFor($page, '@delete-account-button');

    $page->click('@welcome-back');
    waitFor($page, '@welcome-subscription-required');

    $page->assertRoute('app.welcome.subscription-required')
        ->assertNoJavaScriptErrors();
});

test('the Welcome account menu logs out', function () {
    $this->actingAs(welcomeAccountOwner());

    $page = visit(route('app.welcome.persona'));
    waitFor($page, '@welcome-account-menu');

    $page->click('@welcome-account-menu');
    waitForOpen($page, '@welcome-account-menu-content');
    $page->click('@welcome-account-logout');
    waitForGone($page, '@welcome-account-menu');

    $page->assertNoJavaScriptErrors();
    $this->assertGuest();
});

test('a subscribed owner keeps the settings sidebar on their profile', function () {
    $owner = welcomeAccountOwner();
    subscribeAccount($owner->account);
    $this->actingAs($owner->fresh());

    $page = visit(route('app.profile.edit'));
    waitFor($page, '@settings-sidebar');

    $page->assertMissing('@welcome-account-menu')
        ->assertNoJavaScriptErrors();
});

test('an owner with a balance is told it is lost with the account', function () {
    config(['trypost.wallet.enabled' => true]);
    $owner = welcomeAccountOwner();
    fundWalletThroughLedger($owner->account->wallet, 12_400_000);
    $this->actingAs($owner->fresh());

    $page = visit(route('app.profile.edit'))->resize(390, 844);
    waitFor($page, '@delete-account-button');
    $page->assertMissing('@delete-account-balance-warning')->click('@delete-account-button');
    waitForOpen($page, '[role="dialog"]');
    waitForText($page, '@delete-account-balance-warning', '$12.40');

    $page->assertNoJavaScriptErrors();
});
