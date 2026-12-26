<?php

declare(strict_types=1);

use App\Enums\User\TimeFormat;
use App\Models\Idea;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * @return array{0: User, 1: Workspace, 2: SocialAccount}
 */
function composerAutosaveWorkspace(): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'user_id' => $user->id,
        'account_id' => $user->account_id,
    ]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    $account = SocialAccount::factory()->linkedin()->create(['workspace_id' => $workspace->id]);

    return [$user, $workspace, $account];
}

/**
 * The JS expression that reads the workspace's unfinished post from the browser storage.
 */
function composerAutosaveJs(User $user, Workspace $workspace): string
{
    return '('.browserStorageItemJs($user, 'composer.autosave', $workspace->id).')';
}

function openComposerForAutosave(mixed $page): void
{
    waitFor($page, '@posts-new-post');
    $page->click('@posts-new-post');
    waitFor($page, '@composer-base-content');
}

function closeComposerForAutosave(mixed $page): void
{
    $page->click('@composer-close');
    waitForGone($page, '@post-composer-dialog');
}

/**
 * @param  array<string, mixed>  $snapshot
 */
function seedComposerAutosave(mixed $page, User $user, string $workspaceId, array $snapshot): void
{
    setBrowserStorageItem($page, $user, 'composer.autosave', [
        'version' => 1,
        'savedAt' => now()->toISOString(),
        'content' => '',
        'overrides' => (object) [],
        'accountIds' => [],
        'media' => [],
        'labelIds' => [],
        'scheduleMode' => null,
        'scheduledAt' => null,
        ...$snapshot,
    ], $workspaceId);
}

function writeUnfinishedPost(mixed $page, SocialAccount $account, string $content): void
{
    $page->click('@composer-add-account')
        ->click("@composer-account-option-{$account->id}")
        ->fill("@composer-caption-{$account->id}", $content);
}

test('an unfinished post is offered back and resume restores its text and channel', function (): void {
    [$user, $workspace, $account] = composerAutosaveWorkspace();
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    openComposerForAutosave($page);
    writeUnfinishedPost($page, $account, 'Half written idea');
    closeComposerForAutosave($page);

    $draft = composerAutosaveJs($user, $workspace);
    expect($page->script("{$draft}.content"))->toBe('Half written idea');

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->assertSeeIn('@composer-resume-preview', 'Half written idea')
        ->assertVisible('@composer-resume-accounts')
        ->assertSeeIn('@composer-resume-discard', 'Discard')
        ->assertSeeIn('@composer-resume-confirm', 'Resume post')
        ->click('@composer-resume-confirm');
    waitForGone($page, '@composer-resume-dialog');

    $page->assertValue("@composer-caption-{$account->id}", 'Half written idea')
        ->assertVisible("@composer-account-{$account->id}")
        ->assertNoJavaScriptErrors();
});

test('discarding the unfinished post clears it so the next open does not ask again', function (): void {
    [$user, $workspace, $account] = composerAutosaveWorkspace();
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    openComposerForAutosave($page);
    writeUnfinishedPost($page, $account, 'Throw this away');
    closeComposerForAutosave($page);

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->click('@composer-resume-discard');
    waitForGone($page, '@composer-resume-dialog');
    $page->assertValue('@composer-base-content', '');

    $draft = composerAutosaveJs($user, $workspace);
    expect($page->script("{$draft}"))->toBeNull();

    closeComposerForAutosave($page);
    openComposerForAutosave($page);
    $page->assertMissing('@composer-resume-dialog')
        ->assertNoJavaScriptErrors();
});

test('saving a draft clears the unfinished post', function (): void {
    [$user, $workspace, $account] = composerAutosaveWorkspace();
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    openComposerForAutosave($page);
    writeUnfinishedPost($page, $account, 'Saved for real');
    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    expect(Post::where('workspace_id', $workspace->id)->count())->toBe(1);
    $draft = composerAutosaveJs($user, $workspace);
    expect($page->script("{$draft}"))->toBeNull();

    openComposerForAutosave($page);
    $page->assertMissing('@composer-resume-dialog')
        ->assertValue('@composer-base-content', '')
        ->assertNoJavaScriptErrors();
});

