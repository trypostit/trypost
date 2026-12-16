<?php

declare(strict_types=1);

use App\Enums\Integration\Integration;
use App\Models\AccessToken;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Str;

const CLAUDE_DIRECTORY_URL = 'https://claude.ai/directory/trypost';
const CHATGPT_DIRECTORY_URL = 'https://chatgpt.com/plugins/plugin_asdk_app_6ad0fbec07f4819191139b8a00f5f129';
const CLAUDE_CONNECTOR_URL = 'https://claude.ai/new?modal=add-custom-connector#customize/connectors/yours';
const CHATGPT_CONNECTOR_URL = 'https://chatgpt.com/plugins#settings/Connectors?create-connector=true&redirectAfter=%2Fplugins';

function integrationsUser(string $access = 'admin', bool $selfHosted = false): User
{
    config(['trypost.self_hosted' => $selfHosted]);

    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'account_id' => $owner->account_id,
        'user_id' => $owner->id,
    ]);
    $workspace->members()->attach($owner->id, membershipPivot('admin'));
    $owner->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($owner->account);

    if ($access === 'admin') {
        return $owner->fresh();
    }

    $member = User::factory()->create([
        'account_id' => $owner->account_id,
        'current_workspace_id' => $workspace->id,
    ]);
    $workspace->members()->attach($member->id, membershipPivot($access));

    return $member->fresh();
}

test('every card opens its integration, and the back link returns to the list', function (string $integration) {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.index'));
    waitFor($page, "@integration-card-{$integration}");
    $page->click("@integration-card-{$integration}");
    waitForPath($page, route('app.integrations.show', $integration, absolute: false));
    waitFor($page, '@integration-back');

    $page->assertAttribute('@settings-nav-integrations', 'data-active', 'true')
        ->click('@integration-back');
    waitForPath($page, route('app.integrations.index', absolute: false));

    $page->assertNoJavaScriptErrors();
})->with(array_column(Integration::cases(), 'value'));

test('every page has one main action, next to its name', function (string $integration, string $action) {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.show', $integration));
    waitFor($page, "@integration-header {$action}");

    $page->assertVisible('@integration-hero')
        ->assertNoJavaScriptErrors();
})->with([
    'Claude' => ['claude', '@integration-open'],
    'ChatGPT' => ['chatgpt', '@integration-open'],
    'n8n' => ['n8n', '@integration-create-key'],
    'Zapier' => ['zapier', '@integration-create-key'],
]);

test('a self-hosted install lists no Zapier card', function () {
    $this->actingAs(integrationsUser(selfHosted: true));

    $page = visit(route('app.integrations.index'));
    waitFor($page, '@integration-card-n8n');

    $page->assertNotPresent('@integration-card-zapier')
        ->assertNoJavaScriptErrors();
});

test('on Cloud an AI opens from its directory page, with nothing to paste', function (string $integration, string $url) {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.show', $integration));
    waitFor($page, '@integration-open');

    $page->assertAttribute('@integration-open', 'href', $url)
        ->assertNotPresent('@integration-connector-url')
        ->assertNoJavaScriptErrors();
})->with([
    'Claude' => ['claude', CLAUDE_DIRECTORY_URL],
    'ChatGPT' => ['chatgpt', CHATGPT_DIRECTORY_URL],
]);

test('on a self-hosted install an AI is added by hand with this install\'s address', function (string $integration, string $url) {
    $this->actingAs(integrationsUser(selfHosted: true));

    $page = visit(route('app.integrations.show', $integration));
    waitFor($page, '@integration-connector-url');

    $page->assertAttribute('@integration-open', 'href', $url)
        ->assertSeeIn('@integration-connector-name', 'TryPost')
        ->assertSeeIn('@integration-connector-url', route('mcp.trypost'))
        ->assertNoJavaScriptErrors();
})->with([
    'Claude' => ['claude', CLAUDE_CONNECTOR_URL],
    'ChatGPT' => ['chatgpt', CHATGPT_CONNECTOR_URL],
]);

test('an admin generates the API key without leaving the page, and it is shown once', function (string $integration) {
    $user = integrationsUser();
    $this->actingAs($user);
    $path = route('app.integrations.show', $integration, absolute: false);

    $page = visit(route('app.integrations.show', $integration));
    waitFor($page, '@integration-create-key');
    $page->assertVisible('@integration-manage-keys')
        ->click('@integration-create-key');
    waitFor($page, '@token-name');
    $page->fill('@token-name', 'Automation key')
        ->click('@create-api-key-submit');
    waitFor($page, '@api-key-generated-dialog');

    $page->assertPathIs($path);
    expect(AccessToken::query()->where('user_id', $user->id)->where('name', 'Automation key')->exists())->toBeTrue();

    $page->navigate(route('app.integrations.show', $integration));
    waitFor($page, '@integration-create-key');

    $page->assertNotPresent('@api-key-generated-dialog')
        ->assertNoJavaScriptErrors();
})->with(['n8n', 'zapier']);

