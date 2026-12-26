<?php

declare(strict_types=1);

use App\Enums\PostTemplate\Visibility;
use App\Models\PostTemplate;
use App\Models\User;
use App\Models\Workspace;

function createTemplatesCardCount(mixed $page, string $scopeTestId): int
{
    return $page->script("document.querySelectorAll('[data-testid=\"{$scopeTestId}\"] article[data-testid^=\"template-card-\"]').length");
}

/**
 * @return array{0: User, 1: Workspace}
 */
function createTemplatesSetup(string $role = 'admin'): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'account_id' => $user->account_id,
        'user_id' => $user->id,
    ]);
    $workspace->members()->attach($user->id, membershipPivot($role));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);

    return [$user->fresh(), $workspace];
}

test('discover shows the featured band, capped rows and the scope counts', function (): void {
    [$user] = createTemplatesSetup();
    $this->actingAs($user);

    $page = visit(route('app.create.templates.index'));
    waitFor($page, '@templates-featured');

    $page->assertVisible('@create-tab-templates')
        ->assertAttribute('@create-tab-templates', 'aria-current', 'page')
        ->assertVisible('@templates-featured')
        ->assertVisible('@template-card-quick_win')
        ->assertVisible('@templates-row-see-all-story')
        ->assertSeeIn('@templates-scope-count-discover', '45')
        ->assertNoJavaScriptErrors();

    expect(createTemplatesCardCount($page, 'templates-row-story'))->toBe(10)
        ->and(createTemplatesCardCount($page, 'templates-featured'))->toBe(3);
});

test('the filter narrows the library, updates the url and resets', function (): void {
    [$user] = createTemplatesSetup();
    $this->actingAs($user);

    $page = visit(route('app.create.templates.index'));
    waitFor($page, '@templates-filter');
    $page->script(<<<'JS'
        (() => {
            window.__sawEmptyState = false;
            new MutationObserver(() => {
                if (document.querySelector('[data-testid="templates-empty"]')) window.__sawEmptyState = true;
            }).observe(document.body, { childList: true, subtree: true });
        })()
    JS);
    $page->click('@templates-filter');
    waitFor($page, '@templates-filter-type-question');
    $page->click('@templates-filter-type-question');
    waitFor($page, '@templates-results');

    expect($page->script('window.__sawEmptyState'))->toBeFalse();

    expect(createTemplatesCardCount($page, 'templates-results'))->toBe(2)
        ->and(urldecode($page->script('window.location.search')))->toMatch('/types\[\d*\]=question/');

    $page->click('@templates-filter-reset');
    waitFor($page, '@templates-featured');

    $page->assertVisible('@templates-row-story')->assertNoJavaScriptErrors();
});

test('a library card opens its detail in place and use template opens the composer', function (): void {
    [$user] = createTemplatesSetup();
    $this->actingAs($user);

    $page = visit(route('app.create.templates.index'));
    waitFor($page, '@template-card-origin_story');
    $page->click('@template-card-origin_story');
    waitForOpen($page, '@template-detail');

    expect($page->script('window.location.pathname + window.location.search'))->toBe(route('app.create.templates.index', [], false));

    $page->click('@template-use');
    waitFor($page, '@composer-base-content');

    $body = __('template_library.origin_story.body');
    $page->assertVisible('@post-composer-dialog')
        ->assertValue('@composer-base-content', $body)
        ->assertMissing('@template-detail')
        ->assertNoJavaScriptErrors();
});

test('creating a personal template shows the card without a success toast', function (): void {
    [$user, $workspace] = createTemplatesSetup();
    $this->actingAs($user);

    $page = visit(route('app.create.templates.index'));
    waitFor($page, '@templates-scope-personal');
    $page->click('@templates-scope-personal');
    waitFor($page, '@templates-empty');
    $page->click('@templates-new');
    waitForOpen($page, '@template-editor');
    $page->fill('@template-editor-title', 'Weekly recap')
        ->fill('@template-editor-body', "• Win\n• Lesson");
    $page->click('@template-editor-save');
    waitForCount($page, 'article[data-testid^="template-card-"]', 1);

    $page->assertSeeIn('@templates-grid', 'Weekly recap')
        ->assertSeeIn('@templates-scope-count-personal', '1')
        ->assertMissing('@template-editor');

    expect($page->script("document.querySelectorAll('[data-sonner-toast]').length"))->toBe(0)
        ->and(PostTemplate::query()->where('workspace_id', $workspace->id)->sole()->visibility)->toBe(Visibility::Personal);

    $page->assertNoJavaScriptErrors();
});