test('saving a duplicated post keeps the unfinished post', function (): void {
    [$user, $workspace, $account] = composerAutosaveWorkspace();
    $original = Post::factory()->forAccount($account)->create([
        'user_id' => $user->id,
        'content' => 'Post to copy',
    ]);
    $this->actingAs($user);

    $page = visit(route('app.posts.index', ['tab' => 'drafts']));
    openComposerForAutosave($page);
    writeUnfinishedPost($page, $account, 'Half written idea');
    closeComposerForAutosave($page);

    waitFor($page, "@post-card-menu-{$original->id}");
    $page->click("@post-card-menu-{$original->id}");
    waitFor($page, "@post-duplicate-{$original->id}");
    $page->click("@post-duplicate-{$original->id}");
    waitForOpen($page, '@post-composer-dialog');
    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    expect($page->script(composerAutosaveJs($user, $workspace).'.content'))->toBe('Half written idea');
    $page->assertNoJavaScriptErrors();
});

test('editing an existing post never offers the unfinished post', function (): void {
    [$user, $workspace, $account] = composerAutosaveWorkspace();
    $post = Post::factory()->draft()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'content' => 'Existing post',
    ]);
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    openComposerForAutosave($page);
    writeUnfinishedPost($page, $account, 'Unfinished elsewhere');
    closeComposerForAutosave($page);

    $edit = $page->navigate(route('app.posts.edit', $post));
    waitFor($edit, '@composer-base-content');
    $edit->assertValue('@composer-base-content', 'Existing post')
        ->assertMissing('@composer-resume-dialog');

    $draft = composerAutosaveJs($user, $workspace);
    expect($edit->script("{$draft}.content"))->toBe('Unfinished elsewhere');
    $edit->assertNoJavaScriptErrors();
});

test('resume drops expired temporary uploads and keeps media owned by an idea or post', function (): void {
    [$user, $workspace, $account] = composerAutosaveWorkspace();
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    $draft = composerAutosaveJs($user, $workspace);
    seedComposerAutosave($page, $user, $workspace->id, [
        'content' => 'With media',
        'accountIds' => [$account->id],
        'media' => [
            ['id' => 'expired-upload', 'upload_token' => 'expired-token', 'created_at' => now()->subHours(25)->toISOString(), 'url' => '/images/expired.png', 'type' => 'image', 'mime_type' => 'image/png'],
            ['id' => 'fresh-upload', 'upload_token' => 'fresh-token', 'created_at' => now()->subHour()->toISOString(), 'url' => '/images/fresh.png', 'type' => 'image', 'mime_type' => 'image/png'],
            ['id' => 'owned-media', 'upload_token' => null, 'url' => '/images/owned.png', 'type' => 'image', 'mime_type' => 'image/png'],
        ],
    ]);

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->click('@composer-resume-confirm');
    waitFor($page, "@composer-{$account->id}-media-item-1");
    waitForCondition($page, "{$draft}?.media?.length === 2");

    expect($page->script("document.querySelectorAll('[data-testid^=\"composer-{$account->id}-media-item-\"]').length"))->toBe(2)
        ->and($page->script("{$draft}?.media?.map((item) => item.id) ?? null"))->toBe(['fresh-upload', 'owned-media']);
    $page->assertNoJavaScriptErrors();
});

test('the composer still works when browser storage throws', function (): void {
    [$user, $workspace, $account] = composerAutosaveWorkspace();
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    $page->script(<<<'JS'
        (() => {
            const blocked = () => { throw new DOMException('Blocked', 'SecurityError'); };
            Storage.prototype.setItem = blocked;
            Storage.prototype.getItem = blocked;
            Storage.prototype.removeItem = blocked;

            return null;
        })();
    JS);

    openComposerForAutosave($page);
    writeUnfinishedPost($page, $account, 'Storage is blocked');
    closeComposerForAutosave($page);

    openComposerForAutosave($page);
    $page->assertMissing('@composer-resume-dialog');
    writeUnfinishedPost($page, $account, 'Still saves');
    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    expect(Post::where('workspace_id', $workspace->id)->sole()->content)->toBe('Still saves');
    $page->assertNoJavaScriptErrors();
});

