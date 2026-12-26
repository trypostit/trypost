<?php

declare(strict_types=1);

use App\Actions\Post\CreatePosts;
use App\Dto\MediaItem;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Jobs\PublishPost;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\PostingSchedule;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * @return list<string>
 */
function cardActionsMenuItems(mixed $page, string $key): array
{
    return $page->script(<<<JS
        Array.from(document.querySelectorAll('[data-testid="post-card-menu-content-{$key}"] [role="menuitem"], [data-testid="post-card-menu-content-{$key}"] [role="separator"]'))
            .map((element) => element.getAttribute('role') === 'separator' ? '---' : element.dataset.testid.replace('-{$key}', ''))
    JS);
}

function openCardActionsMenu(mixed $page, string $key): void
{
    waitFor($page, "@post-card-menu-{$key}");
    $page->click("@post-card-menu-{$key}");
    waitFor($page, "@post-card-menu-content-{$key}");
}

/**
 * @return array{0: User, 1: Workspace, 2: SocialAccount}
 */
function cardActionsSetup(): array
{
    $user = User::factory()->create(['timezone' => 'UTC']);
    $workspace = Workspace::factory()->create([
        'user_id' => $user->id,
        'account_id' => $user->account_id,
    ]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);

    $time = now()->utc()->addHours(6)->format('H:00');
    $schedule = PostingSchedule::empty();

    foreach (range(0, 6) as $day) {
        $schedule = $schedule->withTime($day, $time);
    }

    $channel = SocialAccount::factory()->linkedin()->create([
        'workspace_id' => $workspace->id,
        'timezone' => 'UTC',
        'posting_schedule' => $schedule,
    ]);

    return [$user, $workspace, $channel];
}

/**
 * @param  array<string, mixed>  $overrides
 */
function cardActionsPost(User $user, Workspace $workspace, SocialAccount $channel, array $overrides = []): Post
{
    return CreatePosts::execute($workspace, $user, [
        'status' => 'scheduled',
        'queue' => 'next',
        'content' => 'Card actions post',
        'media' => [],
        'label_ids' => [],
        'destinations' => [[
            'social_account_id' => $channel->id,
            'content_type' => ContentType::LinkedInPost->value,
            'meta' => [],
        ]],
        ...$overrides,
    ])->first();
}

test('a queued card shows publish now, edit and the menu in order', function (): void {
    [$user, $workspace, $channel] = cardActionsSetup();
    $queued = cardActionsPost($user, $workspace, $channel);
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    waitFor($page, "@post-publish-now-{$queued->id}");

    $footer = $page->script(<<<JS
        Array.from(document.querySelector('[data-testid="post-publish-now-{$queued->id}"]').parentElement.children)
            .map((element) => element.dataset.testid ?? element.querySelector('[data-testid]')?.dataset.testid)
    JS);

    expect($footer)->toBe([
        "post-notes-trigger-{$queued->id}",
        "post-publish-now-{$queued->id}",
        "post-edit-{$queued->id}",
        "post-card-menu-{$queued->id}",
    ])
        ->and($page->script("!!document.querySelector('[data-testid=\"post-publish-now-{$queued->id}\"] svg')"))->toBeTrue()
        ->and($page->script(<<<JS
            ['post-publish-now', 'post-edit', 'post-card-menu']
                .every((id) => document.querySelector(`[data-testid="\${id}-{$queued->id}"]`).classList.contains('border-border-strong'))
        JS))->toBeTrue()
        ->and($page->script(<<<JS
            ['post-edit', 'post-card-menu'].every((id) => {
                const box = document.querySelector(`[data-testid="\${id}-{$queued->id}"]`).getBoundingClientRect();
                return Math.round(box.width) === Math.round(box.height);
            })
        JS))->toBeTrue();

    $page->assertSeeIn("@post-publish-now-{$queued->id}", __('posts.publish.actions.publish_now'));

    openCardActionsMenu($page, $queued->id);

    expect(cardActionsMenuItems($page, $queued->id))->toBe([
        'post-move-drafts',
        'post-duplicate',
        'post-recurrence-open',
        'post-details-open',
        '---',
        'post-move-top',
        'post-move-up',
        'post-move-down',
        '---',
        'post-delete',
    ]);

    $page->assertSeeIn("@post-move-drafts-{$queued->id}", __('posts.publish.actions.move_to_drafts'))
        ->assertSeeIn("@post-duplicate-{$queued->id}", __('posts.publish.actions.duplicate'))
        ->assertSeeIn("@post-details-open-{$queued->id}", __('posts.show.title'))
        ->assertSeeIn("@post-delete-{$queued->id}", __('posts.publish.actions.delete'))
        ->assertMissing("@post-copy-id-{$queued->id}")
        ->assertSeeIn("@post-recurrence-open-{$queued->id}", __('posts.recurrence.make'))
        ->assertNoJavaScriptErrors();
});

