<?php

declare(strict_types=1);

use App\Enums\Integration\Integration;
use App\Models\AccessToken;
use App\Models\User;

const CLAUDE_DIRECTORY_URL = 'https://claude.ai/directory/trypost';
const CHATGPT_DIRECTORY_URL = 'https://chatgpt.com/plugins/plugin_asdk_app_6ad0fbec07f4819191139b8a00f5f129';
const ZAPIER_INVITE_URL = 'https://zapier.com/developer/public-invite/252364/7e8817477860447eadb77bb30ee35fb6/';

function integrationsUser(string $access = 'owner', bool $selfHosted = false): User
{
    config(['trypost.self_hosted' => $selfHosted]);

    $owner = workspaceOwner();
    subscribeAccount($owner->account);

    if ($access === 'owner') {
        return $owner->fresh();
    }

    return workspaceMember($owner->currentWorkspace, $access);
}

function generateIntegrationKey(mixed $page, string $name): string
{
    waitFor($page, '@integration-create-key');
    $page->click('@integration-create-key');
    waitFor($page, '@token-name');
    $page->fill('@token-name', $name)
        ->click('@create-api-key-submit');
    waitForOpen($page, '@api-key-generated-dialog');
    $page->script('window.__copied = []; navigator.clipboard.writeText = async (text) => { window.__copied.push(text); }; true;');
    $page->click('@api-key-generated-copy');
    waitForCondition($page, 'window.__copied.length === 1');

    return $page->script('window.__copied[0]');
}

test('every card opens its integration, and the back link returns to the list', function (Integration $integration): void {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.index'));
    waitFor($page, "@integration-card-{$integration->value}");
    $page->click("@integration-card-{$integration->value}");
    waitForPath($page, route('app.integrations.show', $integration, absolute: false));
    waitFor($page, '@integration-back');

    $page->assertAttribute('@settings-nav-integrations', 'data-active', 'true')
        ->click('@integration-back');
    waitForPath($page, route('app.integrations.index', absolute: false));

    $page->assertNoJavaScriptErrors();
})->with(Integration::cases());

test('every page has one main action, next to its name', function (string $integration, string $action): void {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.show', $integration));
    waitFor($page, "@integration-header {$action}");

    waitForCount($page, '@integration-header :is(a, button)', 1);

    $page->assertVisible('@integration-hero')
        ->assertNoJavaScriptErrors();
})->with([
    'Claude' => ['claude', '@integration-open'],
    'ChatGPT' => ['chatgpt', '@integration-open'],
    'n8n' => ['n8n', '@integration-create-key'],
    'Zapier' => ['zapier', '@integration-create-key'],
]);

test('a self-hosted install lists only other MCP apps, and their page opens', function (): void {
    $this->actingAs(integrationsUser(selfHosted: true));

    $page = visit(route('app.integrations.index'));
    waitFor($page, '@integration-card-mcp');
    expect(elementsMap($page, '[data-testid^="integration-card-"]', 'element.dataset.testid'))->toBe(['integration-card-mcp']);

    $page->click('@integration-card-mcp');
    waitForPath($page, route('app.integrations.show', Integration::Mcp, absolute: false));
    waitForText($page, '@integration-connector-url', route('mcp.trypost'));

    $page->assertNoJavaScriptErrors();
});

test('every page shows its steps and examples in order, with no missing copy', function (string $integration, array $steps, array $examples): void {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.show', $integration));
    waitFor($page, '@integration-page');

    expect(elementsMap($page, '[data-testid^="integration-step-"]', 'element.dataset.testid'))
        ->toBe(collect($steps)->map(fn (string $step): string => "integration-step-{$step}")->all())
        ->and(elementsMap($page, 'li[data-testid^="integration-example-"]', 'element.dataset.testid'))
        ->toBe(collect($examples)->map(fn (string $example): string => "integration-example-{$example}")->all());

    $page->assertDontSeeIn('@integration-page', 'integrations.')
        ->assertDontSeeIn('@integration-page', 'mcp.')
        ->assertDontSeeIn('@integration-page', ':name')
        ->assertNoJavaScriptErrors();
})->with([
    'ChatGPT' => ['chatgpt', ['listed', 'login', 'ask'], ['week', 'draft']],
    'Claude' => ['claude', ['listed', 'login', 'ask'], ['week', 'draft']],
    'n8n' => ['n8n', ['api_key', 'n8n_node', 'n8n_credential', 'n8n_build'], ['sheet', 'rss', 'notion', 'agent']],
    'Zapier' => ['zapier', ['api_key', 'zapier_open', 'zapier_connection', 'zapier_build'], ['sheet', 'wordpress', 'slack', 'trello']],
]);

test('each AI links to its setup guide', function (string $integration, string $url): void {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.show', $integration));
    waitFor($page, '@integration-guide');

    $page->assertAttribute('@integration-guide', 'href', $url)
        ->assertNoJavaScriptErrors();
})->with([
    'ChatGPT' => ['chatgpt', 'https://docs.trypost.it/ai/chatgpt'],
    'Claude' => ['claude', 'https://docs.trypost.it/ai/claude'],
    'other MCP apps' => ['mcp', 'https://docs.trypost.it/ai/introduction'],
]);