test('duplicating a library template into the team scope adds the copy suffix', function (): void {
    [$user, $workspace] = createTemplatesSetup();
    $this->actingAs($user);

    $page = visit(route('app.create.templates.index'));
    waitFor($page, '@template-card-quick_win');
    $page->click('@template-card-menu-quick_win');
    waitFor($page, '@template-duplicate-quick_win');
    $page->click('@template-duplicate-quick_win');
    waitForOpen($page, '@template-duplicate-dialog');
    $page->assertSeeIn('@template-duplicate-dialog', __('template_library.quick_win.title'))
        ->click('@template-duplicate-visibility');
    waitFor($page, '@template-duplicate-visibility-team');
    $page->click('@template-duplicate-visibility-team');
    $page->click('@template-duplicate-confirm');
    waitForCount($page, '@templates-grid article', 1);

    $page->assertSeeIn('@templates-grid', __('template_library.quick_win.title').' (copy)')
        ->assertSeeIn('@templates-scope-count-team', '1')
        ->assertNoJavaScriptErrors();

    $copy = PostTemplate::query()->where('workspace_id', $workspace->id)->sole();

    expect(urldecode($page->script('window.location.search')))->toContain('view=team')
        ->and($copy->title)->toBe(__('template_library.quick_win.title').' (copy)')
        ->and($copy->visibility)->toBe(Visibility::Team)
        ->and($copy->user_id)->toBe($user->id);
});

test('deleting a template asks for confirmation without typing a keyword', function (): void {
    [$user, $workspace] = createTemplatesSetup();
    $template = PostTemplate::factory()->team()->create(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'title' => 'Doomed']);
    $this->actingAs($user);

    $page = visit(route('app.create.templates.index', ['view' => 'team']));
    waitFor($page, "@template-card-{$template->id}");
    $page->click("@template-card-menu-{$template->id}");
    waitFor($page, "@template-delete-{$template->id}");
    $page->click("@template-delete-{$template->id}");
    waitForOpen($page, '@confirm-delete-modal');
    $page->assertMissing('@confirm-delete-input')
        ->click('@template-delete-confirm');

    waitForDatabase($page, fn () => PostTemplate::query()->whereKey($template->id)->doesntExist());
    waitForGone($page, "@template-card-{$template->id}");

    expect(PostTemplate::query()->whereKey($template->id)->exists())->toBeFalse();
    $page->assertMissing("@template-card-{$template->id}")->assertNoJavaScriptErrors();
});

test('editing a template from its menu updates the card and the row', function (): void {
    [$user, $workspace] = createTemplatesSetup();
    $template = PostTemplate::factory()->personal($user)->create(['workspace_id' => $workspace->id, 'title' => 'Draft title']);
    $this->actingAs($user);

    $page = visit(route('app.create.templates.index', ['view' => 'personal']));
    waitFor($page, "@template-card-{$template->id}");
    $page->click("@template-card-menu-{$template->id}");
    waitFor($page, "@template-edit-{$template->id}");
    $page->click("@template-edit-{$template->id}");
    waitForOpen($page, '@template-editor');

    expect($page->script('window.location.pathname + window.location.search'))->toBe(route('app.create.templates.index', ['view' => 'personal'], false));

    $page->assertValue('@template-editor-title', 'Draft title')
        ->fill('@template-editor-title', 'Final title')
        ->fill('@template-editor-body', 'New body')
        ->click('@template-editor-save');
    waitForText($page, '@templates-grid', 'Final title');

    $template->refresh();

    expect($template->title)->toBe('Final title')
        ->and($template->body)->toBe('New body')
        ->and($template->visibility)->toBe(Visibility::Personal);
    $page->assertMissing('@template-editor')
        ->assertSeeIn('@templates-grid', 'Final title')
        ->assertNoJavaScriptErrors();
});