test('an idea opened as a post neither prompts nor overwrites the unfinished post', function (): void {
    [$user, $workspace, $account] = composerAutosaveWorkspace();
    $idea = Idea::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'idea_stage_id' => null,
        'position' => 0,
        'title' => 'Greeting',
        'body' => 'Hello from the idea',
    ]);
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    $draft = composerAutosaveJs($user, $workspace);
    seedComposerAutosave($page, $user, $workspace->id, ['content' => 'Original unfinished', 'accountIds' => [$account->id]]);

    $page->navigate(route('app.create.ideas.show', $idea));
    waitFor($page, '@idea-editor-create-post');
    $page->click('@idea-editor-create-post');
    waitForState($page, '@composer-base-content', "element.value === 'Hello from the idea'");
    $page->assertMissing('@composer-resume-dialog')
        ->fill('@composer-base-content', 'Edited idea text');
    closeComposerForAutosave($page);

    expect($page->script("{$draft}.content"))->toBe('Original unfinished');

    $page->navigate(route('app.posts.index'));
    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->assertSeeIn('@composer-resume-preview', 'Original unfinished')
        ->assertNoJavaScriptErrors();
});

test('a custom date already in the past falls back to the default mode', function (): void {
    [$user, $workspace, $account] = composerAutosaveWorkspace();
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    $draft = composerAutosaveJs($user, $workspace);
    seedComposerAutosave($page, $user, $workspace->id, [
        'content' => 'Missed post',
        'accountIds' => [$account->id],
        'scheduleMode' => 'custom',
        'scheduledAt' => now()->subDay()->format('Y-m-d\TH:i'),
    ]);

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->click('@composer-resume-confirm');
    waitFor($page, '@composer-submit');

    expect($page->script('document.querySelector("[data-testid=composer-submit]").dataset.scheduleMode'))->toBe('now');
    $page->assertNoJavaScriptErrors();
});

test('a failed save keeps the unfinished post and marks a pruned upload on its tile', function (): void {
    [$user, $workspace, $account] = composerAutosaveWorkspace();
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    $draft = composerAutosaveJs($user, $workspace);
    seedComposerAutosave($page, $user, $workspace->id, [
        'content' => 'Pruned upload',
        'accountIds' => [$account->id],
        'media' => [
            ['id' => 'pruned-upload', 'upload_token' => 'pruned-token', 'created_at' => now()->subHour()->toISOString(), 'url' => '/images/pruned.png', 'path' => 'uploads/pruned.png', 'type' => 'image', 'mime_type' => 'image/png'],
        ],
    ]);

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->click('@composer-resume-confirm');
    waitFor($page, "@composer-{$account->id}-media-item-0");
    $page->click('@composer-save-draft');
    waitFor($page, "@composer-{$account->id}-media-error-0");

    $page->assertSeeIn("@composer-{$account->id}-media-error-0", 'This upload expired. Add the file again.')
        ->assertVisible('@post-composer-dialog');
    expect(Post::where('workspace_id', $workspace->id)->count())->toBe(0)
        ->and($page->script("{$draft}.content"))->toBe('Pruned upload');
    $page->assertNoJavaScriptErrors();
});

test('resuming a single channel adopts its own caption as the post text', function (): void {
    [$user, $workspace, $account] = composerAutosaveWorkspace();
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    $draft = composerAutosaveJs($user, $workspace);
    seedComposerAutosave($page, $user, $workspace->id, [
        'content' => 'Shared text',
        'accountIds' => [$account->id],
        'overrides' => [$account->id => ['content' => 'Channel text']],
    ]);

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->click('@composer-resume-confirm');
    waitFor($page, "@composer-caption-{$account->id}");
    waitForCondition($page, "{$draft}?.content === 'Channel text'");

    $page->assertValue("@composer-caption-{$account->id}", 'Channel text')
        ->fill("@composer-caption-{$account->id}", 'Channel text edited');
    waitForCondition($page, "{$draft}?.content === 'Channel text edited'");

    expect($page->script("{$draft}.overrides['{$account->id}']?.content ?? null"))->toBeNull();
    $page->assertNoJavaScriptErrors();
});