test('an automation opens from its step and never waits for an AI to connect', function (string $integration, string $step, string $url): void {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.show', $integration));
    waitFor($page, "@integration-step-{$step} @integration-open");

    $page->assertAttribute('@integration-open', 'href', $url)
        ->assertNotPresent('@integration-waiting')
        ->assertNotPresent('@integration-connected')
        ->assertNotPresent('@integration-guide')
        ->assertNoJavaScriptErrors();
})->with([
    'n8n' => ['n8n', 'n8n_node', 'https://n8n.io/integrations/trypost/'],
    'Zapier' => ['zapier', 'zapier_open', ZAPIER_INVITE_URL],
]);

test('on Cloud an AI opens from its directory page, with nothing to paste', function (string $integration, string $url): void {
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

test('an admin generates a working API key without leaving the page', function (string $access, string $integration): void {
    $this->actingAs(integrationsUser($access));
    $path = route('app.integrations.show', $integration, absolute: false);

    $page = visit(route('app.integrations.show', $integration));
    waitFor($page, '@integration-manage-keys');
    $page->assertNotPresent('@integration-key-admin-only');
    $key = generateIntegrationKey($page, 'Automation key');

    $page->assertPathIs($path)
        ->assertNoJavaScriptErrors();
    expect(AccessToken::query()->where('name', 'Automation key')->exists())->toBeTrue();
    $this->withToken($key)->getJson(route('api.posts.index'))->assertOk();
})->with([
    'the owner, on n8n' => ['owner', 'n8n'],
    'another admin, on Zapier' => ['admin', 'zapier'],
]);

test('a second key generated on the same page shows its own value', function (): void {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.show', Integration::N8n));
    $first = generateIntegrationKey($page, 'First key');
    $page->click('@api-key-generated-done');
    waitForGone($page, '@api-key-generated-dialog');
    $second = generateIntegrationKey($page, 'Second key');

    expect($second)->not->toBe($first);
    $page->assertNoJavaScriptErrors();
});

test('a key already shown does not come back with the browser Back button', function (): void {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.show', Integration::N8n));
    generateIntegrationKey($page, 'Automation key');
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

test('a member is told who can generate the key, without a button to do it', function (string $access, string $integration, string $name): void {
    $this->actingAs(integrationsUser($access));

    $page = visit(route('app.integrations.show', $integration));
    waitFor($page, '@integration-key-admin-only');

    $page->assertSeeIn('@integration-key-admin-only', "To connect {$name}, a workspace admin needs to generate this key.")
        ->assertNotPresent('@integration-create-key')
        ->assertNotPresent('@integration-manage-keys')
        ->assertNoJavaScriptErrors();
})->with([
    'a member, on n8n' => ['member', 'n8n', 'n8n'],
    'a member who needs approval, on Zapier' => ['approval', 'zapier', 'Zapier'],
]);

test('n8n gives the name of its package to install', function (): void {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.show', Integration::N8n));
    waitForText($page, '@integration-package', '@trypost/n8n-nodes-trypost');

    $page->assertNoJavaScriptErrors();
});

test('the page celebrates when its own app connects, and ignores another one', function (): void {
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

test('other MCP apps notice Claude Code, and celebrate again when a second app connects', function (bool $selfHosted): void {
    $user = integrationsUser(selfHosted: $selfHosted);
    $this->actingAs($user);

    $page = visit(route('app.integrations.show', Integration::Mcp));
    waitFor($page, '@integration-waiting');

    mcpAccessToken($user, mcpOauthClient('Claude Code'), $user->currentWorkspace);
    waitFor($page, '@confetti-canvas');
    waitFor($page, '@integration-connected');
    waitForGone($page, '@confetti-canvas');

    mcpAccessToken($user, mcpOauthClient('Cursor'), $user->currentWorkspace);
    waitFor($page, '@confetti-canvas');

    $page->assertNoJavaScriptErrors();
})->with(['Cloud' => false, 'self-hosted' => true]);

test('an app already connected says so without confetti and keeps its steps', function (): void {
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

test('coming back after disconnecting the app shows it waiting again', function (): void {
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

test('any other MCP app gets a name, a URL and a working config to paste', function (): void {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.show', Integration::Mcp));
    waitFor($page, '@integration-config-toggle');
    $page->assertSeeIn('@integration-connector-name', 'TryPost')
        ->assertSeeIn('@integration-connector-url', route('mcp.trypost'))
        ->assertMissing('@integration-config')
        ->click('@integration-config-toggle');
    waitFor($page, '@integration-config');
    $page->script('window.__copied = []; navigator.clipboard.writeText = async (text) => { window.__copied.push(text); }; true;');
    $page->click('@integration-config-copy');
    waitForCondition($page, 'window.__copied.length === 1');

    expect(json_decode($page->script('window.__copied[0]'), true))
        ->toBe(['mcpServers' => ['TryPost' => ['url' => route('mcp.trypost')]]]);
    $page->assertNotPresent('@integration-open')
        ->assertNoJavaScriptErrors();
});

test('a prompt is copied as it reads, and a workflow idea has nothing to copy', function (): void {
    $this->actingAs(integrationsUser());

    $page = visit(route('app.integrations.show', Integration::Claude));
    waitFor($page, '@integration-example-week-copy');
    $page->script('window.__copied = []; navigator.clipboard.writeText = async (text) => { window.__copied.push(text); }; true;');
    $page->click('@integration-example-week-copy');
    waitForText($page, '@integration-example-week-copy', __('mcp.copied'));

    expect($page->script('window.__copied'))->toBe([__('integrations.prompts.week')]);

    $page->navigate(route('app.integrations.show', Integration::N8n));
    waitFor($page, '@integration-example-sheet');

    $page->assertNotPresent('@integration-example-sheet-copy')
        ->assertNoJavaScriptErrors();
});