test('a picked emoji is kept among the user\'s recents in this browser', function (): void {
    [$user] = createTemplatesSetup();
    $this->actingAs($user);

    $page = visit(route('app.create.templates.index'));
    waitFor($page, '@templates-new');
    $page->click('@templates-new');
    waitForOpen($page, '@template-editor');
    $page->click('@template-editor-emoji');
    waitFor($page, '@emoji-picker-option');
    $emoji = $page->script(<<<'JS'
        (() => {
            const option = document.querySelector('[data-testid="emoji-picker-option"]');
            option.click();

            return option.textContent.trim();
        })()
    JS);

    expect(browserStorageItem($page, $user, 'emoji.recents'))->toBe([$emoji]);

    $page->navigate(route('app.create.templates.index'));
    waitFor($page, '@templates-new');
    $page->click('@templates-new');
    waitForOpen($page, '@template-editor');
    $page->click('@template-editor-emoji');
    waitFor($page, '@emoji-picker-recent');

    $page->assertSeeIn('@emoji-picker-recent', __('posts.edit.emoji_picker.recent'))
        ->assertSeeIn('@emoji-picker-recent', $emoji)
        ->assertNoJavaScriptErrors();
});

test('the emoji picker sets the template emoji', function (): void {
    [$user, $workspace] = createTemplatesSetup();
    $this->actingAs($user);

    $page = visit(route('app.create.templates.index'));
    waitFor($page, '@templates-new');
    $page->click('@templates-new');
    waitForOpen($page, '@template-editor');
    $page->assertSeeIn('@template-editor-emoji', '📝')
        ->click('@template-editor-emoji');
    waitFor($page, '@emoji-picker-option');

    $gap = $page->script(<<<'JS'
        (async () => {
            const scroller = document.querySelector('[data-testid="emoji-picker-scroll"]');
            scroller.scrollTop = 600;
            await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
            const top = scroller.getBoundingClientRect().top;
            const stuck = [...document.querySelectorAll('[data-testid="emoji-picker-category-header"]')]
                .map((header) => header.getBoundingClientRect().top - top)
                .filter((offset) => offset >= -1 && offset < 40);
            return Math.round(Math.min(...stuck));
        })();
    JS);
    expect($gap)->toBe(0);

    $shadows = $page->script(<<<'JS'
        (() => {
            const top = document.querySelector('[data-testid="emoji-picker-scroll"]').getBoundingClientRect().top;
            return [...document.querySelectorAll('[data-testid="emoji-picker-category-header"]')]
                .filter((header) => Math.abs(header.getBoundingClientRect().top - top) < 1)
                .map((header) => getComputedStyle(header).boxShadow);
        })()
    JS);
    expect($shadows)->not->toBeEmpty()
        ->and($shadows[0])->not->toBe('none');

    $emoji = $page->script(<<<'JS'
        (() => {
            const option = document.querySelector('[data-testid="emoji-picker-option"]');
            option.click();

            return option.textContent.trim();
        })()
    JS);

    waitForGone($page, '@emoji-picker-option');
    $page->assertSeeIn('@template-editor-emoji', $emoji)
        ->fill('@template-editor-title', 'With emoji')
        ->fill('@template-editor-body', 'Body')
        ->click('@template-editor-save');
    waitForDatabase($page, fn () => PostTemplate::query()->where('workspace_id', $workspace->id)->exists());

    expect($emoji)->not->toBe('📝')
        ->and(PostTemplate::query()->where('workspace_id', $workspace->id)->sole()->emoji)->toBe($emoji);
    $page->assertNoJavaScriptErrors();
});

