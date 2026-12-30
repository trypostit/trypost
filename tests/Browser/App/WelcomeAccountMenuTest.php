<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\User;
use Stripe\StripeClient;

beforeEach(function () {
    config(['trypost.self_hosted' => false]);
});

test('an owner who never subscribed deletes their account from Welcome', function (int $width, int $height) {
    $owner = workspaceOwner();
    $workspaceId = $owner->current_workspace_id;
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

    setBrowserStorageItem($page, $owner, 'composer.autosave', ['content' => 'Private draft'], $workspaceId);
    $page->click('@delete-account-button');
    waitFor($page, '@delete-account-password');
    $page->assertMissing('@delete-account-balance-warning')
        ->fill('@delete-account-password', 'password')
        ->click('@delete-account-confirm');
    waitForPath($page, route('login', absolute: false));
    waitForCondition($page, '('.browserStorageItemJs($owner, 'composer.autosave', $workspaceId).') === null');

    $page->assertNoJavaScriptErrors();
    expect(User::find($owner->id))->toBeNull()
        ->and(Account::find($owner->account_id))->toBeNull();
})->with([
    'desktop' => [1280, 900],
    'phone' => [390, 844],
]);

test('a member without app access goes to their profile and back to the subscription screen', function () {
    $this->actingAs(workspaceMember(workspaceOwner()->currentWorkspace));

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

test('logging out from the Welcome account menu removes the unfinished posts', function () {
    $owner = workspaceOwner();
    $this->actingAs($owner);

    $page = visit(route('app.welcome.persona'));
    waitFor($page, '@welcome-account-menu');
    setBrowserStorageItem($page, $owner, 'composer.autosave', ['content' => 'Private draft'], $owner->current_workspace_id);

    $page->click('@welcome-account-menu');
    waitForOpen($page, '@welcome-account-menu-content');
    $page->click('@logout-button');
    waitForGone($page, '@welcome-account-menu');

    $page->assertNoJavaScriptErrors();
    $this->assertGuest();
    expect(browserStorageItem($page, $owner, 'composer.autosave', $owner->current_workspace_id))->toBeNull();
});

test('an owner on the trial without a card keeps the settings sidebar on their profile', function () {
    $owner = workspaceOwner();
    putOnGenericTrial($owner->account);
    $this->actingAs($owner->fresh());

    $page = visit(route('app.profile.edit'));
    waitFor($page, '@settings-sidebar');

    $page->assertMissing('@welcome-account-menu')
        ->assertNoJavaScriptErrors();
});

test('an owner with a balance is told it is lost with the account', function () {
    config(['trypost.wallet.enabled' => true]);
    $owner = workspaceOwner();
    fundWalletThroughLedger($owner->account->wallet, 12_400_000);
    $this->actingAs($owner->fresh());

    $page = visit(route('app.profile.edit'))->resize(390, 844);
    waitFor($page, '@delete-account-button');
    $page->assertMissing('@delete-account-balance-warning')->click('@delete-account-button');
    waitForOpen($page, '[role="dialog"]');
    waitForText($page, '@delete-account-balance-warning', '$12.40');

    $page->assertNoJavaScriptErrors();
});

test('a deletion Stripe refuses keeps the unfinished posts', function () {
    $owner = workspaceOwner();
    subscribeAccount($owner->account);
    app()->bind(StripeClient::class, fn () => throw new RuntimeException('stripe unavailable'));
    $this->actingAs($owner->fresh());

    $page = visit(route('app.profile.edit'));
    waitFor($page, '@delete-account-button');
    setBrowserStorageItem($page, $owner, 'composer.autosave', ['content' => 'Private draft'], $owner->current_workspace_id);
    $page->click('@delete-account-button');
    waitFor($page, '@delete-account-password');
    $page->fill('@delete-account-password', 'password')
        ->click('@delete-account-confirm');
    waitForText($page, '[data-sonner-toast]', __('settings.flash.delete_failed_billing'));

    $page->assertNoJavaScriptErrors();
    $this->assertModelExists($owner);
    expect(browserStorageItem($page, $owner, 'composer.autosave', $owner->current_workspace_id))->toBe(['content' => 'Private draft']);
});
