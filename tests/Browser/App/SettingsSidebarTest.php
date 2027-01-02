<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;

function waitForSettingsSidebarState(mixed $page, string $state): void
{
    waitForState($page, '[data-slot="sidebar"][data-state]', "element.dataset.state === '{$state}'");
}

/**
 * @return list<string>
 */
function settingsSidebarNavTestIds(mixed $page): array
{
    return $page->script(<<<'JS'
        [...document.querySelectorAll('[data-testid^="settings-nav-"]')].map((item) => item.dataset.testid)
    JS);
}

/**
 * @return array{state: string, width: int, active: string, icon: bool, back: bool, trigger: bool}
 */
function settingsSidebarProfileLayout(mixed $page): array
{
    return $page->script(<<<'JS'
        (() => {
            const profile = document.querySelector('[data-testid="settings-nav-profile"]');
            const box = profile.getBoundingClientRect();
            return {
                state: document.querySelector('[data-slot="sidebar"][data-state]').dataset.state,
                width: Math.round(box.width),
                active: profile.dataset.active,
                icon: profile.querySelector('svg').getBoundingClientRect().width > 0,
                back: document.querySelector('[data-testid="settings-back"]').getBoundingClientRect().width > 0,
                trigger: (document.querySelector('[data-testid="app-sidebar-trigger"]')?.getBoundingClientRect().width ?? 0) > 0,
            };
        })()
    JS);
}

function settingsSidebarUser(string $role): User
{
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'account_id' => $owner->account_id,
        'user_id' => $owner->id,
    ]);
    $workspace->members()->attach($owner->id, membershipPivot('admin'));
    $owner->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($owner->account);

    if ($role === 'admin') {
        return $owner->fresh();
    }

    $member = User::factory()->create(['account_id' => $owner->account_id]);
    $workspace->members()->attach($member->id, membershipPivot($role));
    $member->update(['current_workspace_id' => $workspace->id]);

    return $member->fresh();
}

test('settings pages swap the app sidebar for the settings sidebar', function (): void {
    config(['trypost.self_hosted' => false]);
    $this->actingAs(settingsSidebarUser('admin'));

    $page = visit(route('app.profile.edit'));
    waitFor($page, '@settings-sidebar');

    $page->assertVisible('@settings-sidebar')
        ->assertVisible('@settings-nav-profile')
        ->assertVisible('@settings-nav-preferences')
        ->assertVisible('@settings-nav-channels')
        ->assertPresent('[data-testid="settings-nav-channels"] svg.tabler-icon-layout-grid')
        ->assertVisible('@settings-nav-signatures')
        ->assertVisible('@settings-nav-webhooks')
        ->assertSeeIn('@settings-nav-api-keys', 'API')
        ->assertDontSeeIn('@settings-nav-api-keys', 'Keys')
        ->assertPresent('[data-testid="settings-nav-api-keys"] svg.tabler-icon-code')
        ->assertMissing('@settings-nav-authentication')
        ->assertPresent('[data-testid="settings-nav-general"] svg.tabler-icon-building')
        ->assertPresent('[data-testid="settings-nav-mcp"] svg.tabler-icon-mcp')
        ->assertSeeIn('@settings-sidebar', 'Content')
        ->assertDontSeeIn('@settings-sidebar', 'Features')
        ->assertSeeIn('@settings-nav-integrations', 'Integrations')
        ->assertSeeIn('@settings-sidebar', 'Developers')
        ->assertDontSeeIn('@settings-sidebar', 'Account')
        ->assertMissing('@sidebar-new')
        ->assertMissing('@settings-tab-profile')
        ->assertNoJavaScriptErrors();

    $grouped = ['settings-nav-api-keys', 'settings-nav-mcp', 'settings-nav-webhooks', 'settings-nav-labels', 'settings-nav-members', 'settings-nav-integrations', 'settings-nav-billing'];

    expect(collect(settingsSidebarNavTestIds($page))->intersect($grouped)->values()->all())->toBe(['settings-nav-members', 'settings-nav-integrations', 'settings-nav-billing', 'settings-nav-labels', 'settings-nav-api-keys', 'settings-nav-mcp', 'settings-nav-webhooks']);
});

test('members only see the settings they may use', function (): void {
    config(['trypost.self_hosted' => false]);
    $this->actingAs(settingsSidebarUser('member'));

    $page = visit(route('app.profile.edit'));
    waitFor($page, '@settings-sidebar');

    $page->assertVisible('@settings-nav-profile')
        ->assertVisible('@settings-nav-signatures')
        ->assertVisible('@settings-nav-integrations')
        ->assertVisible('@settings-nav-mcp')
        ->assertMissing('@settings-nav-channels')
        ->assertMissing('@settings-nav-general')
        ->assertMissing('@settings-nav-webhooks')
        ->assertNotPresent('@settings-nav-billing')
        ->assertNoJavaScriptErrors();
});

test('the back link returns to the app', function (): void {
    $this->actingAs(settingsSidebarUser('admin'));

    $page = visit(route('app.labels.index'));
    waitFor($page, '@settings-back');
    $page->click('@settings-back');
    waitFor($page, '@sidebar-new');

    $page->assertVisible('@sidebar-new')->assertNoJavaScriptErrors();
});

test('with the sidebar collapsed the settings nav stays as icons and the footer toggle expands it', function (): void {
    $this->actingAs(settingsSidebarUser('admin'));

    $page = visit(route('app.profile.edit'))->resize(1280, 900);
    waitFor($page, '@sidebar-footer-toggle');
    $page->click('@sidebar-footer-toggle');
    waitForSettingsSidebarState($page, 'collapsed');
    $page->script('new Promise((resolve) => setTimeout(resolve, 400))');

    expect(settingsSidebarProfileLayout($page))->toBe([
        'state' => 'collapsed',
        'width' => 32,
        'active' => 'true',
        'icon' => true,
        'back' => true,
        'trigger' => false,
    ]);
    $page->assertMissing('@settings-nav-channels-count');

    $page->script('location.reload()');
    waitFor($page, '@settings-nav-profile');
    waitForSettingsSidebarState($page, 'collapsed');
    $page->assertVisible('@settings-nav-profile');

    $page->click('@sidebar-footer-toggle');
    waitForSettingsSidebarState($page, 'expanded');
    $page->script('new Promise((resolve) => setTimeout(resolve, 400))');

    $expanded = settingsSidebarProfileLayout($page);

    expect($expanded['state'])->toBe('expanded')
        ->and($expanded['width'])->toBeGreaterThan(150)
        ->and($expanded['active'])->toBe('true')
        ->and($expanded['trigger'])->toBeFalse();

    $page->assertSeeIn('@settings-nav-profile', 'Profile')
        ->assertNoJavaScriptErrors();
});