test('a card opens with Enter and Space from its own button', function (): void {
    [$user] = createTemplatesSetup();
    $this->actingAs($user);

    $page = visit(route('app.create.templates.index'));
    waitFor($page, '@template-card-open-origin_story');

    expect($page->script("document.querySelector('[data-testid=\"template-card-origin_story\"]').hasAttribute('role')"))->toBeFalse();

    $page->keys('@template-card-open-origin_story', 'Enter');
    waitForOpen($page, '@template-detail');
    $page->assertVisible('@template-detail')
        ->keys('@template-detail', 'Escape');
    waitForGone($page, '@template-detail');

    $page->assertMissing('@template-detail')
        ->keys('@template-card-open-origin_story', 'Space');
    waitForOpen($page, '@template-detail');

    $page->assertVisible('@template-detail')->assertNoJavaScriptErrors();
});

test('only the creator can change the visibility of a team template', function (): void {
    [$alice, $workspace] = createTemplatesSetup();
    $bob = User::factory()->create(['account_id' => $workspace->account_id]);
    $workspace->members()->attach($bob->id, membershipPivot('member'));
    $bob->update(['current_workspace_id' => $workspace->id]);
    $template = PostTemplate::factory()->team()->create(['workspace_id' => $workspace->id, 'user_id' => $alice->id]);

    $this->actingAs($bob->fresh());
    $page = visit(route('app.create.templates.index', ['view' => 'team']));
    waitFor($page, "@template-card-menu-{$template->id}");
    $page->click("@template-card-menu-{$template->id}");
    waitFor($page, "@template-edit-{$template->id}");
    $page->click("@template-edit-{$template->id}");
    waitForOpen($page, '@template-editor');

    $page->assertVisible('@template-editor-visibility-hint')
        ->assertNoJavaScriptErrors();

    expect($page->script("document.querySelector('[data-testid=\"template-editor-visibility\"]').disabled"))->toBeTrue();
});

test('dialogs put cancel before the primary action', function (): void {
    [$user] = createTemplatesSetup();
    $this->actingAs($user);

    $page = visit(route('app.create.templates.index'));
    waitFor($page, '@templates-new');
    $page->click('@templates-new');
    waitForOpen($page, '@template-editor');

    $editorOrder = $page->script(<<<'JS'
        document.querySelector('[data-testid="template-editor-cancel"]').compareDocumentPosition(document.querySelector('[data-testid="template-editor-save"]')) & Node.DOCUMENT_POSITION_FOLLOWING
    JS);

    $page->click('@template-editor-cancel');
    waitFor($page, '@template-card-quick_win');
    $page->click('@template-card-menu-quick_win');
    waitFor($page, '@template-duplicate-quick_win');
    $page->click('@template-duplicate-quick_win');
    waitForOpen($page, '@template-duplicate-dialog');

    $duplicateOrder = $page->script(<<<'JS'
        document.querySelector('[data-testid="template-duplicate-cancel"]').compareDocumentPosition(document.querySelector('[data-testid="template-duplicate-confirm"]')) & Node.DOCUMENT_POSITION_FOLLOWING
    JS);

    expect($editorOrder)->toBeTruthy()
        ->and($duplicateOrder)->toBeTruthy();
    $page->assertNoJavaScriptErrors();
});

test('a matching discover search keeps the rows until the results arrive', function (): void {
    [$user] = createTemplatesSetup();
    $this->actingAs($user);

    $page = visit(route('app.create.templates.index'));
    waitFor($page, '@templates-search');
    $page->script(<<<'JS'
        (() => {
            window.__sawEmptyState = false;
            new MutationObserver(() => {
                if (document.querySelector('[data-testid="templates-empty"]')) window.__sawEmptyState = true;
            }).observe(document.body, { childList: true, subtree: true });
        })()
    JS);
    $page->click('@templates-search');
    waitFor($page, '@templates-search-input');
    $page->fill('@templates-search-input', 'five-minute');
    waitFor($page, '@templates-results');

    expect($page->script('window.__sawEmptyState'))->toBeFalse()
        ->and(createTemplatesCardCount($page, 'templates-results'))->toBeGreaterThan(0);

    $page->assertNoJavaScriptErrors();
});

