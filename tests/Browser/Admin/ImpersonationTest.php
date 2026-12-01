<?php

declare(strict_types=1);

use App\Support\Admin\Impersonation;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Uri;
use Inertia\Support\Header;
use Pest\Browser\Api\AwaitableWebpage;

test('an admin views the app as a user and stops from the banner', function () {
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

test('browser history reloads the calendar as the restored admin after impersonation ends', function () {
    $admin = workspaceOwner([], ['name' => 'Admin Studio']);
    $user = workspaceOwner([], ['name' => 'Customer Studio']);
    config(['trypost.admin.emails' => [$admin->email]]);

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

test('the calendar in another tab follows both changes of identity', function () {
    $admin = workspaceOwner([], ['name' => 'Admin Studio']);
    $user = workspaceOwner([], ['name' => 'Customer Studio']);
    config(['trypost.admin.emails' => [$admin->email]]);

    foreach ([$admin, $user] as $owner) {
        subscribeAccount($owner->account);
        connectAiTo($owner);
    }

    $this->actingAs($admin);
    $page = visit(route('admin.users.show', $user));
    waitFor($page, '@admin-impersonate-user');

    $calendarUrl = (string) Uri::of($page->page()->url())->withPath(route('app.calendar', absolute: false));
    $calendar = new AwaitableWebpage($page->page()->context()->newPage()->goto($calendarUrl), $calendarUrl);
    waitForText($calendar, '@sidebar-workspace-menu', 'Admin Studio');

    $page->click('@admin-impersonate-user');
    waitForText($calendar, '@sidebar-workspace-menu', 'Customer Studio');
    waitFor($calendar, '@impersonation-banner');

    $page->click('@impersonation-stop');
    waitForText($calendar, '@sidebar-workspace-menu', 'Admin Studio');

    $calendar->assertMissing('@impersonation-banner')->assertNoJavaScriptErrors();
    $page->assertNoJavaScriptErrors();
});

test('the tab receiving a history reset in a partial response reloads the full page', function () {
    $user = workspaceOwner();
    subscribeAccount($user->account);
    $this->actingAs($user);

    $sentHistoryReset = false;
    $reloadedAfterHistoryReset = false;
    Event::listen(RequestHandled::class, function (RequestHandled $event) use (&$sentHistoryReset, &$reloadedAfterHistoryReset): void {
        if (! $event->request->routeIs('app.mcp.index')) {
            return;
        }

        if (! $event->request->hasHeader(Header::INERTIA)) {
            $reloadedAfterHistoryReset = $sentHistoryReset;

            return;
        }

        if ($sentHistoryReset || ! $event->request->hasHeader(Header::PARTIAL_COMPONENT) || ! $event->response instanceof JsonResponse) {
            return;
        }

        $event->response->setData([...$event->response->getData(true), 'clearHistory' => true]);
        $sentHistoryReset = true;
    });

    $page = visit(route('app.mcp.index'));
    waitForDatabase($page, function () use (&$reloadedAfterHistoryReset): bool {
        return $reloadedAfterHistoryReset;
    });
    waitFor($page, '@mcp-tab-connected');

    $page->assertNoJavaScriptErrors();
});

test('an admin viewing as a user without a plan can stop from the welcome steps', function () {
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

test('the banner stays on the page that authorizes an AI app, so an admin never connects one as the user unknowingly', function () {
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