test('a key already shown does not come back with the browser Back button', function () {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.show', Integration::N8n));
    waitFor($page, '@integration-create-key');
    $page->click('@integration-create-key');
    waitFor($page, '@token-name');
    $page->fill('@token-name', 'Automation key')
        ->click('@create-api-key-submit');
    waitForOpen($page, '@api-key-generated-dialog');
    $page->click('@api-key-generated-done');
    waitForGone($page, '@api-key-generated-dialog');
    $page->click('@integration-manage-keys');
    waitForPath($page, route('app.api-keys.index', absolute: false));

    $page->script('history.back()');
    waitForPath($page, route('app.integrations.show', Integration::N8n, absolute: false));
    waitFor($page, '@integration-create-key');
    letPageRun($page, 1000);

    $page->assertNotPresent('@api-key-generated-dialog')
        ->assertNoJavaScriptErrors();
});

test('a member is told who can generate the key, without a button to do it', function (string $integration) {
    $this->actingAs(integrationsUser('member'));

    $page = visit(route('app.integrations.show', $integration));
    waitFor($page, '@integration-key-admin-only');

    $page->assertNotPresent('@integration-create-key')
        ->assertNotPresent('@integration-manage-keys')
        ->assertNoJavaScriptErrors();
})->with(['n8n', 'zapier']);

test('n8n shows the Base URL only on a self-hosted install', function () {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.show', Integration::N8n));
    waitFor($page, '@integration-package');
    $page->assertSeeIn('@integration-package', '@trypost/n8n-nodes-trypost')
        ->assertNotPresent('@integration-base-url');

    config(['trypost.self_hosted' => true]);
    $page->navigate(route('app.integrations.show', Integration::N8n));
    waitFor($page, '@integration-base-url');

    $page->assertSeeIn('@integration-base-url', Str::rtrim(config('app.url'), '/'))
        ->assertNoJavaScriptErrors();
});

test('the page celebrates when its own app connects, and ignores another one', function () {
    $user = integrationsUser();
    $this->actingAs($user);

    $page = visit(route('app.integrations.show', Integration::Claude));
    waitFor($page, '@integration-waiting');

    mcpAccessToken($user, mcpOauthClient('ChatGPT'), $user->currentWorkspace);
    letPageRun($page, 2500);
    $page->assertVisible('@integration-waiting')
        ->assertNotPresent('@integration-connected');

    mcpAccessToken($user, mcpOauthClient('Claude'), $user->currentWorkspace);
    waitFor($page, '@confetti-canvas');
    waitFor($page, '@integration-connected');

    $page->assertNotPresent('@integration-waiting')
        ->assertNoJavaScriptErrors();
});

test('an app already connected says so without confetti and keeps its steps', function () {
    $user = integrationsUser();
    connectAiTo($user);
    $this->actingAs($user);

    $page = visit(route('app.integrations.show', Integration::Claude));
    waitFor($page, '@integration-connected');
    letPageRun($page, 500);

    $page->assertNotPresent('@confetti-canvas')
        ->assertVisible('@integration-step-listed')
        ->click('@integration-see-connected');
    waitForPath($page, route('app.mcp.index', absolute: false));

    $page->assertNoJavaScriptErrors();
});

test('coming back after disconnecting the app shows it waiting again', function () {
    $user = integrationsUser();
    $token = mcpAccessToken($user, mcpOauthClient('Claude'), $user->currentWorkspace);
    $this->actingAs($user);

    $page = visit(route('app.integrations.show', Integration::Claude));
    waitFor($page, '@integration-connected');
    $page->click('@integration-see-connected');
    waitForPath($page, route('app.mcp.index', absolute: false));
    $token->delete();

    $page->script('history.back()');
    waitForPath($page, route('app.integrations.show', Integration::Claude, absolute: false));
    waitFor($page, '@integration-waiting');

    mcpAccessToken($user, mcpOauthClient('Claude'), $user->currentWorkspace);
    waitFor($page, '@integration-connected');

    $page->assertNoJavaScriptErrors();
});

test('any other MCP app gets the config to paste', function () {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.show', Integration::Mcp));
    waitFor($page, '@integration-config-toggle');
    $page->assertMissing('@integration-config')
        ->click('@integration-config-toggle');
    waitFor($page, '@integration-config');

    $page->assertSeeIn('@integration-config', '"mcpServers"')
        ->assertSeeIn('@integration-config', route('mcp.trypost'))
        ->assertNotPresent('@integration-open')
        ->assertNoJavaScriptErrors();
});

test('a prompt is copied as it reads, and a workflow idea has nothing to copy', function () {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.show', Integration::Claude));
    waitFor($page, '@integration-example-week-copy');
    $page->script('window.__copied = []; navigator.clipboard.writeText = async (text) => { window.__copied.push(text); }; true;');
    $page->click('@integration-example-week-copy');
    waitForCondition($page, 'window.__copied.length === 1');

    expect($page->script('window.__copied'))->toBe([__('integrations.prompts.week')]);

    $page->navigate(route('app.integrations.show', Integration::N8n));
    waitFor($page, '@integration-example-sheet');

    $page->assertNotPresent('@integration-example-sheet-copy')
        ->assertNoJavaScriptErrors();
});