test('logging out removes the user\'s unfinished posts in every workspace, keeping their other items', function (): void {
    [$user, $workspace, $account] = composerAutosaveWorkspace();
    $this->actingAs($user);
    $draft = composerAutosaveJs($user, $workspace);

    $page = visit(route('app.posts.index'));
    seedComposerAutosave($page, $user, $workspace->id, ['content' => 'Private draft', 'accountIds' => [$account->id]]);
    seedComposerAutosave($page, $user, 'other-workspace', ['content' => 'Another draft']);
    setBrowserStorageItem($page, $user, 'emoji.recents', ['🚀']);
    $page->script("localStorage.setItem('trypost:unrelated', 'kept')");

    waitFor($page, '@sidebar-workspace-menu');
    $page->click('@sidebar-workspace-menu');
    waitFor($page, '@logout-button');
    $page->click('@logout-button');
    waitForCondition($page, "{$draft} === null");

    expect(browserStorageItem($page, $user, 'composer.autosave', 'other-workspace'))->toBeNull()
        ->and(browserStorageItem($page, $user, 'emoji.recents'))->toBe(['🚀'])
        ->and($page->script("localStorage.getItem('trypost:unrelated')"))->toBe('kept');
});

test('a restored custom time keeps its moment in the channel zone', function (): void {
    [$user, $workspace, $account] = composerAutosaveWorkspace();
    $user->update(['timezone' => 'Asia/Tokyo', 'time_format' => TimeFormat::TwentyFourHour]);
    $account->update(['timezone' => 'America/Sao_Paulo']);
    $day = now('America/Sao_Paulo')->addDays(3)->format('Y-m-d');
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    $draft = composerAutosaveJs($user, $workspace);
    seedComposerAutosave($page, $user, $workspace->id, [
        'content' => 'Planned in Sao Paulo',
        'accountIds' => [$account->id],
        'scheduleMode' => 'custom',
        'scheduledAt' => "{$day}T10:00",
    ]);

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->click('@composer-resume-confirm');
    waitFor($page, '@composer-submit');

    $local = CarbonImmutable::parse("{$day} 10:00", 'America/Sao_Paulo');
    expect(trim((string) $page->script('document.querySelector("[data-testid=composer-schedule-trigger]").textContent')))
        ->toBe($local->format($local->year === now()->year ? 'M j' : 'M j, Y').', 10:00')
        ->and($page->script('document.querySelector("[data-testid=composer-submit]").dataset.scheduleMode'))->toBe('custom');

    $page->click('@composer-submit');
    waitForGone($page, '@post-composer-dialog');

    expect(Post::query()->where('workspace_id', $workspace->id)->sole()->scheduled_at->toIso8601String())
        ->toBe($local->utc()->toIso8601String());
    $page->assertNoJavaScriptErrors();
});

test('an unfinished post from the old shared editor restores one card per network with its own text', function (): void {
    [$user, $workspace, $linkedin] = composerAutosaveWorkspace();
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $workspace->id]);
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    $draft = composerAutosaveJs($user, $workspace);
    seedComposerAutosave($page, $user, $workspace->id, [
        'content' => 'Shared text',
        'accountIds' => [$linkedin->id, $x->id],
        'overrides' => [$x->id => ['content' => 'X text']],
    ]);

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->click('@composer-resume-confirm');
    waitFor($page, "@composer-caption-{$linkedin->id}");

    waitForCondition($page, "{$draft}?.overrides?.['{$linkedin->id}']?.content !== undefined");
    expect($page->script("{$draft}.overrides"))->toEqual([
        $linkedin->id => ['content' => 'Shared text', 'media' => []],
        $x->id => ['content' => 'X text', 'media' => []],
    ]);
    $page->assertValue("@composer-caption-{$linkedin->id}", 'Shared text')
        ->assertSeeIn("@composer-expand-{$x->id}", 'X text')
        ->assertMissing('@composer-base-content')
        ->assertNoJavaScriptErrors();
});