test('publish now on a queued card sends the post', function (): void {
    Queue::fake([PublishPost::class]);
    [$user, $workspace, $channel] = cardActionsSetup();
    $queued = cardActionsPost($user, $workspace, $channel);
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    waitFor($page, "@post-publish-now-{$queued->id}");
    $page->click("@post-publish-now-{$queued->id}");

    waitForDatabase($page, fn () => $queued->refresh()->status === PostStatus::Publishing);

    expect($queued->refresh()->status)->toBe(PostStatus::Publishing);
    $page->assertNoJavaScriptErrors();
});

test('move to drafts takes the card out of the queue and updates the tab counts', function (): void {
    [$user, $workspace, $channel] = cardActionsSetup();
    $queued = cardActionsPost($user, $workspace, $channel);
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    waitFor($page, '@publish-tab-count-queue');
    $page->assertSeeIn('@publish-tab-count-queue', '1');

    openCardActionsMenu($page, $queued->id);
    $page->click("@post-move-drafts-{$queued->id}");
    waitForGone($page, "@post-card-{$queued->id}");

    expect($queued->refresh()->status)->toBe(PostStatus::Draft);
    letPageRun($page, 1000);
    expect(elementsMap($page, '@flash-success-toast', 'element.dataset.testid'))->toBeEmpty();
    $page->assertMissing("@post-card-{$queued->id}")
        ->assertSeeIn('@publish-tab-count-drafts', '1')
        ->assertNoJavaScriptErrors();
    expect($page->script("document.querySelector('[data-testid=\"publish-tab-count-queue\"]')?.textContent.trim() ?? '0'"))->toBe('0');
});

test('duplicate opens the composer with the post on its channel, and saves a copy to another network too', function (): void {
    Storage::fake();
    [$user, $workspace, $channel] = cardActionsSetup();
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $workspace->id, 'timezone' => 'UTC']);
    $queued = cardActionsPost($user, $workspace, $channel);
    $image = Media::factory()->ownedByPost($queued)->create(['meta' => ['width' => 1, 'height' => 1]]);
    Storage::put($image->path, (string) file_get_contents(base_path('tests/fixtures/1x1.png')));
    $queued->update(['media' => [MediaItem::fromMedia($image)->toArray()]]);
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    openCardActionsMenu($page, $queued->id);
    $page->click("@post-duplicate-{$queued->id}");
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, "@composer-account-{$channel->id}");

    expect(Post::query()->count())->toBe(1)
        ->and($page->script('new URLSearchParams(location.search).get("edit")'))->toBeNull();
    $page->assertPresent("@composer-account-{$channel->id}")
        ->assertMissing("@composer-account-{$x->id}")
        ->assertSeeIn('@post-composer-dialog', 'Card actions post');

    $page->click('@composer-add-account')
        ->click("@composer-account-option-{$x->id}");
    waitFor($page, "@composer-account-{$x->id}");
    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    $copies = Post::query()->whereKeyNot($queued->id)->get();

    expect($copies->pluck('social_account_id')->all())->toEqualCanonicalizing([$channel->id, $x->id])
        ->and($copies->pluck('content')->unique()->all())->toBe(['Card actions post'])
        ->and($copies->map(fn (Post $copy): string => $copy->ownedMedia()->sole()->id)->unique())->toHaveCount(2)
        ->and($image->fresh()->post_id)->toBe($queued->id);
    $page->assertNoJavaScriptErrors();
});

test('duplicating a draft without a channel opens the composer with no channel picked', function (): void {
    [$user, $workspace, $channel] = cardActionsSetup();
    $draft = Post::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'content' => 'A draft from before channels',
    ]);
    $this->actingAs($user);

    $page = visit(route('app.posts.index', ['tab' => 'drafts']));
    openCardActionsMenu($page, $draft->id);
    $page->click("@post-duplicate-{$draft->id}");
    waitForOpen($page, '@post-composer-dialog');
    waitForState($page, '@composer-base-content', "element.value === 'A draft from before channels'");

    $page->assertMissing("@composer-account-{$channel->id}")
        ->assertNoJavaScriptErrors();
    expect(Post::query()->count())->toBe(1);
});

test('a duplicate keeps the original\'s settings on its own network only', function (): void {
    [$user, $workspace, $channel] = cardActionsSetup();
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $workspace->id, 'timezone' => 'UTC']);
    $original = CreatePosts::execute($workspace, $user, [
        'status' => 'draft',
        'content' => 'Thread opener',
        'media' => [],
        'destinations' => [[
            'social_account_id' => $x->id,
            'content_type' => ContentType::XPost->value,
            'meta' => ['thread_replies' => [['text' => 'Second post', 'media' => []]]],
        ]],
    ])->sole();
    $this->actingAs($user);

    $page = visit(route('app.posts.index', ['tab' => 'drafts']));
    openCardActionsMenu($page, $original->id);
    $page->click("@post-duplicate-{$original->id}");
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, "@composer-account-{$x->id}");

    $page->click('@composer-add-account')
        ->click("@composer-account-option-{$channel->id}");
    waitFor($page, "@composer-account-{$channel->id}");
    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    $xCopy = Post::query()->whereKeyNot($original->id)->where('social_account_id', $x->id)->sole();
    $linkedinCopy = Post::query()->where('social_account_id', $channel->id)->sole();

    expect(data_get($xCopy->meta, 'thread_replies.0.text'))->toBe('Second post')
        ->and(data_get($linkedinCopy->meta, 'thread_replies'))->toBeNull()
        ->and($linkedinCopy->content_type)->toBe(ContentType::LinkedInPost);
    $page->assertNoJavaScriptErrors();
});

