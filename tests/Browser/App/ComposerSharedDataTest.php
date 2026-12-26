<?php

declare(strict_types=1);

use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Http;

/**
 * @return array{0: User, 1: Workspace, 2: SocialAccount, 3: SocialAccount}
 */
function composerSharedDataSetup(array $tiktokCreatorInfo = []): array
{
    $user = User::factory()->create(['timezone' => 'UTC']);
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);

    $pinterest = SocialAccount::factory()->pinterest()->create([
        'workspace_id' => $workspace->id,
        'username' => 'pinner',
        'timezone' => 'UTC',
        'token_expires_at' => now()->addDays(20),
    ]);
    $tiktok = SocialAccount::factory()->tiktok()->create([
        'workspace_id' => $workspace->id,
        'username' => 'tiktoker',
        'timezone' => 'UTC',
        'token_expires_at' => now()->addDays(20),
    ]);

    Http::fake([
        config('trypost.platforms.pinterest.api').'/boards*' => Http::response([
            'items' => [['id' => 'board_live', 'name' => 'Live board', 'media' => ['image_cover_url' => null]]],
            'bookmark' => null,
        ]),
        config('trypost.platforms.tiktok.api').'/post/publish/creator_info/query/' => Http::response(['data' => [
            'creator_nickname' => 'Tik',
            'creator_username' => 'tiktoker',
            'privacy_level_options' => ['SELF_ONLY'],
            'comment_disabled' => false,
            'duet_disabled' => false,
            'stitch_disabled' => false,
            'max_video_post_duration_sec' => 600,
            ...$tiktokCreatorInfo,
        ]]),
    ]);

    return [$user, $workspace, $pinterest, $tiktok];
}

function composerSharedDataPost(Workspace $workspace, SocialAccount $account, ContentType $contentType, array $meta = []): Post
{
    return Post::factory()->forAccount($account, $contentType)->create([
        'workspace_id' => $workspace->id,
        'user_id' => $workspace->user_id,
        'status' => PostStatus::Scheduled,
        'content' => 'Shared data post',
        'scheduled_at' => now('UTC')->addMonthNoOverflow()->startOfMonth()->addDays(10)->setTime(10, 0),
        'meta' => $meta,
    ]);
}

test('editing from the calendar opens the post with its board', function (): void {
    [$user, $workspace, $pinterest] = composerSharedDataSetup();
    $post = composerSharedDataPost($workspace, $pinterest, ContentType::PinterestPin, ['board_id' => 'board_live']);
    $this->actingAs($user);

    $page = visit(route('app.calendar', ['view' => 'month', 'month' => $post->scheduled_at->format('Y-m-d')]));
    waitFor($page, "@calendar-post-{$post->id}");
    $page->click("@calendar-post-{$post->id}");
    waitFor($page, "@post-details-edit-{$post->id}");
    $page->click("@post-details-edit-{$post->id}");
    waitFor($page, '@pinterest-board-selected');

    $page->assertSeeIn('@pinterest-board-selected', 'Live board')
        ->assertNoJavaScriptErrors();
});

function clickComposerSharedDataNewPost(mixed $page): void
{
    $menuOpen = "Boolean(document.querySelector('[data-testid=\"sidebar-new-menu\"][data-state=\"open\"]'))";

    for ($attempt = 0; $attempt < 3 && ! $page->script($menuOpen); $attempt++) {
        $page->click('@sidebar-new');
        waitForState($page, '@sidebar-new-menu[data-state="open"]', 'true');
    }

    waitFor($page, '@sidebar-new-post');
    $page->click('@sidebar-new-post');
}

function openComposerFromSidebar(mixed $page): void
{
    clickComposerSharedDataNewPost($page);
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, '@composer-add-account');
}

function closeComposerSharedData(mixed $page): void
{
    $page->click('@composer-close');
    waitForGone($page, '@post-composer-dialog');
}