/**
 * @return array<string, string|null>
 */
function composerAutosaveSavedContents(Workspace $workspace): array
{
    return Post::query()->where('workspace_id', $workspace->id)->get()
        ->mapWithKeys(fn (Post $post): array => [$post->social_account_id => $post->content])
        ->all();
}

test('two pages of one network restore the text of the page that owns one', function (): void {
    [$user, $workspace] = composerAutosaveWorkspace();
    [$first, $second] = SocialAccount::factory()->facebook()->count(2)->create(['workspace_id' => $workspace->id])->all();
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    $draft = composerAutosaveJs($user, $workspace);
    seedComposerAutosave($page, $user, $workspace->id, [
        'content' => 'Shared text',
        'accountIds' => [$first->id, $second->id],
        'overrides' => [$second->id => ['content' => 'Second page text']],
    ]);

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->click('@composer-resume-confirm');
    waitFor($page, "@composer-caption-{$first->id}");

    $page->assertValue("@composer-caption-{$first->id}", 'Second page text')
        ->assertNoJavaScriptErrors()
        ->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    expect(composerAutosaveSavedContents($workspace))->toEqual([
        $first->id => 'Second page text',
        $second->id => 'Second page text',
    ]);
});

test('resuming an unfinished post keeps its thread replies', function (): void {
    [$user, $workspace] = composerAutosaveWorkspace();
    $bluesky = SocialAccount::factory()->bluesky()->create(['workspace_id' => $workspace->id]);
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    openComposerForAutosave($page);
    writeUnfinishedPost($page, $bluesky, 'Thread root');
    $page->click('@thread-start');
    waitFor($page, '@thread-reply-0');
    $page->fill('@thread-reply-0', 'Kept reply');
    $draft = composerAutosaveJs($user, $workspace);
    waitForCondition($page, "{$draft}?.overrides?.['{$bluesky->id}']?.meta?.thread_replies?.[0]?.text === 'Kept reply'");
    closeComposerForAutosave($page);

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->click('@composer-resume-confirm');
    waitFor($page, '@thread-reply-collapsed-0');

    $page->assertSeeIn('@thread-reply-collapsed-0', 'Kept reply')
        ->assertValue("@composer-caption-{$bluesky->id}", 'Thread root')
        ->assertNoJavaScriptErrors();
});

test('the sidebar new button marks an unfinished post as soon as the composer closes and drops the mark once it is discarded', function (): void {
    [$user, , $account] = composerAutosaveWorkspace();
    $this->actingAs($user);

    $page = visit(route('app.posts.index'))->resize(1280, 900);
    waitFor($page, '@sidebar-new');
    $page->assertMissing('@sidebar-new-unfinished');

    openComposerForAutosave($page);
    writeUnfinishedPost($page, $account, 'Half written idea');
    closeComposerForAutosave($page);
    waitFor($page, '@sidebar-new-unfinished');

    $page->hover('@sidebar-new');
    waitForText($page, '@sidebar-new-unfinished-tooltip', __('sidebar.unfinished_post'));
    $page->click('@sidebar-new');
    waitForOpen($page, '@sidebar-new-menu');
    $page->assertVisible('@sidebar-new-post-unfinished')
        ->assertSeeIn('@sidebar-new-post-unfinished', __('sidebar.unfinished_post'));
    $page->keys('@sidebar-new-post', 'Escape');
    waitForGone($page, '@sidebar-new-menu');

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->click('@composer-resume-discard');
    waitForGone($page, '@composer-resume-dialog');
    closeComposerForAutosave($page);

    waitForGone($page, '@sidebar-new-unfinished');
    $page->hover('@sidebar-new');
    $page->script('new Promise((resolve) => setTimeout(resolve, 800))');
    $page->assertMissing('@sidebar-new-unfinished-tooltip');

    $page->click('@sidebar-new');
    waitForOpen($page, '@sidebar-new-menu');
    $page->assertMissing('@sidebar-new-post-unfinished')
        ->assertNoJavaScriptErrors();
});