test('post details opens a read-only preview of the post', function (): void {
    [$user, $workspace, $channel] = cardActionsSetup();
    $queued = cardActionsPost($user, $workspace, $channel);
    $this->actingAs($user);

    $page = visit(route('app.posts.index'));
    openCardActionsMenu($page, $queued->id);
    $page->click("@post-details-open-{$queued->id}");
    waitFor($page, "@post-details-{$queued->id}");

    $page->assertSeeIn("@post-details-{$queued->id}", __('posts.show.title'))
        ->assertSeeIn("@post-details-status-{$queued->id}", __('posts.status.scheduled'))
        ->assertSeeIn("@post-details-text-{$queued->id}", 'Card actions post')
        ->assertSeeIn("@post-details-target-{$queued->id}", $channel->display_label)
        ->assertNoJavaScriptErrors();
    expect($page->script("document.querySelector('[data-testid=\"post-details-time-{$queued->id}\"]').textContent.trim()"))
        ->not->toBe(__('posts.publish.unscheduled'));
});

test('draft and sent menus only offer the actions valid for their status', function (): void {
    [$user, $workspace, $channel] = cardActionsSetup();
    $draft = cardActionsPost($user, $workspace, $channel, ['status' => 'draft', 'queue' => null]);
    $published = Post::factory()->forAccount($channel)->published()->create([
        'user_id' => $user->id,
        'published_at' => now()->subHour(),
    ]);
    $this->actingAs($user);

    $page = visit(route('app.posts.index', ['tab' => 'drafts']));
    openCardActionsMenu($page, $draft->id);

    expect(cardActionsMenuItems($page, $draft->id))->toBe([
        'post-publish-now',
        'post-duplicate',
        'post-details-open',
        '---',
        'post-delete',
    ]);
    $page->assertVisible("@post-add-to-queue-{$draft->id}")
        ->assertMissing("@post-copy-id-{$draft->id}")
        ->assertMissing("@post-move-drafts-{$draft->id}")
        ->assertNoJavaScriptErrors();

    $page = visit(route('app.posts.index', ['tab' => 'sent']));
    openCardActionsMenu($page, $published->id);

    expect(cardActionsMenuItems($page, $published->id))->toBe([
        'post-duplicate',
        'post-details-open',
        '---',
        'post-share-link',
        'post-copy-link',
    ]);
    $page->assertMissing("@post-publish-now-{$published->id}")
        ->assertMissing("@post-copy-id-{$published->id}")
        ->assertMissing("@post-move-drafts-{$published->id}")
        ->assertMissing("@post-edit-{$published->id}")
        ->assertNoJavaScriptErrors();
});

test('a sent post with a link offers to share it in a new post and to copy it', function (): void {
    [$user, $workspace, $channel] = cardActionsSetup();
    $url = 'https://www.instagram.com/p/DeUigjqFOr_/';
    $published = Post::factory()->forAccount($channel)->published()->create([
        'user_id' => $user->id,
        'published_at' => now()->subHour(),
    ]);
    $published->forceFill(['platform_url' => $url])->save();
    $this->actingAs($user);

    $page = visit(route('app.posts.index', ['tab' => 'sent']));
    openCardActionsMenu($page, $published->id);

    expect(cardActionsMenuItems($page, $published->id))->toBe([
        'post-duplicate',
        'post-details-open',
        '---',
        'post-share-link',
        'post-copy-link',
    ]);

    $page->script('window.__copied = null; navigator.clipboard.writeText = async (text) => { window.__copied = text; };');
    $page->click("@post-copy-link-{$published->id}");
    waitForCondition($page, 'window.__copied !== null');
    expect($page->script('window.__copied'))->toBe($url);

    openCardActionsMenu($page, $published->id);
    $page->click("@post-share-link-{$published->id}");
    waitFor($page, '@post-composer-dialog');
    waitFor($page, "@composer-account-{$channel->id}");
    waitFor($page, "@composer-caption-{$channel->id}");

    $page->assertVisible("@composer-account-{$channel->id}")
        ->assertValue("@composer-caption-{$channel->id}", $url)
        ->assertSeeIn('@composer-header', __('posts.create.title'))
        ->assertDontSeeIn('@composer-header', __('posts.edit.title'))
        ->assertNoJavaScriptErrors();
});
