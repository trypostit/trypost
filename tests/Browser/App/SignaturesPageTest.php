<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSignature;

function signaturesPageOwner(): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'account_id' => $user->account_id,
        'user_id' => $user->id,
    ]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);

    return [$user, $workspace];
}

test('the signatures page without signatures shows only the centered illustration and a create button', function (): void {
    [$user] = signaturesPageOwner();
    $this->actingAs($user);

    $page = visit(route('app.signatures.index'));
    waitFor($page, '@signatures-empty');

    $page->assertVisible('@signatures-empty-illustration')
        ->assertMissing('@header-title')
        ->assertMissing('@create-signature-button')
        ->assertMissing('@header-search-input')
        ->assertSeeIn('@signatures-empty', __('signatures.empty_title'));

    expect($page->script(<<<'JS'
        (() => {
            const scroller = document.querySelector('[data-testid="app-layout-scroller"]').getBoundingClientRect();
            const empty = document.querySelector('[data-testid="signatures-empty"]').getBoundingClientRect();
            return Math.abs((empty.top + empty.height / 2) - (scroller.top + scroller.height / 2)) <= 24
                && Math.abs((empty.left + empty.width / 2) - (scroller.left + scroller.width / 2)) <= 24;
        })()
    JS))->toBeTrue();

    $page->click('@signatures-empty-create');
    waitFor($page, '@create-signature-sheet');

    $page->assertVisible('@create-signature-sheet')->assertNoJavaScriptErrors();
});

test('a signature search without results keeps the header and search and shows the illustration', function (): void {
    [$user, $workspace] = signaturesPageOwner();
    WorkspaceSignature::factory()->create(['workspace_id' => $workspace->id]);
    $this->actingAs($user);

    $page = visit(route('app.signatures.index', ['search' => 'nothing-matches']));
    waitFor($page, '@empty-state');

    $page->assertVisible('@header-title')
        ->assertVisible('@create-signature-button')
        ->assertVisible('@header-search-input')
        ->assertVisible('@signatures-empty-illustration')
        ->assertSeeIn('@empty-state', __('signatures.no_search_results'))
        ->assertMissing('@signatures-empty')
        ->assertMissing('@settings-centered')
        ->assertNoJavaScriptErrors();
});

test('clearing a signature search never flashes the no signatures state', function (): void {
    [$user, $workspace] = signaturesPageOwner();
    $signature = WorkspaceSignature::factory()->create(['workspace_id' => $workspace->id]);
    $this->actingAs($user);

    $page = visit(route('app.signatures.index', ['search' => 'nothing-matches']));
    waitFor($page, '@header-search-input');

    $flashed = $page->script(<<<'JS'
        (async () => {
            let flashed = false;
            const observer = new MutationObserver(() => {
                if (document.querySelector('[data-testid="signatures-empty"]')) flashed = true;
            });
            observer.observe(document.body, { childList: true, subtree: true });
            const input = document.querySelector('[data-testid="header-search-input"]');
            input.value = '';
            input.dispatchEvent(new Event('input', { bubbles: true }));
            for (let i = 0; i < 60 && !document.querySelector('[data-testid^="signature-row-"]'); i++) {
                await new Promise((resolve) => setTimeout(resolve, 50));
            }
            observer.disconnect();
            return flashed;
        })()
    JS);

    expect($flashed)->toBeFalse();
    $page->assertVisible("@signature-row-{$signature->id}")->assertNoJavaScriptErrors();
});

test('the signatures empty state is never cut off on a short screen', function (): void {
    [$user] = signaturesPageOwner();
    $this->actingAs($user);

    $page = visit(route('app.signatures.index'));
    waitFor($page, '@signatures-empty');
    $page->resize(375, 480);

    expect($page->script(<<<'JS'
        (() => {
            const scroller = document.querySelector('[data-testid="app-layout-scroller"]');
            scroller.scrollTop = 0;
            const illustration = document.querySelector('[data-testid="signatures-empty-illustration"]').getBoundingClientRect();
            const topVisible = illustration.top >= scroller.getBoundingClientRect().top;
            scroller.scrollTop = scroller.scrollHeight;
            const button = document.querySelector('[data-testid="signatures-empty-create"]').getBoundingClientRect();
            return [topVisible, button.bottom <= scroller.getBoundingClientRect().bottom];
        })()
    JS))->toBe([true, true]);

    $page->assertNoJavaScriptErrors();
});

test('a signature row opens the edit sheet and the delete confirmation only from its cog and trash, each with a short tooltip', function (): void {
    [$user, $workspace] = signaturesPageOwner();
    $signature = WorkspaceSignature::factory()->create(['workspace_id' => $workspace->id]);
    $this->actingAs($user);

    $page = visit(route('app.signatures.index'));
    waitFor($page, "@signature-settings-{$signature->id}");

    $page->assertVisible("@signature-delete-{$signature->id}")
        ->assertMissing("@signature-menu-{$signature->id}");

    $page->click("@signature-row-{$signature->id}");
    $page->script('new Promise((resolve) => setTimeout(resolve, 400))');
    $page->assertMissing('@edit-signature-sheet');

    $page->hover("@signature-settings-{$signature->id}");
    waitForText($page, "@signature-settings-tooltip-{$signature->id}", __('signatures.actions.settings'));
    $page->hover('@header-title')->hover("@signature-delete-{$signature->id}");
    waitForText($page, "@signature-delete-tooltip-{$signature->id}", __('signatures.actions.delete'));

    $page->click("@signature-settings-{$signature->id}");
    waitForOpen($page, '@edit-signature-sheet');
    $page->click('@cancel-edit-signature');
    waitForGone($page, '@edit-signature-sheet');

    $page->click("@signature-delete-{$signature->id}");
    waitForOpen($page, '@confirm-delete-modal');

    $page->assertMissing('@edit-signature-sheet')
        ->assertNoJavaScriptErrors();
});
