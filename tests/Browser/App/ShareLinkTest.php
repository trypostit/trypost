<?php

declare(strict_types=1);

use App\Enums\ShareLink\Status;
use App\Models\ShareLink;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

function shareLinkBrowserAdmin(): User
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['account_id' => $user->account_id, 'user_id' => $user->id, 'name' => 'Agency']);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    connectAiTo($user->fresh());

    return $user->fresh();
}

function shareLinkBrowserYouTube(): void
{
    $login = new SocialiteUser;
    $login->map(['id' => 'google-client']);
    $login->setToken('client-token')->setRefreshToken('client-refresh')->setExpiresIn(3600);

    $stub = Mockery::mock();
    $stub->shouldReceive('redirect')->andReturn(Mockery::mock([
        'getTargetUrl' => route('app.social.youtube.callback', ['code' => 'code-1']),
    ]));
    $stub->shouldReceive('user')->andReturn($login);
    $stub->shouldIgnoreMissing($stub);

    Socialite::shouldReceive('driver')->with('google')->andReturn($stub);

    Http::fake([
        config('trypost.platforms.youtube.data_api').'/channels*' => Http::response(['items' => [[
            'id' => 'UC_bakery',
            'snippet' => ['title' => 'Bakery Channel', 'customUrl' => '@bakery', 'thumbnails' => ['default' => ['url' => null]]],
            'statistics' => ['subscriberCount' => 10],
        ]]]),
        '*' => Http::response([]),
    ]);
}

test('an admin creates and copies a link from the connect dialog', function () {
    $user = shareLinkBrowserAdmin();
    $this->actingAs($user);

    $page = visit(route('app.workspace.channels'))->resize(1280, 900);

    $page->click('@channels-empty-connect');
    waitFor($page, '@connect-channel-share');
    $page->click('@connect-channel-share');
    waitFor($page, '@share-link-step');

    $page->type('@share-link-label', 'Bakery');
    $page->click('@share-link-create');
    waitFor($page, '@share-link-url');

    $link = ShareLink::query()->sole();

    expect($link->label)->toBe('Bakery')
        ->and($page->script('document.querySelector(\'[data-testid="share-link-url"]\').value'))->toBe($link->url());

    $page->script("Object.defineProperty(navigator, 'clipboard', { value: { writeText: (text) => { window.__copied = text; return Promise.resolve(); } }, configurable: true })");
    $page->click('@share-link-copy');
    waitForText($page, '@share-link-copy', __('share_links.generate.copied'));

    expect($page->script('window.__copied'))->toBe($link->url());

    $page->assertNoJavaScriptErrors();
});

test('an admin removes a link from the links tab', function () {
    $user = shareLinkBrowserAdmin();
    $this->actingAs($user);
    $link = ShareLink::factory()->for($user->currentWorkspace)->create(['created_by' => $user->id, 'label' => 'Bakery']);
    SocialAccount::factory()->for($user->currentWorkspace)->create();

    $page = visit(route('app.workspace.channels'))->resize(1280, 900);

    $page->click('@channels-tab-links');
    waitFor($page, "@share-link-row-{$link->id}");

    $page->click("@share-link-remove-{$link->id}");
    waitFor($page, '@share-link-remove-confirm');
    $page->click('@share-link-remove-confirm');
    waitForText($page, "@share-link-status-{$link->id}", __('share_links.manage.status.revoked'));

    expect($link->fresh()->status())->toBe(Status::Revoked);

    $page->assertNoJavaScriptErrors();
});

test('a client without an account connects a channel and can connect another', function () {
    $admin = shareLinkBrowserAdmin();
    $link = ShareLink::factory()->for($admin->currentWorkspace)->create(['created_by' => $admin->id]);
    shareLinkBrowserYouTube();

    $page = visit(route('share.show', $link->token))->resize(1280, 900);

    waitFor($page, '@share-title');
    $page->assertSeeIn('@share-title', 'Agency');

    $page->click('@connect-channel-youtube');
    waitFor($page, '@connect-finish');
    waitForWebFonts($page);
    waitForState($page, '[data-testid="connect-identity-youtube:UC_bakery"]', "element.dataset.selected === 'true'");
    $page->click('@connect-finish');

    waitFor($page, '@share-connected');
    $account = SocialAccount::query()->sole();

    waitFor($page, "@share-connected-{$account->id}");
    $page->assertSee(__('share_links.page.connect_another'));

    expect($account->share_link_id)->toBe($link->id)
        ->and($account->workspace_id)->toBe($admin->current_workspace_id);

    $page->assertNoJavaScriptErrors();
});

test('a client sees that a removed link no longer works', function () {
    $admin = shareLinkBrowserAdmin();
    $link = ShareLink::factory()->for($admin->currentWorkspace)->create(['created_by' => $admin->id, 'revoked_at' => now()]);

    $page = visit(route('share.show', $link->token))->resize(1280, 900);

    waitForState($page, '@share-unavailable', "element.dataset.status === 'revoked'");
    $page->assertSee(__('share_links.page.states.revoked.title'));

    $page->assertNoJavaScriptErrors();
});