test('the sidebar new button marks only a draft the composer offers back, not one left with labels, a disconnected channel or expired uploads', function (Closure $draft, bool $marked): void {
    [$user, $workspace, $account] = composerAutosaveWorkspace();
    $this->actingAs($user);

    $page = visit(route('app.calendar'))->resize(1280, 900);
    waitFor($page, '@sidebar-new');
    seedComposerAutosave($page, $user, $workspace->id, $draft($account));

    $page->navigate(route('app.posts.index'));
    waitFor($page, '@sidebar-new');

    if ($marked) {
        waitFor($page, '@sidebar-new-unfinished');
    } else {
        $page->script('new Promise((resolve) => setTimeout(resolve, 400))');
        $page->assertMissing('@sidebar-new-unfinished');
    }

    openComposerForAutosave($page);

    if ($marked) {
        waitFor($page, '@composer-resume-dialog');
    } else {
        $page->assertMissing('@composer-resume-dialog');
    }

    $page->assertNoJavaScriptErrors();
})->with([
    'its text' => [fn (SocialAccount $account): array => ['content' => 'Half written'], true],
    'its channel' => [fn (SocialAccount $account): array => ['accountIds' => [$account->id]], true],
    'a fresh upload' => [fn (SocialAccount $account): array => ['media' => [['id' => 'fresh', 'upload_token' => 'fresh-token', 'created_at' => now()->subHour()->toISOString(), 'url' => '/images/fresh.png', 'type' => 'image', 'mime_type' => 'image/png']]], true],
    'only labels' => [fn (SocialAccount $account): array => ['labelIds' => ['label']], false],
    'a disconnected channel' => [fn (SocialAccount $account): array => ['accountIds' => [(string) Str::uuid()]], false],
    'an expired upload' => [fn (SocialAccount $account): array => ['media' => [['id' => 'expired', 'upload_token' => 'expired-token', 'created_at' => now()->subHours(25)->toISOString(), 'url' => '/images/expired.png', 'type' => 'image', 'mime_type' => 'image/png']]], false],
]);

test('resume keeps the media a network edited with that network and the shared media as it was added', function (): void {
    [$user, $workspace, $linkedin] = composerAutosaveWorkspace();
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $workspace->id]);
    $this->actingAs($user);
    $photo = ['id' => 'photo', 'upload_token' => null, 'url' => '/images/photo.png', 'type' => 'image', 'mime_type' => 'image/png'];

    $page = visit(route('app.posts.index'));
    $draft = composerAutosaveJs($user, $workspace);
    seedComposerAutosave($page, $user, $workspace->id, [
        'content' => 'Edited for one network',
        'accountIds' => [$linkedin->id, $x->id],
        'media' => [$photo],
        'overrides' => [
            $linkedin->id => ['media_edits' => [[...$photo, 'id' => 'photo-cropped', 'url' => '/images/photo-cropped.png', 'meta' => ['alt_text' => 'Kept for LinkedIn'], 'original' => $photo]]],
        ],
    ]);

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->click('@composer-resume-confirm');
    waitForGone($page, '@composer-resume-dialog');
    waitFor($page, '@composer-media-item-0');
    waitForCondition($page, "{$draft}?.overrides?.['{$linkedin->id}']?.media_edits?.[0]?.original?.id === 'photo'");

    $page->click('@composer-next')
        ->click("@composer-account-{$linkedin->id}");
    waitFor($page, "@composer-{$linkedin->id}-alt-0");
    $page->click("@composer-{$linkedin->id}-alt-0");
    waitForState($page, '@media-editor-alt-text', "element.value === 'Kept for LinkedIn'");
    $page->click('@media-editor-cancel');
    waitForGone($page, '@media-editor');

    $page->click("@composer-account-{$x->id}");
    waitFor($page, "@composer-{$x->id}-alt-0");
    $page->click("@composer-{$x->id}-alt-0");
    waitForState($page, '@media-editor-alt-text', "element.value === ''");
    $page->assertNoJavaScriptErrors();
});

