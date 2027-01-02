<?php

declare(strict_types=1);

use App\Support\Admin\Impersonation;
use Illuminate\Support\Facades\DB;

test('an admin views the app as a user and stops from the banner', function (): void {
    $admin = admin();
    $user = workspaceOwner(['name' => 'Grace', 'email' => 'grace@example.test']);
    connectAiTo($user);

    $this->actingAs($admin);

    $page = visit(route('admin.users.show', $user));

    waitFor($page, '@admin-impersonate-user');
    $page->click('@admin-impersonate-user');

    waitFor($page, '@impersonation-banner');
    $page->assertSeeIn('@impersonation-banner', 'grace@example.test')
        ->assertScript('Boolean(window.dataLayer?.some((entry) => entry.user_email === "grace@example.test"))', false)
        ->assertNoJavaScriptErrors();

    $page->click('@impersonation-stop');

    waitFor($page, '@admin-user');
    $page->assertPathIs(route('admin.users.show', $user, absolute: false))
        ->assertMissing('@impersonation-banner')
        ->assertNoJavaScriptErrors();
});

test('browser history reloads the calendar as the restored admin after impersonation ends', function (): void {
    $admin = workspaceOwner([], ['name' => 'Admin Studio']);
    $user = workspaceOwner([], ['name' => 'Customer Studio']);
    config(['admin.emails' => [$admin->email]]);

    foreach ([$admin, $user] as $owner) {
        subscribeAccount($owner->account);
        connectAiTo($owner);
    }

    $this->actingAs($admin);
    $page = visit(route('admin.users.show', $user));
    waitFor($page, '@admin-impersonate-user');

    $page->click('@admin-impersonate-user');
    waitForText($page, '@sidebar-workspace-menu', 'Customer Studio');

    $page->click('@impersonation-stop');
    waitFor($page, '@admin-user');

    $page->back();
    waitForText($page, '@sidebar-workspace-menu', 'Admin Studio');
    $page->assertMissing('@impersonation-banner')->assertNoJavaScriptErrors();

    $page->forward();
    waitFor($page, '@admin-user');
    $page->assertMissing('@impersonation-banner')->assertNoJavaScriptErrors();
});

test('an admin viewing as a user without a plan can stop from the welcome steps', function (): void {
    $admin = admin();
    $user = workspaceOwner(['name' => 'No Plan', 'email' => 'noplan@example.test']);

    $this->actingAs($admin);

    $page = visit(route('admin.users.show', $user));

    waitFor($page, '@admin-impersonate-user');
    $page->click('@admin-impersonate-user');

    waitFor($page, '@impersonation-banner');
    $page->assertPathBeginsWith(route('app.welcome', absolute: false))
        ->assertSeeIn('@impersonation-banner', 'noplan@example.test');

    $page->click('@impersonation-stop');

    waitFor($page, '@admin-user');
    $page->assertMissing('@impersonation-banner')->assertNoJavaScriptErrors();
});

test('the banner stays on the page that authorizes an AI app, so an admin never connects one as the user unknowingly', function (): void {
    $admin = admin();
    $user = workspaceOwner(['name' => 'Grace', 'email' => 'grace@example.test']);
    subscribeAccount($user->account);
    $clientId = mcpOauthClient('Some Agent');
    DB::table('oauth_clients')->where('id', $clientId)->update(['redirect_uris' => json_encode(['https://client.example/callback'])]);

    $this->actingAs($user)->withSession([Impersonation::SESSION_KEY => $admin->id]);

    $page = visit(route('passport.authorizations.authorize', oauthAuthorizeQuery($clientId)));

    waitFor($page, '@impersonation-banner');
    $page->assertSeeIn('@impersonation-banner', 'grace@example.test')->assertNoJavaScriptErrors();
});

test('the profile of an impersonated user offers no account deletion', function () {
    $this->actingAs(workspaceOwner())->withSession([Impersonation::SESSION_KEY => admin()->id]);

    $page = visit(route('app.profile.edit'));

    waitFor($page, '@impersonation-banner');
    waitFor($page, '@update-profile-button');
    $page->assertMissing('@delete-account-button')->assertNoJavaScriptErrors();
});