function composerSharedDataZoneLabel(mixed $page, SocialAccount $channel): string
{
    $page->click('@composer-add-account');
    waitFor($page, "@composer-account-option-{$channel->id}");
    $page->click("@composer-account-option-{$channel->id}");
    waitFor($page, '@composer-schedule-trigger');
    $page->click('@composer-schedule-trigger');
    waitForState($page, '@composer-schedule-picker, @composer-schedule-custom', 'true');

    if (! $page->script('Boolean(document.querySelector(\'[data-testid="composer-schedule-picker"]\'))')) {
        $page->click('@composer-schedule-custom');
    }

    waitFor($page, '@composer-schedule-timezone');

    return trim((string) $page->script('document.querySelector("[data-testid=composer-schedule-timezone]").textContent'));
}

test('the next composer open shows a channel time zone the user just changed without a page visit', function (): void {
    [$user, $workspace] = composerSharedDataSetup();
    $channel = SocialAccount::factory()->linkedin()->create(['workspace_id' => $workspace->id, 'timezone' => 'UTC']);
    $this->actingAs($user);

    $page = visit(route('app.insights'));
    openComposerFromSidebar($page);
    expect(composerSharedDataZoneLabel($page, $channel))->toContain('UTC');
    closeComposerSharedData($page);

    $channel->update(['timezone' => 'Asia/Tokyo']);

    clickComposerSharedDataNewPost($page);
    waitFor($page, '@composer-resume-discard');
    $page->click('@composer-resume-discard');
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, '@composer-add-account');
    composerSharedDataZoneLabel($page, $channel);
    waitForText($page, '@composer-schedule-timezone', 'Tokyo');

    expect(trim((string) $page->script('document.querySelector("[data-testid=composer-schedule-timezone]").textContent')))->toContain('Tokyo');
    $page->assertNoJavaScriptErrors();
});

test('a signature created in the composer is there when the composer opens again', function (): void {
    [$user, $workspace] = composerSharedDataSetup();
    $this->actingAs($user);

    $page = visit(route('app.insights'));
    openComposerFromSidebar($page);
    $page->click('@composer-base-signature')
        ->click('@composer-signatures-empty-create')
        ->fill('@composer-signature-name', 'Launch tags')
        ->fill('@composer-signature-content', '#launch')
        ->click('@submit-composer-signature')
        ->assertSee('Launch tags');
    closeComposerSharedData($page);

    openComposerFromSidebar($page);
    $page->click('@composer-base-signature');
    waitForText($page, '@composer-signatures-popover', 'Launch tags');

    $page->assertSeeIn('@composer-signatures-popover', 'Launch tags')
        ->assertNoJavaScriptErrors();
    expect($workspace->signatures()->where('name', 'Launch tags')->exists())->toBeTrue();
});

test('editing a tiktok post keeps its stored interaction flags', function (): void {
    [$user, $workspace, , $tiktok] = composerSharedDataSetup();
    Http::fake([
        config('trypost.platforms.tiktok.api').'/post/publish/creator_info/query/' => Http::response(['data' => [
            'creator_nickname' => 'Tik',
            'creator_username' => 'tiktoker',
            'privacy_level_options' => ['SELF_ONLY'],
            'comment_disabled' => true,
            'duet_disabled' => false,
            'stitch_disabled' => false,
            'max_video_post_duration_sec' => 600,
        ]]),
    ]);
    $post = Post::factory()->forAccount($tiktok, ContentType::TikTokVideo)->draft()->create([
        'user_id' => $user->id,
        'content' => 'TikTok draft',
        'meta' => ['privacy_level' => 'SELF_ONLY', 'allow_comments' => true],
    ]);
    $this->actingAs($user);

    $page = visit(route('app.posts.index', ['edit' => $post->id]));
    waitFor($page, '@tiktok-allow-comments');
    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    expect(data_get($post->fresh()->meta, 'allow_comments'))->toBeTrue();
});

