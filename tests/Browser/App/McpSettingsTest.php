<?php

declare(strict_types=1);

use App\Enums\Integration\Integration;
use App\Models\AccessToken;
use App\Models\User;
use App\Models\Workspace;

test('disconnecting an MCP app asks for the translated disconnect keyword, not the app name', function (): void {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'account_id' => $user->account_id,
        'user_id' => $user->id,
    ]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);

    $clientId = mcpOauthClient('Claude');
    mcpAccessToken($user, $clientId, $workspace);

    $this->actingAs($user->fresh());

    $keyword = __('channels.disconnect_modal.keyword');

    $page = visit(route('app.mcp.index'));
    waitFor($page, "@mcp-connected-menu-{$clientId}");

    $page->assertVisible('@mcp-connected-logo-claude');

    $page->click("@mcp-connected-menu-{$clientId}");
    waitFor($page, "@mcp-disconnect-{$clientId}");

    $page->click("@mcp-disconnect-{$clientId}")
        ->assertVisible('@confirm-delete-modal');

    expect(trim($page->text('[data-testid="confirm-delete-modal"] code')))->toBe($keyword);

    $page->assertDontSeeIn('@confirm-delete-modal', 'Claude')
        ->fill('@confirm-delete-input', 'Claude')
        ->assertAttribute('@confirm-delete-action', 'disabled', '')
        ->fill('@confirm-delete-input', mb_strtoupper($keyword))
        ->assertAttribute('@confirm-delete-action', 'disabled', '')
        ->fill('@confirm-delete-input', $keyword)
        ->click('@confirm-delete-action');
    waitForGone($page, '@confirm-delete-modal');
    waitFor($page, '@mcp-connected-empty');

    expect(AccessToken::query()->where('client_id', $clientId)->where('revoked', false)->exists())->toBeFalse();

    $page->assertVisible('@settings-centered')
        ->click('@mcp-connected-empty-connect');
    waitForPath($page, route('app.integrations.show', Integration::Mcp, absolute: false));

    $page->assertNoJavaScriptErrors();
});

test('a connected app shows its brand logo, and one without a logo shows the MCP mark', function (): void {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'account_id' => $user->account_id,
        'user_id' => $user->id,
    ]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);

    $cursor = mcpOauthClient('Cursor');
    $unknown = mcpOauthClient('Muse Code');
    mcpAccessToken($user, $cursor, $workspace);
    mcpAccessToken($user, $unknown, $workspace);

    $this->actingAs($user->fresh());

    $page = visit(route('app.mcp.index'));
    waitFor($page, "@mcp-connected-client-{$unknown}");

    $page->assertVisible("[data-testid=\"mcp-connected-client-{$cursor}\"] [data-testid=\"mcp-connected-logo-cursor\"]")
        ->assertPresent("[data-testid=\"mcp-connected-client-{$unknown}\"] svg.tabler-icon-mcp")
        ->assertNoJavaScriptErrors();
});

test('connecting an app opens the MCP setup page, from the empty state and from the header', function (bool $selfHosted): void {
    config(['trypost.self_hosted' => $selfHosted]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'account_id' => $user->account_id,
        'user_id' => $user->id,
    ]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);

    $this->actingAs($user->fresh());
    $setupPath = route('app.integrations.show', Integration::Mcp, absolute: false);

    $page = visit(route('app.mcp.index'));
    waitFor($page, '@mcp-connected-empty');
    $page->assertVisible('@mcp-empty-illustration')
        ->assertSeeIn('@mcp-connected-empty', __('mcp.connected_empty_title'))
        ->assertVisible('@settings-centered')
        ->assertNotPresent('@settings-page-learn-more')
        ->assertNotPresent('@mcp-connect-app')
        ->click('@mcp-connected-empty-connect');
    waitForPath($page, $setupPath);
    waitFor($page, '@integration-connector-url');

    connectAiTo($user->fresh());
    $page->navigate(route('app.mcp.index'));
    waitFor($page, '@mcp-connect-app');
    $page->assertNotPresent('@settings-centered')
        ->assertAttribute('@settings-page-learn-more', 'href', 'https://docs.trypost.it/ai/introduction')
        ->click('@mcp-connect-app');
    waitForPath($page, $setupPath);

    $page->assertNoJavaScriptErrors();
})->with(['Cloud' => false, 'self-hosted' => true]);

test('an app connected while the page is open appears in the list', function (): void {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'account_id' => $user->account_id,
        'user_id' => $user->id,
    ]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);

    $this->actingAs($user->fresh());

    $page = visit(route('app.mcp.index'));
    waitFor($page, '@mcp-connected-empty');

    $clientId = mcpOauthClient('ChatGPT');
    mcpAccessToken($user, $clientId, $workspace);
    waitFor($page, "@mcp-connected-client-{$clientId}");

    $page->assertNotPresent('@mcp-connected-empty')
        ->assertNoJavaScriptErrors();
});