test('alt text that came with the media reaches every network, not only the first one picked', function (): void {
    [$user, $workspace, $linkedin] = composerAutosaveWorkspace();
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $workspace->id]);
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    seedComposerAutosave($page, $user, $workspace->id, [
        'content' => 'Media with its own alt text',
        'accountIds' => [$linkedin->id],
        'media' => [['id' => 'photo', 'upload_token' => null, 'url' => '/images/photo.png', 'type' => 'image', 'mime_type' => 'image/png', 'meta' => ['alt_text' => 'From the draft']]],
    ]);

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->click('@composer-resume-confirm');
    waitForGone($page, '@composer-resume-dialog');
    waitFor($page, "@composer-{$linkedin->id}-media-item-0");
    pickComposerAccount($page, $x);
    waitFor($page, '@composer-media-item-0');

    $page->click('@composer-next')
        ->click("@composer-account-{$x->id}");
    waitFor($page, "@composer-{$x->id}-alt-0");
    $page->click("@composer-{$x->id}-alt-0");
    waitForState($page, '@media-editor-alt-text', "element.value === 'From the draft'");
    $page->assertNoJavaScriptErrors();
});

test('resuming a step 1 draft whose shared upload expired keeps the file a network edited', function (): void {
    [$user, $workspace, $linkedin] = composerAutosaveWorkspace();
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $workspace->id]);
    $this->actingAs($user);
    $expired = ['id' => 'photo', 'upload_token' => 'expired-token', 'created_at' => now()->subHours(25)->toISOString(), 'url' => '/images/photo.png', 'type' => 'image', 'mime_type' => 'image/png'];
    $edit = ['id' => 'photo-cropped', 'upload_token' => 'fresh-token', 'created_at' => now()->subHour()->toISOString(), 'url' => '/images/photo-cropped.png', 'type' => 'image', 'mime_type' => 'image/png', 'meta' => ['alt_text' => 'Kept for LinkedIn'], 'original' => $expired];

    $page = visit(route('app.posts.index'));
    seedComposerAutosave($page, $user, $workspace->id, [
        'content' => 'Edited for one network',
        'accountIds' => [$linkedin->id, $x->id],
        'media' => [$expired],
        'overrides' => [$linkedin->id => ['media_edits' => [$edit]]],
    ]);

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->click('@composer-resume-confirm');
    waitForGone($page, '@composer-resume-dialog');
    waitFor($page, '@composer-media-item-0');

    $page->click('@composer-next')
        ->click("@composer-account-{$linkedin->id}");
    waitFor($page, "@composer-{$linkedin->id}-alt-0");
    $page->click("@composer-{$linkedin->id}-alt-0");
    waitForState($page, '@media-editor-alt-text', "element.value === 'Kept for LinkedIn'");
    $page->click('@media-editor-cancel');
    waitForGone($page, '@media-editor');

    $page->click("@composer-account-{$x->id}");
    waitFor($page, "@composer-{$x->id}-alt-0");
    $page->click("@composer-{$x->id}-alt-0");
    waitForState($page, '@media-editor-alt-text', "element.value === ''");
    $page->assertNoJavaScriptErrors();
});

test('resuming a one channel draft whose edited file outlived its original keeps that file when a network is added', function (): void {
    [$user, $workspace, $linkedin] = composerAutosaveWorkspace();
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $workspace->id]);
    $this->actingAs($user);
    $expired = ['id' => 'photo', 'upload_token' => 'expired-token', 'created_at' => now()->subHours(25)->toISOString(), 'url' => '/images/photo.png', 'type' => 'image', 'mime_type' => 'image/png'];
    $edited = ['id' => 'photo-cropped', 'upload_token' => 'fresh-token', 'created_at' => now()->subHour()->toISOString(), 'url' => '/images/photo-cropped.png', 'type' => 'image', 'mime_type' => 'image/png', 'original' => $expired];

    $page = visit(route('app.posts.index'));
    seedComposerAutosave($page, $user, $workspace->id, [
        'content' => 'Cropped for one network',
        'accountIds' => [$linkedin->id],
        'media' => [$edited],
        'overrides' => [],
    ]);

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->click('@composer-resume-confirm');
    waitForGone($page, '@composer-resume-dialog');
    waitFor($page, "@composer-{$linkedin->id}-media-item-0");

    pickComposerAccount($page, $x);
    waitForState($page, '@composer-media-item-0 img', "element.getAttribute('src') === '/images/photo-cropped.png'");
    $page->assertNoJavaScriptErrors();
});