function saveNewTikTokDraft(mixed $page, SocialAccount $tiktok, ?Closure $beforeSave = null): void
{
    openComposerFromSidebar($page);
    $page->click('@composer-add-account');
    waitFor($page, "@composer-account-option-{$tiktok->id}");
    $page->click("@composer-account-option-{$tiktok->id}");
    waitFor($page, '@tiktok-allow-comments');

    if ($beforeSave !== null) {
        $beforeSave($page);
    }

    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');
}

function openNewMastodonPost(mixed $page, SocialAccount $mastodon): void
{
    openComposerFromSidebar($page);
    $page->click('@composer-add-account');
    waitFor($page, "@composer-account-option-{$mastodon->id}");
    $page->click("@composer-account-option-{$mastodon->id}");
    waitFor($page, '@mastodon-visibility');
}

test('a new mastodon post starts public', function (): void {
    [$user, $workspace] = composerSharedDataSetup();
    $mastodon = SocialAccount::factory()->mastodon()->create(['workspace_id' => $workspace->id, 'timezone' => 'UTC']);
    $this->actingAs($user);

    $page = visit(route('app.insights'));
    openNewMastodonPost($page, $mastodon);
    $page->assertSeeIn('@mastodon-visibility', __('posts.form.mastodon.visibility.public'));

    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    $mastodonPosts = Post::query()->where('social_account_id', $mastodon->id)->get();
    expect($mastodonPosts)->toHaveCount(1, $mastodonPosts->map->only(['id', 'origin', 'status', 'content', 'meta', 'user_id', 'created_at', 'platform_post_id'])->toJson());
    expect(Post::query()->where('social_account_id', $mastodon->id)->sole()->meta)->toEqual(['visibility' => 'public']);
    $page->assertNoJavaScriptErrors();
});

test('a new mastodon post keeps the visibility picked for it', function (): void {
    [$user, $workspace] = composerSharedDataSetup();
    $mastodon = SocialAccount::factory()->mastodon()->create(['workspace_id' => $workspace->id, 'timezone' => 'UTC']);
    $this->actingAs($user);

    $page = visit(route('app.insights'));
    openNewMastodonPost($page, $mastodon);
    $page->click('@mastodon-visibility');
    waitFor($page, '@mastodon-visibility-unlisted');
    $page->click('@mastodon-visibility-unlisted');
    waitForText($page, '@mastodon-visibility', __('posts.form.mastodon.visibility.unlisted'));

    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    $mastodonPosts = Post::query()->where('social_account_id', $mastodon->id)->get();
    expect($mastodonPosts)->toHaveCount(1, $mastodonPosts->map->only(['id', 'origin', 'status', 'content', 'meta', 'user_id', 'created_at', 'platform_post_id'])->toJson());
    expect(Post::query()->where('social_account_id', $mastodon->id)->sole()->meta)->toEqual(['visibility' => 'unlisted']);
    $page->assertNoJavaScriptErrors();
});