test('the detail and the editor close with the close button, escape and an outside click without touching the url', function (): void {
    [$user] = createTemplatesSetup();
    $this->actingAs($user);

    $path = route('app.create.templates.index', [], false);
    $page = visit(route('app.create.templates.index'));
    $closers = [
        fn () => $page->click('@dialog-close'),
        fn () => $page->keys('@template-detail', 'Escape'),
        fn () => $page->script("document.body.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true }))"),
    ];

    foreach ($closers as $close) {
        waitFor($page, '@template-card-origin_story');
        $page->click('@template-card-origin_story');
        waitForOpen($page, '@template-detail');
        $close();
        waitForGone($page, '@template-detail');

        $page->assertMissing('@template-detail');
        expect($page->script('window.location.pathname + window.location.search'))->toBe($path);
    }

    $page->click('@templates-new');
    waitForOpen($page, '@template-editor');
    $page->keys('@template-editor', 'Escape');
    waitForGone($page, '@template-editor');

    $page->assertMissing('@template-editor')->assertNoJavaScriptErrors();
    expect($page->script('window.location.pathname + window.location.search'))->toBe($path);
});

test('the visibility select shows a user icon for personal and the channels grid icon for team', function (): void {
    [$user] = createTemplatesSetup();
    $this->actingAs($user);

    $page = visit(route('app.create.templates.index'));
    waitFor($page, '@templates-scope-personal');
    $page->click('@templates-scope-personal');
    waitFor($page, '@templates-empty');
    $page->click('@templates-new');
    waitForOpen($page, '@template-editor');

    $page->assertVisible('@template-editor-visibility-icon-personal');

    $page->click('@template-editor-visibility');
    waitFor($page, '@template-editor-visibility-team');

    expect($page->script("document.querySelectorAll('[data-testid^=\"template-editor-visibility-\"] svg').length"))->toBeGreaterThanOrEqual(2);

    $page->click('@template-editor-visibility-team');
    waitFor($page, '@template-editor-visibility-icon-team');

    expect($page->script("document.querySelector('[data-testid=\"template-editor-visibility-icon-team\"]').classList.contains('tabler-icon-layout-grid')"))->toBeTrue();

    $page->assertVisible('@template-editor-visibility-icon-team')
        ->assertMissing('@template-editor-visibility-icon-personal')
        ->assertNoJavaScriptErrors();
});

test('clicking the active scope again does not duplicate its templates', function (string $scope): void {
    [$user, $workspace] = createTemplatesSetup();
    $factory = $scope === 'team' ? PostTemplate::factory()->team() : PostTemplate::factory()->personal($user);
    $factory->create(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'title' => 'Only one']);
    $this->actingAs($user);

    $page = visit(route('app.create.templates.index', ['view' => $scope]));
    waitForCount($page, 'article[data-testid^="template-card-"]', 1);

    foreach (range(1, 3) as $attempt) {
        $page->click("@templates-scope-{$scope}");
        $page->script('new Promise((resolve) => setTimeout(resolve, 600))');
    }

    expect($page->script("document.querySelectorAll('article[data-testid^=\"template-card-\"]').length"))->toBe(1);

    $page->click('@templates-scope-discover');
    waitFor($page, '@templates-featured');
    $page->click("@templates-scope-{$scope}");
    waitForCount($page, 'article[data-testid^="template-card-"]', 1, '>=');
    $page->script('new Promise((resolve) => setTimeout(resolve, 600))');

    expect($page->script("document.querySelectorAll('article[data-testid^=\"template-card-\"]').length"))->toBe(1);

    $page->assertNoJavaScriptErrors();
})->with(['team']);

test('copying a template copies its body and says it was copied', function (): void {
    [$user] = createTemplatesSetup();
    $this->actingAs($user);

    $page = visit(route('app.create.templates.index'));
    waitFor($page, '@template-card-origin_story');
    $page->click('@template-card-origin_story');
    waitForOpen($page, '@template-detail');
    $page->script('window.__copied = []; navigator.clipboard.writeText = async (text) => { window.__copied.push(text); }; true;');

    $page->click('@template-copy');
    waitForText($page, '@template-copy', __('create.templates.copied'));

    expect($page->script('window.__copied'))->toBe([__('template_library.origin_story.body')]);
    $page->assertNoJavaScriptErrors();
});