test('resuming a draft whose edited file expired brings back the file it was made from', function (): void {
    [$user, $workspace, $linkedin] = composerAutosaveWorkspace();
    $this->actingAs($user);
    $original = ['id' => 'photo', 'upload_token' => null, 'url' => '/images/photo.png', 'type' => 'image', 'mime_type' => 'image/png'];
    $edited = ['id' => 'photo-cropped', 'upload_token' => 'expired-token', 'created_at' => now()->subHours(25)->toISOString(), 'url' => '/images/photo-cropped.png', 'type' => 'image', 'mime_type' => 'image/png', 'original' => $original];

    $page = visit(route('app.posts.index'));
    seedComposerAutosave($page, $user, $workspace->id, [
        'content' => 'Edited a day ago',
        'accountIds' => [$linkedin->id],
        'media' => [$edited],
        'overrides' => [],
    ]);

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->click('@composer-resume-confirm');
    waitForGone($page, '@composer-resume-dialog');

    waitForState($page, "@composer-{$linkedin->id}-media-item-0 img", "element.getAttribute('src') === '/images/photo.png'");
    $page->assertNoJavaScriptErrors();
});

test('resuming a draft whose shared upload expired keeps each network the file it edited', function (): void {
    [$user, $workspace, $linkedin] = composerAutosaveWorkspace();
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $workspace->id]);
    $this->actingAs($user);
    $expired = ['id' => 'photo', 'upload_token' => 'expired-token', 'created_at' => now()->subHours(25)->toISOString(), 'url' => '/images/photo.png', 'type' => 'image', 'mime_type' => 'image/png'];
    $forLinkedIn = ['id' => 'photo-linkedin', 'upload_token' => 'linkedin-token', 'created_at' => now()->subHour()->toISOString(), 'url' => '/images/photo-linkedin.png', 'type' => 'image', 'mime_type' => 'image/png', 'meta' => ['alt_text' => 'For LinkedIn'], 'original' => $expired];
    $forX = ['id' => 'photo-x', 'upload_token' => 'x-token', 'created_at' => now()->subHour()->toISOString(), 'url' => '/images/photo-x.png', 'type' => 'image', 'mime_type' => 'image/png', 'meta' => ['alt_text' => 'For X'], 'original' => $expired];

    $page = visit(route('app.posts.index'));
    seedComposerAutosave($page, $user, $workspace->id, [
        'content' => 'Edited for two networks',
        'accountIds' => [$linkedin->id, $x->id],
        'media' => [$expired],
        'overrides' => [
            $linkedin->id => ['media_edits' => [$forLinkedIn]],
            $x->id => ['media_edits' => [$forX]],
        ],
    ]);

    openComposerForAutosave($page);
    waitFor($page, '@composer-resume-dialog');
    $page->click('@composer-resume-confirm');
    waitForGone($page, '@composer-resume-dialog');
    waitFor($page, '@composer-media-item-0');

    $page->click('@composer-next')
        ->click("@composer-account-{$x->id}");
    waitForState($page, "@composer-{$x->id}-media-item-0 img", "element.getAttribute('src') === '/images/photo-x.png'");
    $page->click("@composer-{$x->id}-alt-0");
    waitForState($page, '@media-editor-alt-text', "element.value === 'For X'");
    $page->click('@media-editor-cancel');
    waitForGone($page, '@media-editor');

    $page->click("@composer-account-{$linkedin->id}");
    waitForState($page, "@composer-{$linkedin->id}-media-item-0 img", "element.getAttribute('src') === '/images/photo-linkedin.png'");
    $page->assertNoJavaScriptErrors();
});