test('a new tiktok post starts public to everyone with comments allowed', function (): void {
    [$user, , , $tiktok] = composerSharedDataSetup(['privacy_level_options' => ['PUBLIC_TO_EVERYONE', 'FOLLOWER_OF_CREATOR', 'SELF_ONLY']]);
    $this->actingAs($user);

    $page = visit(route('app.insights'));
    saveNewTikTokDraft($page, $tiktok, function (mixed $page): void {
        $page->assertSeeIn('@tiktok-privacy-level', __('posts.form.tiktok.privacy.public'))
            ->assertAttribute('@tiktok-allow-comments', 'data-state', 'checked')
            ->assertMissing('@tiktok-public-unavailable')
            ->assertMissing('@tiktok-comments-turned-off');
    });

    $meta = Post::query()->where('social_account_id', $tiktok->id)->sole()->meta;
    expect(data_get($meta, 'privacy_level'))->toBe('PUBLIC_TO_EVERYONE')
        ->and(data_get($meta, 'allow_comments'))->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

test('a new tiktok post leaves what the creator cannot use unset and says why', function (): void {
    [$user, , , $tiktok] = composerSharedDataSetup(['comment_disabled' => true, 'duet_disabled' => true, 'stitch_disabled' => true]);
    $this->actingAs($user);

    $page = visit(route('app.insights'));
    saveNewTikTokDraft($page, $tiktok, function (mixed $page): void {
        $page->assertSeeIn('@tiktok-public-unavailable', __('posts.form.tiktok.privacy_public_unavailable'))
            ->assertSeeIn('@tiktok-comments-turned-off', __('posts.form.tiktok.interaction_disabled_by_creator'))
            ->assertSeeIn('@tiktok-duet-turned-off', __('posts.form.tiktok.interaction_disabled_by_creator'))
            ->assertSeeIn('@tiktok-stitch-turned-off', __('posts.form.tiktok.interaction_disabled_by_creator'));
    });

    $meta = Post::query()->where('social_account_id', $tiktok->id)->sole()->meta;
    expect(data_get($meta, 'privacy_level'))->toBeNull()
        ->and(data_get($meta, 'allow_comments'))->toBeFalse();
    $page->assertNoJavaScriptErrors();
});

test('a new tiktok post saved with another network gets its defaults without opening its settings', function (): void {
    [$user, , $pinterest, $tiktok] = composerSharedDataSetup(['privacy_level_options' => ['PUBLIC_TO_EVERYONE', 'SELF_ONLY']]);
    $this->actingAs($user);

    $page = visit(route('app.insights'));
    openComposerFromSidebar($page);

    pickComposerAccount($page, $pinterest);
    pickComposerAccount($page, $tiktok);
    $page->keys('@composer-account-option-'.$tiktok->id, 'Escape');
    waitFor($page, '@composer-next');
    $page->click('@composer-next');
    waitForState($page, "@composer-issues-{$tiktok->id}", "element.textContent.trim() === '1'");
    $page->assertMissing('@tiktok-privacy-level')
        ->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    expect(Post::query()->where('social_account_id', $tiktok->id)->sole()->meta)
        ->toMatchArray(['privacy_level' => 'PUBLIC_TO_EVERYONE', 'allow_comments' => true]);
    $page->assertNoJavaScriptErrors();
});

test('editing a post shows a server media error on the item it belongs to', function (): void {
    [$user, $workspace] = composerSharedDataSetup();
    $linkedin = SocialAccount::factory()->linkedin()->create(['workspace_id' => $workspace->id, 'timezone' => 'UTC']);
    $post = Post::factory()->forAccount($linkedin, ContentType::LinkedInPost)->draft()->create(['user_id' => $user->id, 'content' => 'Two images']);
    $media = collect(['kept.png', 'gone.png'])->map(fn (string $name): Media => Media::factory()->create([
        'workspace_id' => $workspace->id,
        'post_id' => $post->id,
        'mediable_type' => null,
        'mediable_id' => null,
        'collection' => Media::COLLECTION_MEDIA,
        'original_filename' => $name,
        'mime_type' => 'image/png',
    ]));
    $post->update(['media' => $media->map(fn (Media $item): array => [
        'id' => $item->id,
        'path' => $item->path,
        'url' => $item->url,
        'type' => 'image',
        'mime_type' => 'image/png',
        'original_filename' => $item->original_filename,
        'meta' => ['width' => 1200, 'height' => 1200],
    ])->all()]);
    $this->actingAs($user);

    $page = visit(route('app.posts.index', ['edit' => $post->id]));
    waitForCount($page, '[data-testid$="-media-item"]', 2);
    $post->update(['media' => [$post->media[0]]]);
    $media->last()->delete();

    $page->click('@composer-save-draft');
    waitForState($page, '[data-testid$="-media-error-1"]', 'true');

    expect($page->script("document.querySelector('[data-testid\$=\"-media-error-0\"]')"))->toBeNull();
    $page->assertNoJavaScriptErrors();
});
