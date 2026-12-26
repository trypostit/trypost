<?php

declare(strict_types=1);

use App\Actions\Post\UpdatePost;
use App\Enums\Post\ScheduleMode;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Jobs\PublishPost;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceLabel;
use App\Services\Social\Discord\DiscordClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery\MockInterface;

function seedUnsavedChangesReel(): Post
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('member'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $account = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::Instagram]);
    $post = Post::factory()->forAccount($account, ContentType::InstagramReel)->create([
        'user_id' => $user->id,
        'content' => 'Unsaved changes',
        'meta' => [],
    ]);
    test()->actingAs($user);

    return $post;
}

test('closing an edited post without changes asks nothing', function (): void {
    $post = seedUnsavedChangesReel();

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-share-to-feed');
    $page->click('@composer-close');
    waitForGone($page, '@post-composer-dialog');

    $page->assertMissing('@post-composer-dialog')
        ->assertMissing('@unsaved-changes-dialog')
        ->assertNoJavaScriptErrors();
});

test('closing an edited post with unsaved changes asks first, keeps it open on cancel and drops the changes on discard', function (): void {
    $post = seedUnsavedChangesReel();

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-share-to-feed');
    $page->click('@instagram-share-to-feed')
        ->click('@composer-close');
    waitFor($page, '@unsaved-changes-dialog');

    $page->click('@unsaved-changes-keep');
    waitForGone($page, '@unsaved-changes-dialog');
    $page->assertVisible('@post-composer-dialog')
        ->click('@composer-close');
    waitFor($page, '@unsaved-changes-discard');
    $page->click('@unsaved-changes-discard');
    waitForGone($page, '@post-composer-dialog');

    $page->assertMissing('@post-composer-dialog')->assertNoJavaScriptErrors();
    expect($post->fresh()->meta)->toBe([]);
});

test('saving an edited post closes it without asking', function (): void {
    $post = seedUnsavedChangesReel();

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-share-to-feed');
    $page->click('@instagram-share-to-feed')
        ->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    $page->assertMissing('@unsaved-changes-dialog')->assertNoJavaScriptErrors();
    expect(data_get($post->fresh()->meta, 'share_to_feed'))->toBeFalse();
});

test('after saving an edited post the list shows the saved post and one back leaves it for the page before', function (): void {
    $post = seedUnsavedChangesReel();
    $page = openUnsavedChangesFromList($post, route('app.settings.preferences'));

    $page->fill("@composer-caption-{$post->social_account_id}", 'Saved from the composer')
        ->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');
    waitForCondition($page, "!location.search.includes('edit=')");
    waitForText($page, "@post-card-{$post->id}", 'Saved from the composer');

    $page->assertPathIs(unsavedChangesListPath())
        ->assertSeeIn("@post-card-{$post->id}", 'Saved from the composer');
    $page->back();
    waitForPath($page, parse_url(route('app.settings.preferences'), PHP_URL_PATH));

    $page->assertPathIs((string) parse_url(route('app.settings.preferences'), PHP_URL_PATH))
        ->assertNoJavaScriptErrors();
    expect($post->fresh()->content)->toContain('Saved from the composer');
});

test('a query parameter added to the edit entry after it opened still lets one back after saving reach the page before', function (): void {
    $post = seedUnsavedChangesReel();
    $page = openUnsavedChangesFromList($post, route('app.settings.preferences'));
    $page->script("window.history.replaceState(window.history.state, '', window.location.href + '&queue_days=14')");

    $page->fill("@composer-caption-{$post->social_account_id}", 'Saved after a partial reload')
        ->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');
    waitForCondition($page, "!location.search.includes('edit=')");
    waitForText($page, "@post-card-{$post->id}", 'Saved after a partial reload');
    $page->back();
    waitForPath($page, parse_url(route('app.settings.preferences'), PHP_URL_PATH));

    $page->assertPathIs((string) parse_url(route('app.settings.preferences'), PHP_URL_PATH))
        ->assertNoJavaScriptErrors();
});

test('closing an untouched post with X then one back leaves the list for the page before', function (): void {
    $post = seedUnsavedChangesReel();
    $page = openUnsavedChangesFromList($post, route('app.settings.preferences'));

    $page->click('@composer-close');
    waitForGone($page, '@post-composer-dialog');
    waitForCondition($page, "!location.search.includes('edit=')");
    $page->assertPathIs(unsavedChangesListPath())->assertMissing('@unsaved-changes-dialog');

    $page->back();
    waitForPath($page, parse_url(route('app.settings.preferences'), PHP_URL_PATH));

    $page->assertPathIs((string) parse_url(route('app.settings.preferences'), PHP_URL_PATH))
        ->assertNoJavaScriptErrors();
});

test('a post opened by its edit link saves and closes onto the list without stepping back', function (string $leave): void {
    $post = seedUnsavedChangesReel();

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-share-to-feed');
    $page->script(<<<'JS'
        (() => {
            window.__backs = 0;
            window.__entries = history.length;
            const back = window.history.back.bind(window.history);
            window.history.back = () => { window.__backs++; back(); };
        })()
    JS);

    $page->click($leave === 'save' ? '@composer-save-draft' : '@composer-close');
    waitForGone($page, '@post-composer-dialog');
    waitForCondition($page, "!location.search.includes('edit=')");
    $page->script('new Promise((resolve) => setTimeout(resolve, 500))');

    $page->assertPathIs(unsavedChangesListPath())
        ->assertMissing('@unsaved-changes-dialog')
        ->assertNoJavaScriptErrors();
    expect($page->script('window.__backs'))->toBe(0)
        ->and($page->script('history.length === window.__entries'))->toBeTrue();
})->with(['save', 'close']);

test('after saving a post edited from the calendar, a channel drafts tab or the approvals tab, it lands back there and one back reaches the page before', function (string $from, bool $aiConnected): void {
    $post = seedUnsavedChangesReel();
    if ($aiConnected) {
        connectAiTo($post->user);
    }
    $account = $post->socialAccount;
    $scheduledAt = now('UTC')->addDay()->setTime(15, 0);
    $state = match ($from) {
        'calendar' => ['status' => PostStatus::Scheduled, 'schedule_mode' => ScheduleMode::Custom, 'scheduled_at' => $scheduledAt],
        'approvals' => ['status' => PostStatus::PendingApproval, 'scheduled_at' => now()->addHour(), 'approval_requested_by' => $post->user_id],
        default => [],
    };
    $post->forceFill($state)->saveQuietly();
    $list = match ($from) {
        'calendar' => route('app.calendar', ['view' => 'week', 'week' => $scheduledAt->startOfWeek()->format('Y-m-d')]),
        'channel drafts' => route('app.channels.publish', ['account' => $account, 'tab' => 'drafts']),
        'approvals' => route('app.posts.index', ['tab' => 'approvals']),
    };
    $listPath = (string) parse_url($list, PHP_URL_PATH);
    $before = (string) parse_url(route('app.settings.preferences'), PHP_URL_PATH);

    $page = visit(route('app.settings.preferences'))->resize(1280, 900)->navigate($list);
    $edit = $from === 'calendar' ? "@post-details-edit-{$post->id}" : "@post-edit-{$post->id}";
    waitFor($page, '@app-content-shell');
    if ($aiConnected) {
        letPageRun($page, 600);
        $page->assertMissing('@mcp-prompt');
    } else {
        waitFor($page, '@mcp-prompt');
    }
    if ($from === 'calendar') {
        waitFor($page, "@calendar-post-{$post->id}");
        $page->click("@calendar-post-{$post->id}");
    }
    waitFor($page, $edit);
    $page->click($edit);
    waitFor($page, '@instagram-share-to-feed');

    $page->click('@instagram-share-to-feed')
        ->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');
    $page->script('new Promise((resolve) => setTimeout(resolve, 500))');
    waitForPath($page, $listPath);
    waitForCondition($page, "!location.search.includes('edit=')");
    $page->assertPathIs($listPath)->assertMissing('@unsaved-changes-dialog');

    $page->back();
    waitForPath($page, $before);

    $page->assertPathIs($before)->assertNoJavaScriptErrors();
    expect(data_get($post->fresh()->meta, 'share_to_feed'))->toBeFalse();
})->with(['calendar', 'channel drafts', 'approvals'])->with([
    'with the invitation to connect an AI' => false,
    'with an AI connected' => true,
]);

test('saving an edited post never moves through history before the saved page lands', function (): void {
    $post = seedUnsavedChangesReel();
    $page = openUnsavedChangesFromList($post);
    $page->script(<<<'JS'
        (() => {
            window.__saved = false;
            window.__backsBeforeSaved = 0;
            const open = XMLHttpRequest.prototype.open;
            XMLHttpRequest.prototype.open = function (method, url, ...rest) {
                if (String(method).toUpperCase() === 'PUT') {
                    this.addEventListener('loadend', () => { window.__saved = true; });
                }
                return open.call(this, method, url, ...rest);
            };
            const back = window.history.back.bind(window.history);
            window.history.back = () => {
                if (!window.__saved) window.__backsBeforeSaved++;
                back();
            };
        })()
    JS);

    $page->click('@instagram-share-to-feed')
        ->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');
    $page->script('new Promise((resolve) => setTimeout(resolve, 500))');

    expect($page->script('window.__saved'))->toBeTrue()
        ->and($page->script('window.__backsBeforeSaved'))->toBe(0);
    expect(data_get($post->fresh()->meta, 'share_to_feed'))->toBeFalse();
});

test('closing an untouched post of any network asks nothing, even when its settings fill in on their own', function (Platform $platform, ContentType $contentType, array $meta, bool $clickTextFirst): void {
    Http::fake([
        config('trypost.platforms.pinterest.api').'/boards*' => Http::response(['items' => [['id' => 'board_1', 'name' => 'Ideas']]]),
        '*' => Http::response([], 200),
    ]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('member'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $account = SocialAccount::factory()->create([
        'workspace_id' => $workspace->id,
        'platform' => $platform,
        'access_token' => 'channel-token',
        'token_expires_at' => now()->addDays(20),
    ]);
    $post = Post::factory()->forAccount($account, $contentType)->create([
        'user_id' => $user->id,
        'content' => 'Untouched post',
        'meta' => $meta,
    ]);
    $this->mock(DiscordClient::class, function (MockInterface $discord): void {
        $discord->shouldReceive('channels')->andReturn([['id' => '111', 'name' => 'general', 'type' => 0]]);
        $discord->shouldReceive('cachedChannels')->andReturnNull();
    });
    $this->actingAs($user);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    if ($clickTextFirst) {
        waitFor($page, '@composer-editor-column');
        $page->script(<<<'JS'
            (() => {
                const target = document.querySelector('[data-testid="composer-editor-column"] [contenteditable="true"]') ?? document.querySelector('[data-testid="composer-editor-column"]');
                const options = { bubbles: true, cancelable: true, pointerType: 'mouse', button: 0 };
                target.dispatchEvent(new PointerEvent('pointerdown', options));
                target.dispatchEvent(new PointerEvent('pointerup', options));
                target.dispatchEvent(new MouseEvent('click', options));
            })()
        JS);
    }
    waitFor($page, '@channel-settings-rows');
    $page->script('new Promise((resolve) => setTimeout(resolve, 1000))');
    $page->click('@composer-close');
    waitForGoneOrShown($page, gone: '@post-composer-dialog', shown: '@unsaved-changes-dialog');

    $page->assertMissing('@unsaved-changes-dialog')
        ->assertMissing('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
})->with([
    'youtube without a title' => [Platform::YouTube, ContentType::YouTubeShort, []],
    'pinterest with a board' => [Platform::Pinterest, ContentType::PinterestPin, ['board_id' => 'board_1']],
    'tiktok' => [Platform::TikTok, ContentType::TikTokVideo, []],
    'google business' => [Platform::GoogleBusiness, ContentType::GoogleBusinessPost, []],
    'discord without a channel name' => [Platform::Discord, ContentType::DiscordMessage, ['channel_id' => '111']],
])->with([
    'closed after the settings load' => [false],
    'text clicked right away' => [true],
]);

test('closing an untouched post with media, a time or a queue slot asks nothing', function (ContentType $contentType, array $media, array $schedule): void {
    $post = seedUnsavedChangesReel();
    $post->forceFill(['content_type' => $contentType, 'media' => $media, ...$schedule])->save();

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@channel-settings-rows');
    $page->script('new Promise((resolve) => setTimeout(resolve, 1000))');
    $page->click('@composer-close');
    waitForGone($page, '@post-composer-dialog');

    $page->assertMissing('@unsaved-changes-dialog')->assertNoJavaScriptErrors();
})->with([
    'reel video, scheduled' => [ContentType::InstagramReel, [[
        'id' => 'video-1', 'type' => 'video', 'path' => 'medias/clip.mp4', 'url' => 'https://example.com/clip.mp4',
        'mime_type' => 'video/mp4', 'original_filename' => 'clip.mp4', 'meta' => ['cover_offset_ms' => 1200],
    ]], ['status' => PostStatus::Scheduled, 'scheduled_at' => now()->addDay()]],
    'carousel with tags, draft' => [ContentType::InstagramFeed, [
        ['id' => 'image-1', 'type' => 'image', 'path' => 'medias/a.jpg', 'url' => 'https://example.com/a.jpg', 'mime_type' => 'image/jpeg', 'original_filename' => 'a.jpg', 'meta' => ['user_tags' => [['username' => 'alice', 'x' => 0.5, 'y' => 0.5]]]],
        ['id' => 'image-2', 'type' => 'image', 'path' => 'medias/b.jpg', 'url' => 'https://example.com/b.jpg', 'mime_type' => 'image/jpeg', 'original_filename' => 'b.jpg'],
    ], []],
]);

test('switching only the schedule of an edited post asks before closing', function (): void {
    $post = seedUnsavedChangesReel();
    $post->forceFill(['status' => PostStatus::Scheduled, 'scheduled_at' => now()->addDay()])->save();

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@composer-schedule-trigger');
    $page->click('@composer-schedule-trigger');
    waitFor($page, '@composer-schedule-more-actions');
    $page->click('@composer-schedule-more-actions');
    waitFor($page, '@composer-schedule-now');
    $page->click('@composer-schedule-now');
    waitForState($page, '@composer-submit', "element.dataset.scheduleMode === 'now'");

    $page->click('@composer-close');
    waitFor($page, '@unsaved-changes-dialog');

    $page->assertVisible('@unsaved-changes-dialog')->assertNoJavaScriptErrors();
});

test('picking a discord channel stores its name for the preview', function (): void {
    Http::fake(['*' => Http::response([], 200)]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('member'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $account = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::Discord]);
    $post = Post::factory()->forAccount($account, ContentType::DiscordMessage)->create([
        'user_id' => $user->id,
        'content' => 'Release notes',
        'meta' => [],
    ]);
    $this->mock(DiscordClient::class, function (MockInterface $discord): void {
        $discord->shouldReceive('channels')->andReturn([['id' => '111', 'name' => 'general', 'type' => 0]]);
        $discord->shouldReceive('cachedChannels')->andReturn([['id' => '111', 'name' => 'general']]);
    });
    $this->actingAs($user);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@channel-settings-rows [role="combobox"]:not([disabled])');
    $page->assertNoJavaScriptErrors()
        ->script("document.querySelector('[data-testid=\"channel-settings-rows\"] [role=\"combobox\"]').click()");
    waitForText($page, '[role="option"]', 'general');
    $page->script("[...document.querySelectorAll('[role=\"option\"]')].find((option) => option.textContent.includes('general')).click()");
    waitForText($page, '@channel-settings-rows [role="combobox"]', 'general');

    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    expect($post->fresh()->meta)->toMatchArray(['channel_id' => '111', 'channel_name' => 'general']);
});

test('following an app link away from an edited post asks first and leaves only on discard', function (): void {
    $post = seedUnsavedChangesReel();

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-share-to-feed');
    $page->click('@instagram-share-to-feed')
        ->script("document.querySelector('[data-testid=\"sidebar-logo\"]').click()");
    waitFor($page, '@unsaved-changes-dialog');

    $page->assertVisible('@post-composer-dialog')
        ->click('@unsaved-changes-keep');
    waitForGone($page, '@unsaved-changes-dialog');
    $page->assertVisible('@post-composer-dialog')
        ->script("document.querySelector('[data-testid=\"sidebar-logo\"]').click()");
    waitFor($page, '@unsaved-changes-discard');
    $page->click('@unsaved-changes-discard');
    waitForGone($page, '@post-composer-dialog');

    $page->assertMissing('@post-composer-dialog')->assertNoJavaScriptErrors();
    expect($post->fresh()->meta)->toBe([]);
});

function unsavedChangesListPath(): string
{
    return (string) parse_url(route('app.posts.index'), PHP_URL_PATH);
}

function openUnsavedChangesFromList(Post $post, ?string $from = null, string $readyTestId = 'instagram-share-to-feed', string $tab = 'drafts'): mixed
{
    $list = route('app.posts.index', ['tab' => $tab]);
    $page = $from === null
        ? visit($list)->resize(1280, 900)
        : visit($from)->resize(1280, 900)->navigate($list);
    waitFor($page, "@post-edit-{$post->id}");
    $page->click("@post-edit-{$post->id}");
    waitFor($page, "@{$readyTestId}");

    return $page;
}

/**
 * A Mastodon post whose channel lacks a reply scope Mastodon is set to ask for
 * here, so its thread is held back with the save-and-reconnect link (the
 * Mastodon connect start is a page of the app, so the visit lands in it).
 */
function seedHeldBackMastodonThread(int $channels = 1): Post
{
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    gateFeature(Platform::Mastodon, GatedFeature::ThreadReplies, ['write:replies'], ['message' => 'posts.form.thread.unsupported', 'member_message' => 'posts.form.thread.reply_empty']);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('member'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $accounts = SocialAccount::factory()->mastodon()->count($channels)->create(['workspace_id' => $workspace->id]);
    $accounts->first()->update(['scopes' => ['write:statuses', 'write:replies']]);
    $accounts->last()->update(['scopes' => ['write:statuses']]);
    $post = Post::factory()->forAccount($accounts->last(), ContentType::MastodonPost)->create([
        'user_id' => $user->id,
        'content' => 'Held back',
        'meta' => ['visibility' => 'public', 'thread_replies' => [['text' => 'Second post', 'media' => []]]],
    ]);
    test()->actingAs($user);

    return $post;
}

test('saving a held-back thread to reconnect its channel leaves for the connect page instead of stepping back', function (bool $fromList, bool $edited): void {
    $post = seedHeldBackMastodonThread();
    $post->update(['status' => PostStatus::Scheduled, 'scheduled_at' => now()->addDay()->startOfHour()]);
    $page = $fromList
        ? openUnsavedChangesFromList($post, route('app.settings.preferences'), "channel-permission-warning-{$post->social_account_id}-reconnect", 'queue')
        : visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, "@channel-permission-warning-{$post->social_account_id}-reconnect");
    $page->assertSeeIn("@channel-permission-warning-{$post->social_account_id}", __('posts.form.thread.unsupported'));
    waitForState($page, '@composer-submit', "element.getAttribute('aria-disabled') === 'true'");

    if ($edited) {
        $page->click("@composer-caption-{$post->social_account_id}")
            ->type("@composer-caption-{$post->social_account_id}", 'Edited before reconnecting');
    }

    $page->click("@channel-permission-warning-{$post->social_account_id}-reconnect");
    waitForPath($page, route('app.social.mastodon.connect', absolute: false));

    expect($page->script("new URLSearchParams(location.search).get('reconnect')"))->toBe($post->social_account_id)
        ->and($post->fresh()->status)->toBe(PostStatus::Draft)
        ->and(Str::contains($post->fresh()->content, 'Edited before reconnecting'))->toBe($edited);
})->with(['opened from the list' => true, 'opened by its edit link' => false])
    ->with(['untouched' => false, 'with unsaved edits' => true]);

test('save and reconnect leaves for the connect page with no page load still waiting for the server', function (): void {
    $post = seedHeldBackMastodonThread();
    $post->update(['status' => PostStatus::Scheduled, 'scheduled_at' => now()->addDay()->startOfHour()]);
    $reconnect = "@channel-permission-warning-{$post->social_account_id}-reconnect";
    $page = openUnsavedChangesFromList($post, route('app.settings.preferences'), Str::after($reconnect, '@'), 'queue');
    waitFor($page, $reconnect);
    $page->script(<<<'JS'
        (() => {
            let inFlight = 0;
            const loadsPage = ({ detail }) => detail.visit.method === 'get';
            window.addEventListener('inertia:start', (event) => {
                if (loadsPage(event)) {
                    inFlight++;
                }
            }, true);
            window.addEventListener('inertia:finish', (event) => {
                if (loadsPage(event)) {
                    inFlight--;
                }
            }, true);
            window.addEventListener('beforeunload', () => {
                sessionStorage.setItem('visitsInFlightOnLeaving', String(inFlight));
            });
        })()
    JS);

    $page->click($reconnect);
    waitForPath($page, route('app.social.mastodon.connect', absolute: false));

    expect($page->script("sessionStorage.getItem('visitsInFlightOnLeaving')"))->toBe('0')
        ->and($page->script("new URLSearchParams(location.search).get('reconnect')"))->toBe($post->social_account_id);
    $page->assertNoJavaScriptErrors();
});

test('save and reconnect on an edit comes back to the composer on the saved draft', function (): void {
    $post = seedHeldBackMastodonThread();
    $page = openUnsavedChangesFromList($post, route('app.settings.preferences'), "channel-permission-warning-{$post->social_account_id}-reconnect");
    $page->fill("@composer-caption-{$post->social_account_id}", 'Edited before reconnecting');

    $page->click("@channel-permission-warning-{$post->social_account_id}-reconnect");
    waitForPath($page, route('app.social.mastodon.connect', absolute: false));
    $returnTo = route('app.posts.index', ['edit' => $post->id, 'tab' => 'drafts'], absolute: false);

    expect($page->script("new URLSearchParams(location.search).get('return_to')"))->toBe($returnTo);

    $page->navigate(route('app.posts.index', ['edit' => $post->id, 'tab' => 'drafts']));
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, "@composer-caption-{$post->social_account_id}");

    $page->assertValue("@composer-caption-{$post->social_account_id}", 'Edited before reconnecting')
        ->assertNoJavaScriptErrors();
});

test('save and reconnect on a new post comes back to the draft saved for the reconnected channel', function (): void {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $bluesky = SocialAccount::factory()->bluesky()->create(['workspace_id' => $workspace->id]);
    $mastodon = SocialAccount::factory()->mastodon()->create(['workspace_id' => $workspace->id, 'scopes' => ['read:accounts', 'write:media']]);
    $this->actingAs($user->fresh());

    $page = visit(route('app.posts.create'))->resize(1280, 900);
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, '@composer-add-account');
    $page->fill('@composer-base-content', 'New post to reconnect')
        ->click('@composer-add-account')
        ->click("@composer-account-option-{$bluesky->id}")
        ->click("@composer-account-option-{$mastodon->id}")
        ->click('@composer-next');
    waitFor($page, "@composer-expand-{$mastodon->id}");
    $page->click("@composer-expand-{$mastodon->id}");
    waitFor($page, "@channel-permission-warning-{$mastodon->id}-reconnect");

    $page->click("@channel-permission-warning-{$mastodon->id}-reconnect");
    waitForPath($page, route('app.social.mastodon.connect', absolute: false));

    $drafts = Post::query()->where('workspace_id', $workspace->id)->get();
    $mastodonDraft = $drafts->firstWhere('social_account_id', $mastodon->id);

    expect($drafts)->toHaveCount(2)
        ->and($drafts->pluck('status')->unique()->all())->toBe([PostStatus::Draft])
        ->and($page->script("new URLSearchParams(location.search).get('return_to')"))->toBe(route('app.posts.edit', $mastodonDraft, absolute: false));

    $page->navigate(route('app.posts.edit', $mastodonDraft));
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, "@composer-caption-{$mastodon->id}");

    $page->assertValue("@composer-caption-{$mastodon->id}", 'New post to reconnect')
        ->assertMissing("@composer-caption-{$bluesky->id}")
        ->assertNoJavaScriptErrors();
});

test('saving only the caption keeps replies changed in another session', function (bool $hadReplies): void {
    $post = seedHeldBackMastodonThread();

    if (! $hadReplies) {
        $post->update(['meta' => []]);
    }

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    $caption = "@composer-caption-{$post->social_account_id}";
    waitFor($page, $caption);
    $page->fill($caption, 'Caption edit only');
    $post->update(['meta' => ['thread_replies' => [['text' => 'Added in a second session', 'media' => []]]]]);
    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    $saved = $post->fresh();
    expect($saved->content)->toBe('Caption edit only')
        ->and(data_get($saved->meta, 'thread_replies.0.text'))->toBe('Added in a second session');
    $page->assertNoJavaScriptErrors();
})->with(['thread added' => false, 'thread edited' => true]);

test('reconnecting a finalized post or saving it from a direct link shows its read-only details and warning', function (bool $fromDrafts, bool $reconnect): void {
    $post = seedHeldBackMastodonThread();
    $link = "@channel-permission-warning-{$post->social_account_id}-reconnect";
    $page = $fromDrafts
        ? openUnsavedChangesFromList($post, null, Str::after($link, '@'))
        : visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, $link);
    $caption = "@composer-caption-{$post->social_account_id}";
    $page->click($caption)->fill($caption, 'Unsaved caption');
    $post->update(['status' => PostStatus::Publishing]);
    if ($reconnect) {
        $page->script(<<<'JS'
            (() => {
                const open = XMLHttpRequest.prototype.open;
                XMLHttpRequest.prototype.open = function (method, url, ...rest) {
                    if (method.toUpperCase() === 'GET' && new URL(url, location.href).searchParams.has('post')) {
                        XMLHttpRequest.prototype.open = open;
                        const send = this.send.bind(this);
                        this.send = (...args) => { window.resumePublishList = () => send(...args); };
                    }
                    return open.call(this, method, url, ...rest);
                };
            })()
        JS);
    }

    $page->click($reconnect ? $link : '@composer-save-draft');
    waitFor($page, "@post-details-{$post->id}");
    waitForText($page, '@flash-banner-toast', __('posts.flash.cannot_edit_finalized'));
    if ($reconnect) {
        waitForCondition($page, "typeof window.resumePublishList === 'function'");
        waitForGone($page, '@post-composer-dialog');
        $page->script('window.resumePublishList()');
        waitFor($page, "@post-publishing-{$post->id}");
    }

    $page->assertMissing('@post-composer-dialog')
        ->assertSeeIn("@post-details-status-{$post->id}", __('posts.status.publishing'))
        ->assertSeeIn("@thread-view-post-{$post->id}-0", 'Held back')
        ->assertNoJavaScriptErrors();
    expect($post->fresh()->content)->toBe('Held back')
        ->and($page->script("new URLSearchParams(location.search).get('post')"))->toBe($post->id);
})->with([
    'reconnect from an edit link' => [false, true],
    'reconnect from drafts' => [true, true],
    'save draft from an edit link' => [false, false],
]);

test('reconnecting a finalized post opens its details even outside the visible list', function (bool $filtered): void {
    $post = seedHeldBackMastodonThread();
    $link = "@channel-permission-warning-{$post->social_account_id}-reconnect";
    $query = ['tab' => 'drafts'];
    if ($filtered) {
        $query['untagged'] = 1;
    }
    $page = visit(route('app.posts.index', $query))->resize(1280, 900);
    waitFor($page, "@post-edit-{$post->id}");
    $page->click("@post-edit-{$post->id}");
    waitFor($page, $link);

    $admin = workspaceMember($post->workspace, 'admin');
    $update = ['status' => PostStatus::Publishing->value, 'content' => 'Published from the other session', 'meta' => ['thread_replies' => null]];
    if ($filtered) {
        $label = WorkspaceLabel::factory()->create(['workspace_id' => $post->workspace_id]);
        $update['label_ids'] = [$label->id];
    } else {
        Post::factory()->forAccount($post->socialAccount)->publishing()->count(config('app.pagination.default'))->create([
            'user_id' => $post->user_id,
            'scheduled_at' => now()->subMinute(),
        ]);
    }
    Queue::fake([PublishPost::class]);
    UpdatePost::execute($post->workspace, $post->fresh(), $update, $admin);

    $page->click($link);
    waitFor($page, "@post-details-{$post->id}");
    waitForText($page, '@flash-banner-toast', __('posts.flash.cannot_edit_finalized'));
    $page->assertMissing('@post-composer-dialog')
        ->assertMissing("@post-card-{$post->id}")
        ->assertSeeIn("@post-details-{$post->id}", 'Published from the other session')
        ->assertNoJavaScriptErrors();
    expect($page->script("new URLSearchParams(location.search).get('post')"))->toBe($post->id);
    if ($filtered) {
        expect($page->script("new URLSearchParams(location.search).get('untagged')"))->toBe('1');
    }
})->with(['another admin adds a label' => true, 'outside the publishing page size' => false]);

test('save and reconnect leaves a new approval request intact when the editor is stale', function (): void {
    $post = seedHeldBackMastodonThread();
    $link = "@channel-permission-warning-{$post->social_account_id}-reconnect";
    $other = Post::factory()->forAccount($post->socialAccount)->draft()->create([
        'user_id' => $post->user_id,
        'content' => 'Another draft',
        'meta' => $post->meta,
    ]);
    $page = openUnsavedChangesFromList($post, null, Str::after($link, '@'));
    $caption = "@composer-caption-{$post->social_account_id}";
    $page->click($caption)->fill($caption, 'Unsaved caption');

    $requester = workspaceMember($post->workspace);
    $post->update(['status' => PostStatus::PendingApproval, 'approval_requested_by' => $requester->id]);
    $page->click($link);
    waitForGoneOrShown($page, '@post-composer-dialog', '@composer-errors');

    expect($post->fresh())->status->toBe(PostStatus::PendingApproval)
        ->approval_requested_by->toBe($requester->id)
        ->content->toBe('Held back');

    $page->assertVisible('@post-composer-dialog')
        ->assertSeeIn('@composer-errors', __('posts.form.reconnect.pending_approval'))
        ->assertValue("@composer-caption-{$post->social_account_id}", 'Unsaved caption')
        ->assertMissing($link);

    $page->click('@composer-close');
    waitFor($page, '@unsaved-changes-discard');
    $page->click('@unsaved-changes-discard');
    waitForGone($page, '@post-composer-dialog');
    waitFor($page, "@post-edit-{$other->id}");
    $page->click("@post-edit-{$other->id}");
    waitFor($page, $link);
    $page->assertValue("@composer-caption-{$other->social_account_id}", 'Another draft')
        ->assertMissing('@composer-errors')
        ->assertNoJavaScriptErrors();
});

test('a member who cannot manage channels is told an admin needs to reconnect, with no link', function (): void {
    $post = seedHeldBackMastodonThread();
    $member = workspaceMember($post->workspace);
    $post->update(['user_id' => $member->id]);
    test()->actingAs($member);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitForText($page, "@channel-permission-warning-{$post->social_account_id}", __('posts.form.thread.reply_empty'));
    waitForState($page, '@composer-submit', "element.getAttribute('aria-disabled') === 'true'");

    $page->assertMissing("@channel-permission-warning-{$post->social_account_id}-reconnect")
        ->assertNoJavaScriptErrors();
});

test('a channel lacking the publish scope names its network in the warning and the blocked schedule button', function (): void {
    $post = seedHeldBackMastodonThread();
    $post->socialAccount->update(['scopes' => ['write:replies']]);
    $message = __('channels.permissions.publish.message', ['network' => Platform::Mastodon->label()]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitForText($page, "@channel-permission-warning-{$post->social_account_id}", $message);
    waitForState($page, '@composer-submit', "element.getAttribute('aria-disabled') === 'true'");
    expect(Str::squish($page->text("@channel-permission-warning-{$post->social_account_id}")))
        ->toBe("{$message} ".__('posts.form.reconnect.save'));
    $page->hover('@composer-submit');
    waitForText($page, '@composer-blocked-tooltip', $message);

    $page->assertNoJavaScriptErrors();
});

test('a network whose connect does not ask for the replies scope offers no thread in the composer', function (bool $requested): void {
    $post = seedHeldBackMastodonThread();
    $post->update(['meta' => []]);
    $post->socialAccount->update(['scopes' => ['write:statuses', 'write:replies']]);

    if (! $requested) {
        config(['trypost.platforms.mastodon.scopes' => ['read:accounts', 'read:statuses', 'write:statuses', 'write:media']]);
    }

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, "@composer-caption-{$post->social_account_id}");

    if ($requested) {
        waitFor($page, '@thread-start');
    } else {
        letPageRun($page, 1000);
        $page->assertMissing('@thread-start');
    }

    $page->assertNoJavaScriptErrors();
})->with(['asked for' => true, 'left out' => false]);

test('a stored thread on a network whose connect does not ask for the replies scope is held back with a warning, and the preview drops its replies', function (): void {
    $post = seedHeldBackMastodonThread();
    $post->socialAccount->update(['scopes' => ['write:statuses', 'write:replies']]);
    config(['trypost.platforms.mastodon.scopes' => ['read:accounts', 'read:statuses', 'write:statuses', 'write:media']]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitForText($page, "@thread-unavailable-warning-{$post->social_account_id}", __('posts.form.thread.unsupported', ['network' => Platform::Mastodon->label()]));
    waitForState($page, '@composer-submit', "element.getAttribute('aria-disabled') === 'true'");

    $page->assertMissing('@thread-start')
        ->assertMissing('@preview-thread')
        ->assertMissing("@channel-permission-warning-{$post->social_account_id}")
        ->keys("@composer-caption-{$post->social_account_id}", 'Shift+Enter')
        ->assertMissing('@thread-reply-collapsed-1')
        ->click('@thread-reply-collapsed-0')
        ->keys('@thread-reply-0', 'Shift+Enter')
        ->assertMissing('@thread-reply-1')
        ->assertMissing('@thread-add-reply')
        ->assertMissing("@composer-{$post->social_account_id}-poll")
        ->click('@thread-reply-remove-0')
        ->assertNoJavaScriptErrors();
    waitForGone($page, '@thread-replies');
    waitForState($page, '@composer-submit', "element.getAttribute('aria-disabled') !== 'true'");
});

test('a card of two channels warns about the one that lacks the reply scope and reconnects that one', function (): void {
    $post = seedHeldBackMastodonThread(channels: 2);
    $blockedChannel = $post->socialAccount;
    $other = $post->workspace->socialAccounts()->whereKeyNot($blockedChannel->id)->value('id');
    $page = visit(route('app.posts.create'))->resize(1280, 900);
    waitForOpen($page, '@post-composer-dialog');

    foreach ([$other, $blockedChannel->id] as $accountId) {
        $page->click('@composer-add-account');
        waitFor($page, "@composer-account-option-{$accountId}");
        $page->click("@composer-account-option-{$accountId}")
            ->click('@composer-header');
        waitForGone($page, "@composer-account-option-{$accountId}");
    }

    waitFor($page, '@thread-start');
    $page->click('@thread-start');
    waitFor($page, '@thread-reply-0');
    $page->fill('@thread-reply-0', 'Second post');
    waitFor($page, "@channel-permission-warning-{$other}-reconnect");
    $page->assertSeeIn("@channel-permission-warning-{$other}", $blockedChannel->display_name);
    expect(Str::squish($page->text("@channel-permission-warning-{$other}")))
        ->toBe("{$blockedChannel->display_name}: ".__('posts.form.thread.unsupported').' '.__('posts.form.reconnect.save'));
    $requests = $page->script(<<<JS
        (() => {
            const reconnect = document.querySelector('[data-testid="channel-permission-warning-{$other}-reconnect"]');
            let requests = 0;
            const countSave = ({ detail }) => {
                if (detail.visit.method === 'post') {
                    requests++;
                }
            };
            document.addEventListener('inertia:before', countSave);
            reconnect.click();
            reconnect.click();
            document.removeEventListener('inertia:before', countSave);

            return requests;
        })()
    JS);
    expect($requests)->toBe(1);
    waitForCondition($page, "new URLSearchParams(location.search).get('reconnect') === '{$blockedChannel->id}'");

    $page->assertNoJavaScriptErrors();
    expect($blockedChannel->posts()->whereKeyNot($post->id)->sole())
        ->status->toBe(PostStatus::Draft)
        ->meta->thread_replies->toEqual([['text' => 'Second post', 'media' => []]]);
});

test('a post waiting for approval never offers save-and-reconnect, so saving cannot take it out of review', function (): void {
    $post = seedHeldBackMastodonThread();
    $post->update(['status' => PostStatus::PendingApproval, 'approval_requested_by' => $post->user_id]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, "@channel-permission-warning-{$post->social_account_id}");

    $page->assertMissing("@channel-permission-warning-{$post->social_account_id}-reconnect")
        ->assertVisible('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
    expect($post->fresh()->status)->toBe(PostStatus::PendingApproval);
});

test('the browser back button on an edited post asks first, keeps the edit on cancel and goes back on discard', function (): void {
    $post = seedUnsavedChangesReel();
    $page = openUnsavedChangesFromList($post);

    $page->click('@instagram-share-to-feed');
    waitForState($page, '@instagram-share-to-feed', "element.getAttribute('aria-checked') === 'false'");
    $page->back();
    waitFor($page, '@unsaved-changes-dialog');

    $page->assertVisible('@post-composer-dialog')
        ->click('@unsaved-changes-keep');
    waitForGone($page, '@unsaved-changes-dialog');
    $page->assertVisible('@post-composer-dialog')
        ->assertAttribute('@instagram-share-to-feed', 'aria-checked', 'false');

    $page->back();
    waitFor($page, '@unsaved-changes-discard');
    $page->click('@unsaved-changes-discard');
    waitForGone($page, '@post-composer-dialog');

    $page->assertMissing('@post-composer-dialog')
        ->assertPathIs(unsavedChangesListPath())
        ->assertNoJavaScriptErrors();
    expect($post->fresh()->meta)->toBe([]);
});

test('the browser back button on an untouched post closes it without asking', function (): void {
    $post = seedUnsavedChangesReel();
    $page = openUnsavedChangesFromList($post);

    $page->back();
    waitForGone($page, '@post-composer-dialog');

    $page->assertMissing('@post-composer-dialog')
        ->assertMissing('@unsaved-changes-dialog')
        ->assertPathIs(unsavedChangesListPath())
        ->assertNoJavaScriptErrors();
    expect($page->script("location.search.includes('edit=')"))->toBeFalse();
});

test('after saving an edited post the browser back button does not reopen it or ask', function (): void {
    $post = seedUnsavedChangesReel();
    $page = openUnsavedChangesFromList($post, route('app.settings.preferences'));

    $page->click('@instagram-share-to-feed')
        ->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');
    waitForCondition($page, "!location.search.includes('edit=')");
    $page->back();
    $page->script('new Promise((resolve) => setTimeout(resolve, 800))');

    $page->assertMissing('@post-composer-dialog')
        ->assertMissing('@unsaved-changes-dialog')
        ->assertPathIs((string) parse_url(route('app.settings.preferences'), PHP_URL_PATH))
        ->assertNoJavaScriptErrors();
    expect(data_get($post->fresh()->meta, 'share_to_feed'))->toBeFalse();
});

test('after discarding an edited post the browser back button does not reopen it or ask', function (): void {
    $post = seedUnsavedChangesReel();
    $page = openUnsavedChangesFromList($post);

    $page->click('@instagram-share-to-feed')
        ->click('@composer-close');
    waitFor($page, '@unsaved-changes-discard');
    $page->click('@unsaved-changes-discard');
    waitForGone($page, '@post-composer-dialog');
    $page->back();
    $page->script('new Promise((resolve) => setTimeout(resolve, 800))');

    $page->assertMissing('@post-composer-dialog')
        ->assertMissing('@unsaved-changes-dialog')
        ->assertNoJavaScriptErrors();
    expect($post->fresh()->meta)->toBe([]);
});

test('closing an untouched tiktok post asks nothing when the creator settings turn interactions off', function (Platform $platform, ContentType $contentType, array $meta, string $settledSelector, string $settledState): void {
    Http::fake([
        config('trypost.platforms.tiktok.api').'/post/publish/creator_info/query/' => Http::response(['data' => [
            'creator_nickname' => 'Tik',
            'creator_username' => 'tiktoker',
            'privacy_level_options' => ['PUBLIC_TO_EVERYONE', 'SELF_ONLY'],
            'comment_disabled' => true,
            'duet_disabled' => true,
            'stitch_disabled' => true,
            'max_video_post_duration_sec' => 600,
        ]]),
        '*' => Http::response([], 200),
    ]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('member'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $account = SocialAccount::factory()->create([
        'workspace_id' => $workspace->id,
        'platform' => $platform,
        'access_token' => 'channel-token',
        'token_expires_at' => now()->addDays(20),
    ]);
    $post = Post::factory()->forAccount($account, $contentType)->create([
        'user_id' => $user->id,
        'content' => 'Untouched post',
        'meta' => $meta,
    ]);
    $this->actingAs($user);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@channel-settings-rows');
    waitForState($page, $settledSelector, $settledState);
    $page->click('@composer-close');
    waitForGone($page, '@post-composer-dialog');

    $page->assertMissing('@unsaved-changes-dialog')
        ->assertMissing('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
})->with([
    'tiktok creator turns interactions off' => [Platform::TikTok, ContentType::TikTokVideo, ['allow_comments' => true, 'allow_duet' => true, 'allow_stitch' => true], '@tiktok-allow-comments', 'element.disabled'],
]);

test('a music cover renewed after the post opened does not count as an unsaved change', function (): void {
    $pixel = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
    Http::fake([
        config('trypost.platforms.instagram-facebook.graph_api').'/846373660299207*' => Http::response([
            'audio_id' => '846373660299207', 'title' => 'Summer Song', 'cover_artwork_thumbnail_uri' => "{$pixel}#fresh",
        ]),
        '*' => Http::response([], 200),
    ]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('member'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $account = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::InstagramFacebook]);
    $post = Post::factory()->forAccount($account, ContentType::InstagramReel)->create([
        'user_id' => $user->id,
        'content' => 'Reel with music',
        'meta' => ['audio' => ['id' => '846373660299207', 'title' => 'Summer Song', 'cover_url' => $pixel, 'preview_url' => 'https://example.com/summer-song.m4a']],
    ]);
    $this->actingAs($user);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-music-selected-cover');
    $page->script('new Promise((resolve) => setTimeout(resolve, 500))');
    $page->script("document.querySelector('[data-testid=\"instagram-music-selected-cover\"]').dispatchEvent(new Event('error'))");
    waitForState($page, '@instagram-music-selected-cover', "element.getAttribute('src')?.endsWith('#fresh')");
    $page->assertAttributeContains('@instagram-music-selected-cover', 'src', '#fresh')
        ->click('@composer-close');
    waitForGone($page, '@post-composer-dialog');

    $page->assertMissing('@unsaved-changes-dialog')
        ->assertMissing('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
});

function seedUnsavedChangesReelWithBareTrack(): Post
{
    $pixel = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
    Http::fake([
        config('trypost.platforms.instagram-facebook.graph_api').'/846373660299207*' => Http::response([
            'audio_id' => '846373660299207',
            'title' => 'Summer Song',
            'display_artist' => 'The Band',
            'cover_artwork_thumbnail_uri' => "{$pixel}#fresh",
            'download_url' => 'https://example.com/summer-song.m4a',
        ]),
        '*' => Http::response([], 200),
    ]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('member'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $account = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::InstagramFacebook]);
    $post = Post::factory()->forAccount($account, ContentType::InstagramReel)->create([
        'user_id' => $user->id,
        'content' => 'Reel with music',
        'meta' => ['audio' => ['id' => '846373660299207', 'audio_volume' => 40]],
    ]);
    test()->actingAs($user);

    return $post;
}

test('a reel whose track was saved with only its id shows the track name and cover', function (): void {
    $post = seedUnsavedChangesReelWithBareTrack();

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitForState($page, '@instagram-music-selected-cover', "element.getAttribute('src')?.endsWith('#fresh')");

    $page->assertAttributeContains('@instagram-music-selected-cover', 'src', '#fresh')
        ->assertSeeIn('@instagram-music-selected', 'Summer Song')
        ->assertSeeIn('@instagram-music-selected', 'The Band')
        ->assertSeeIn('@instagram-preview-audio', 'Summer Song · The Band')
        ->assertNoJavaScriptErrors();
});

test('track details that arrive after the first click do not count as an unsaved change', function (): void {
    $post = seedUnsavedChangesReelWithBareTrack();

    $page = visit(route('app.posts.index', ['tab' => 'drafts']))->resize(1280, 900);
    waitFor($page, "@post-edit-{$post->id}");
    $page->script(<<<'JS'
        (() => {
            const open = XMLHttpRequest.prototype.open;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url, ...rest) {
                this.__url = String(url);
                return open.call(this, method, url, ...rest);
            };
            XMLHttpRequest.prototype.send = function (body) {
                if (/\/instagram\/accounts\/[^/]+\/audio\/\d+/.test(this.__url)) {
                    setTimeout(() => send.call(this, body), 1500);
                    return;
                }
                return send.call(this, body);
            };
        })()
    JS);
    $page->click("@post-edit-{$post->id}");
    waitFor($page, '@composer-editor-column');
    $page->script(<<<'JS'
        (() => {
            const target = document.querySelector('[data-testid="composer-editor-column"] [contenteditable="true"]') ?? document.querySelector('[data-testid="composer-editor-column"]');
            const options = { bubbles: true, cancelable: true, pointerType: 'mouse', button: 0 };
            target.dispatchEvent(new PointerEvent('pointerdown', options));
            target.dispatchEvent(new PointerEvent('pointerup', options));
        })()
    JS);
    $page->assertMissing('@instagram-music-selected-cover');
    waitForState($page, '@instagram-music-selected-cover', "element.getAttribute('src')?.endsWith('#fresh')");
    $page->assertAttributeContains('@instagram-music-selected-cover', 'src', '#fresh')
        ->click('@composer-close');
    waitForGoneOrShown($page, gone: '@post-composer-dialog', shown: '@unsaved-changes-dialog');

    $page->assertMissing('@unsaved-changes-dialog')
        ->assertMissing('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
});

test('after leaving an edited post through an app link the browser back button returns to the post once', function (): void {
    $post = seedUnsavedChangesReel();
    $page = openUnsavedChangesFromList($post);

    $page->click('@instagram-share-to-feed')
        ->script("document.querySelector('[data-testid=\"sidebar-logo\"]').click()");
    waitFor($page, '@unsaved-changes-discard');
    $page->click('@unsaved-changes-discard');
    waitForGone($page, '@post-composer-dialog');

    $page->back();
    waitFor($page, '@instagram-share-to-feed');
    $page->assertAttribute('@instagram-share-to-feed', 'aria-checked', 'true');

    $page->back();
    waitForGone($page, '@post-composer-dialog');

    $page->assertMissing('@post-composer-dialog')
        ->assertMissing('@unsaved-changes-dialog')
        ->assertPathIs(unsavedChangesListPath())
        ->assertNoJavaScriptErrors();
});

test('after keeping an edited post on back and then leaving through an app link the browser back button returns to the post once', function (): void {
    $post = seedUnsavedChangesReel();
    $page = openUnsavedChangesFromList($post);

    $page->click('@instagram-share-to-feed');
    waitForState($page, '@instagram-share-to-feed', "element.getAttribute('aria-checked') === 'false'");
    $page->back();
    waitFor($page, '@unsaved-changes-keep');
    $page->click('@unsaved-changes-keep');
    waitForGone($page, '@unsaved-changes-dialog');
    $page->script("document.querySelector('[data-testid=\"sidebar-logo\"]').click()");
    waitFor($page, '@unsaved-changes-discard');
    $page->click('@unsaved-changes-discard');
    waitForGone($page, '@post-composer-dialog');

    $page->back();
    waitFor($page, '@instagram-share-to-feed');
    $page->assertVisible('@post-composer-dialog')
        ->assertAttribute('@instagram-share-to-feed', 'aria-checked', 'true');

    $page->back();
    waitForGone($page, '@post-composer-dialog');

    $page->assertMissing('@post-composer-dialog')
        ->assertMissing('@unsaved-changes-dialog')
        ->assertPathIs(unsavedChangesListPath())
        ->assertNoJavaScriptErrors();
});

test('saving an edited post after keeping it on back leaves the list page restorable from history', function (): void {
    $post = seedUnsavedChangesReel();
    $page = openUnsavedChangesFromList($post);
    $listPath = unsavedChangesListPath();

    $page->click('@instagram-share-to-feed');
    waitForState($page, '@instagram-share-to-feed', "element.getAttribute('aria-checked') === 'false'");
    $page->back();
    waitFor($page, '@unsaved-changes-keep');
    $page->click('@unsaved-changes-keep');
    waitForGone($page, '@unsaved-changes-dialog');
    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');
    $listUrl = json_encode($page->script('location.href'));
    $page->script("document.querySelector('[data-testid=\"sidebar-logo\"]').click()");
    waitForCondition($page, "location.href !== {$listUrl}");

    $page->back();
    waitFor($page, "@post-edit-{$post->id}");

    $page->assertMissing('@unsaved-changes-dialog')
        ->assertPathIs($listPath);
    expect($page->script('window.history.state !== null'))->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

test('pressing escape on an edited post asks first', function (): void {
    $post = seedUnsavedChangesReel();

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-share-to-feed');
    $page->click('@instagram-share-to-feed')
        ->keys('@instagram-share-to-feed', 'Escape');
    waitFor($page, '@unsaved-changes-dialog');

    $page->assertVisible('@unsaved-changes-dialog')
        ->assertVisible('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
});

test('closing a new post with text never asks, since it is kept as an autosaved draft', function (): void {
    $post = seedUnsavedChangesReel();
    $account = $post->socialAccount;

    $page = visit(route('app.posts.index'))->resize(1280, 900);
    waitFor($page, '@posts-new-post');
    $page->click('@posts-new-post');
    waitFor($page, '@composer-add-account');
    $page->click('@composer-add-account')
        ->click("@composer-account-option-{$account->id}")
        ->fill("@composer-caption-{$account->id}", 'A new idea')
        ->click('@composer-close');
    waitForGone($page, '@post-composer-dialog');

    $page->assertMissing('@unsaved-changes-dialog')
        ->assertMissing('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
});

test('a discord channel missing from the list shows its stored name and keeps only its id on save', function (): void {
    Http::fake(['*' => Http::response([], 200)]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('member'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $account = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::Discord]);
    $post = Post::factory()->forAccount($account, ContentType::DiscordMessage)->create([
        'user_id' => $user->id,
        'content' => 'Release notes',
        'meta' => ['channel_id' => '999', 'channel_name' => 'announcements'],
    ]);
    $this->mock(DiscordClient::class, function (MockInterface $discord): void {
        $discord->shouldReceive('channels')->andReturn([['id' => '111', 'name' => 'general', 'type' => 0]]);
        $discord->shouldReceive('cachedChannels')->andReturnNull();
    });
    $this->actingAs($user);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitForText($page, '@channel-settings-rows [role="combobox"]:not([disabled])', 'announcements');

    expect($page->script("document.querySelector('[data-testid=\"channel-settings-rows\"] [role=\"combobox\"]').textContent.trim()"))->toBe('#announcements');
    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    $page->assertNoJavaScriptErrors();
    expect($post->fresh()->meta)->toHaveKey('channel_id', '999')
        ->not->toHaveKey('channel_name');
});

test('pressing back again while the unsaved changes question is open keeps the edit and still asks', function (): void {
    $post = seedUnsavedChangesReel();
    $page = openUnsavedChangesFromList($post);

    $page->click('@instagram-share-to-feed');
    waitForState($page, '@instagram-share-to-feed', "element.getAttribute('aria-checked') === 'false'");
    $page->back();
    waitFor($page, '@unsaved-changes-dialog');
    $page->back();
    $page->script('new Promise((resolve) => setTimeout(resolve, 500))');

    $page->assertVisible('@unsaved-changes-dialog')
        ->click('@unsaved-changes-keep');
    waitForGone($page, '@unsaved-changes-dialog');

    $page->assertVisible('@post-composer-dialog')
        ->assertAttribute('@instagram-share-to-feed', 'aria-checked', 'false')
        ->assertNoJavaScriptErrors();
});

test('discarding after back closes a post opened straight from a link, with no page to go back to', function (): void {
    $post = seedUnsavedChangesReel();

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-share-to-feed');
    $page->click('@instagram-share-to-feed');
    waitForState($page, '@instagram-share-to-feed', "element.getAttribute('aria-checked') === 'false'");
    $page->back();
    waitFor($page, '@unsaved-changes-discard');
    $page->click('@unsaved-changes-discard');
    waitForGone($page, '@post-composer-dialog');

    $page->assertVisible('@sidebar-logo')
        ->assertMissing('@post-composer-dialog')
        ->assertMissing('@unsaved-changes-dialog')
        ->assertPathIs(unsavedChangesListPath())
        ->assertNoJavaScriptErrors();
    expect($post->fresh()->meta)->toBe([]);
});

test('the command palette shortcut and the workspace switcher cannot leave an edited post without asking', function (): void {
    $post = seedUnsavedChangesReel();

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-share-to-feed');
    $page->click('@instagram-share-to-feed');
    $page->script("window.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', metaKey: true, bubbles: true, cancelable: true }))");
    $page->assertMissing('@command-palette')
        ->assertVisible('@post-composer-dialog');

    $switcherCovered = $page->script(<<<'JS'
        (() => {
            const menu = document.querySelector('[data-testid="sidebar-workspace-menu"]');
            const box = menu.getBoundingClientRect();

            return !menu.contains(document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2));
        })()
    JS);

    expect($switcherCovered)->toBeTrue();
    $page->assertMissing('@sidebar-workspaces-trigger')
        ->assertVisible('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
});

test('clicking outside an edited post asks first', function (): void {
    $post = seedUnsavedChangesReel();

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-share-to-feed');
    $page->click('@instagram-share-to-feed');
    $page->script(<<<'JS'
        (() => {
            const outside = document.elementFromPoint(5, 5);
            const options = { bubbles: true, cancelable: true, clientX: 5, clientY: 5, pointerType: 'mouse', button: 0 };
            outside.dispatchEvent(new PointerEvent('pointerdown', options));
            outside.dispatchEvent(new PointerEvent('pointerup', options));
            outside.dispatchEvent(new MouseEvent('click', options));
        })()
    JS);
    waitFor($page, '@unsaved-changes-dialog');

    $page->assertVisible('@unsaved-changes-dialog')
        ->assertVisible('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
});

test('the list behind an edited post keeps what a reload brought in after backs, leaving and coming back', function (): void {
    $post = seedUnsavedChangesReel();
    $page = openUnsavedChangesFromList($post);

    $page->click('@instagram-share-to-feed');
    waitForState($page, '@instagram-share-to-feed', "element.getAttribute('aria-checked') === 'false'");
    $arrived = Post::factory()->forAccount($post->socialAccount, ContentType::InstagramReel)->create([
        'user_id' => $post->user_id,
        'content' => 'Arrived while editing',
        'meta' => [],
    ]);
    $page->script("document.getElementById('app').__vue_app__.config.globalProperties.\$inertia.reload({ only: ['queue', 'posts', 'counts', 'hasData', 'channels'], reset: ['posts'] })");
    waitFor($page, "@post-edit-{$arrived->id}");

    foreach (range(1, 2) as $attempt) {
        $page->back();
        waitFor($page, '@unsaved-changes-keep');
        $page->click('@unsaved-changes-keep');
        waitForGone($page, '@unsaved-changes-dialog');
    }
    $page->script("document.querySelector('[data-testid=\"sidebar-logo\"]').click()");
    waitFor($page, '@unsaved-changes-discard');
    $page->click('@unsaved-changes-discard');
    waitForGone($page, '@post-composer-dialog');

    $page->back();
    waitFor($page, '@instagram-share-to-feed');

    expect($page->script("Boolean(document.querySelector('[data-testid=\"post-edit-{$arrived->id}\"]'))"))->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

test('jumping further back in history from an edited post leaves without asking or rewriting history', function (): void {
    $post = seedUnsavedChangesReel();
    $page = openUnsavedChangesFromList($post, route('app.settings.preferences'));

    $page->click('@instagram-share-to-feed');
    waitForState($page, '@instagram-share-to-feed', "element.getAttribute('aria-checked') === 'false'");
    $length = $page->script('window.history.length');
    $page->script('window.history.go(-2)');
    waitForGone($page, '@post-composer-dialog');
    $page->script('new Promise((resolve) => setTimeout(resolve, 800))');

    $page->assertMissing('@post-composer-dialog')
        ->assertMissing('@unsaved-changes-dialog')
        ->assertPathIs(unsavedChangesListPath());
    expect($page->script('window.history.length'))->toBe($length)
        ->and($page->script('window.history.state !== null'))->toBeTrue();

    $page->back();
    waitForPath($page, parse_url(route('app.settings.preferences'), PHP_URL_PATH));

    $page->assertPathIs((string) parse_url(route('app.settings.preferences'), PHP_URL_PATH))
        ->assertNoJavaScriptErrors();
});

test('a save that fails validation keeps the edited post open and still asks before closing, then saves once fixed', function (): void {
    $post = seedUnsavedChangesReel();
    $page = openUnsavedChangesFromList($post);

    $page->type('@instagram-collaborator-input', 'bad-name!')
        ->click('@instagram-collaborator-add');
    waitFor($page, '@instagram-collaborators-notice');
    $page->click('@instagram-collaborators-notice-dismiss');
    waitForGone($page, '@instagram-collaborators-notice');
    $page->click('@composer-save-draft');
    waitForText($page, 'body', __('posts.form.instagram.collaborators.invalid'));

    $page->assertSee(__('posts.form.instagram.collaborators.invalid'))
        ->assertVisible('@post-composer-dialog')
        ->click('@composer-close');
    waitFor($page, '@unsaved-changes-keep');
    $page->click('@unsaved-changes-keep');
    waitForGone($page, '@unsaved-changes-dialog');

    $page->click('@instagram-collaborator-remove-bad-name!')
        ->type('@instagram-collaborator-input', 'alice')
        ->click('@instagram-collaborator-add');
    waitFor($page, '@instagram-collaborator-alice');
    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');
    $page->back();
    $page->script('new Promise((resolve) => setTimeout(resolve, 800))');

    $page->assertMissing('@post-composer-dialog')
        ->assertMissing('@unsaved-changes-dialog')
        ->assertNoJavaScriptErrors();
    expect(data_get($post->fresh()->meta, 'collaborators'))->toBe(['alice']);
});

test('undoing the edit after keeping it on back closes without asking and back leaves the post', function (): void {
    $post = seedUnsavedChangesReel();
    $post->update(['meta' => ['share_to_feed' => true]]);
    $page = openUnsavedChangesFromList($post, route('app.settings.preferences'));

    $page->click('@instagram-share-to-feed');
    waitForState($page, '@instagram-share-to-feed', "element.getAttribute('aria-checked') === 'false'");
    $page->back();
    waitFor($page, '@unsaved-changes-keep');
    $page->click('@unsaved-changes-keep');
    waitForGone($page, '@unsaved-changes-dialog');
    $page->click('@instagram-share-to-feed');
    waitForState($page, '@instagram-share-to-feed', "element.getAttribute('aria-checked') === 'true'");
    $page->script('new Promise((resolve) => setTimeout(resolve, 500))');

    $page->click('@composer-close');
    waitForGone($page, '@post-composer-dialog');
    waitForCondition($page, "!location.search.includes('edit=')");
    $page->assertMissing('@unsaved-changes-dialog')
        ->assertPathIs(unsavedChangesListPath());

    $page->back();
    waitForPath($page, parse_url(route('app.settings.preferences'), PHP_URL_PATH));

    $page->assertPathIs((string) parse_url(route('app.settings.preferences'), PHP_URL_PATH))
        ->assertNoJavaScriptErrors();
    expect($post->fresh()->meta)->toBe(['share_to_feed' => true]);
});

test('saving an edited post that was published meanwhile closes it and back does not reopen it', function (): void {
    $post = seedUnsavedChangesReel();
    $page = openUnsavedChangesFromList($post, route('app.settings.preferences'));

    $page->click('@instagram-share-to-feed');
    waitForState($page, '@instagram-share-to-feed', "element.getAttribute('aria-checked') === 'false'");
    $post->forceFill(['status' => PostStatus::Published, 'published_at' => now()])->save();
    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');
    waitForCondition($page, "location.search === '?tab=drafts'");
    $page->back();
    waitForPath($page, parse_url(route('app.settings.preferences'), PHP_URL_PATH));

    $page->assertMissing('@post-composer-dialog')
        ->assertMissing('@unsaved-changes-dialog')
        ->assertPathIs((string) parse_url(route('app.settings.preferences'), PHP_URL_PATH))
        ->assertNoJavaScriptErrors();
    expect($post->fresh()->meta)->toBe([]);
});

test('a tiktok post clicked before its creator settings load asks nothing on close', function (): void {
    Http::fake([
        config('trypost.platforms.tiktok.api').'/post/publish/creator_info/query/' => Http::response(['data' => [
            'creator_nickname' => 'Tik',
            'creator_username' => 'tiktoker',
            'privacy_level_options' => ['PUBLIC_TO_EVERYONE', 'SELF_ONLY'],
            'comment_disabled' => true,
            'duet_disabled' => true,
            'stitch_disabled' => true,
            'max_video_post_duration_sec' => 600,
        ]]),
        '*' => Http::response([], 200),
    ]);
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('member'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $account = SocialAccount::factory()->create([
        'workspace_id' => $workspace->id,
        'platform' => Platform::TikTok,
        'access_token' => 'channel-token',
        'token_expires_at' => now()->addDays(20),
    ]);
    $post = Post::factory()->forAccount($account, ContentType::TikTokVideo)->create([
        'user_id' => $user->id,
        'content' => 'Untouched post',
        'meta' => ['allow_comments' => true, 'allow_duet' => true, 'allow_stitch' => true],
    ]);
    $this->actingAs($user);

    $page = visit(route('app.posts.index', ['tab' => 'drafts']))->resize(1280, 900);
    waitFor($page, "@post-edit-{$post->id}");
    $page->script(<<<'JS'
        (() => {
            const open = XMLHttpRequest.prototype.open;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url, ...rest) {
                this.__url = String(url);
                return open.call(this, method, url, ...rest);
            };
            XMLHttpRequest.prototype.send = function (body) {
                if (this.__url.includes('/posts/composer/accounts/')) {
                    setTimeout(() => send.call(this, body), 1500);
                    return;
                }
                return send.call(this, body);
            };
        })()
    JS);
    $page->click("@post-edit-{$post->id}");
    waitFor($page, '@composer-editor-column');
    $page->script(<<<'JS'
        (() => {
            const target = document.querySelector('[data-testid="composer-editor-column"] [contenteditable="true"]') ?? document.querySelector('[data-testid="composer-editor-column"]');
            const options = { bubbles: true, cancelable: true, pointerType: 'mouse', button: 0 };
            target.dispatchEvent(new PointerEvent('pointerdown', options));
            target.dispatchEvent(new PointerEvent('pointerup', options));
        })()
    JS);
    expect($page->script("document.querySelector('[data-testid=\"tiktok-allow-comments\"]')?.disabled === true"))->toBeFalse();
    waitForState($page, '@tiktok-allow-comments', 'element.disabled === true');
    $page->click('@composer-close');
    waitForGoneOrShown($page, gone: '@post-composer-dialog', shown: '@unsaved-changes-dialog');

    $page->assertMissing('@unsaved-changes-dialog')
        ->assertMissing('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
});

test('closing an edited post while a file is still uploading asks first', function (): void {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('member'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $account = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::LinkedIn]);
    $post = Post::factory()->forAccount($account, ContentType::LinkedInPost)->create([
        'user_id' => $user->id,
        'content' => 'Uploading',
        'meta' => [],
    ]);
    $this->actingAs($user);

    $page = openUnsavedChangesFromList($post, null, "composer-{$account->id}-dropzone");
    $page->script(<<<'JS'
        (() => {
            const open = XMLHttpRequest.prototype.open;
            const send = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (method, url, ...rest) {
                this.__url = String(url);
                return open.call(this, method, url, ...rest);
            };
            XMLHttpRequest.prototype.send = function (body) {
                if (this.__url.includes('/media/chunked')) {
                    return;
                }
                return send.call(this, body);
            };
        })()
    JS);
    $png = base64_encode((string) file_get_contents(base_path('tests/fixtures/crop-quadrants.png')));
    $page->script(<<<JS
        (() => {
            const bytes = Uint8Array.from(atob('{$png}'), (character) => character.charCodeAt(0));
            const input = document.querySelector('[data-testid="composer-{$account->id}-file-input"]');
            const transfer = new DataTransfer();
            transfer.items.add(new File([bytes], 'uploading.png', { type: 'image/png' }));
            input.files = transfer.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        })()
    JS);
    waitFor($page, "@composer-{$account->id}-upload-item");
    $page->click('@composer-close');
    waitFor($page, '@unsaved-changes-dialog');

    $page->assertVisible('@unsaved-changes-dialog')
        ->click('@unsaved-changes-discard');
    waitForGone($page, '@post-composer-dialog');

    $page->assertMissing('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
});

test('manage posting times in the schedule menu of an edited post asks first instead of the browser prompt', function (): void {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $account = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::LinkedIn]);
    $post = Post::factory()->forAccount($account, ContentType::LinkedInPost)->create([
        'user_id' => $user->id,
        'content' => 'Queue me',
        'meta' => [],
    ]);
    $this->actingAs($user);

    $page = openUnsavedChangesFromList($post, null, "composer-caption-{$account->id}");
    $page->click("@composer-caption-{$account->id}")
        ->type("@composer-caption-{$account->id}", ' later')
        ->click('@composer-schedule-trigger');
    waitFor($page, '@composer-queue-manage-slots');
    $page->click('@composer-queue-manage-slots');
    waitFor($page, '@unsaved-changes-dialog');

    $page->assertVisible('@unsaved-changes-dialog')
        ->assertVisible('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
});

test('closing the composer of a post duplicated from the board stays on the board, and one back reaches the page before', function (): void {
    $post = seedUnsavedChangesReel();
    $post->update(['status' => PostStatus::Draft]);
    subscribeAccount($post->user->account);

    $page = visit(route('app.settings.preferences'))->navigate(route('app.posts.board'));
    waitFor($page, "@board-card-menu-{$post->id}");
    $page->click("@board-card-menu-{$post->id}");
    waitForOpen($page, "@post-card-menu-content-board-{$post->id}");
    $page->click("@post-duplicate-board-{$post->id}");
    waitFor($page, '@post-composer-dialog');

    $page->click('@composer-close');
    waitForPath($page, (string) parse_url(route('app.posts.board'), PHP_URL_PATH));

    $page->assertPathIs((string) parse_url(route('app.posts.board'), PHP_URL_PATH))
        ->assertMissing('@post-composer-dialog')
        ->assertMissing('@unsaved-changes-dialog');

    expect(Post::query()->count())->toBe(1);

    $page->back();
    waitForPath($page, (string) parse_url(route('app.settings.preferences'), PHP_URL_PATH));

    $page->assertPathIs((string) parse_url(route('app.settings.preferences'), PHP_URL_PATH))
        ->assertNoJavaScriptErrors();
});

test('closing a duplicated post after editing it asks before throwing the edit away', function (): void {
    $post = seedUnsavedChangesReel();
    $post->update(['status' => PostStatus::Draft]);
    subscribeAccount($post->user->account);

    $page = visit(route('app.posts.board'));
    waitFor($page, "@board-card-menu-{$post->id}");
    $page->click("@board-card-menu-{$post->id}");
    waitForOpen($page, "@post-card-menu-content-board-{$post->id}");
    $page->click("@post-duplicate-board-{$post->id}");
    waitForOpen($page, '@post-composer-dialog');

    $page->click("@composer-caption-{$post->social_account_id}")
        ->type("@composer-caption-{$post->social_account_id}", ' edited copy');
    $page->click('@composer-close');
    waitFor($page, '@unsaved-changes-dialog');

    $page->assertVisible('@unsaved-changes-dialog')
        ->assertVisible('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
    expect(Post::query()->count())->toBe(1);
});

test('closing a shared link post after editing it asks before throwing the edit away', function (): void {
    $post = seedUnsavedChangesReel();
    $post->forceFill(['status' => PostStatus::Published, 'platform_url' => 'https://www.instagram.com/p/SHARE/', 'published_at' => now()->subHour()])->save();
    subscribeAccount($post->user->account);

    $page = visit(route('app.posts.index', ['tab' => 'sent']));
    waitFor($page, "@post-card-menu-{$post->id}");
    $page->click("@post-card-menu-{$post->id}");
    waitFor($page, "@post-share-link-{$post->id}");
    $page->click("@post-share-link-{$post->id}");
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, "@composer-caption-{$post->social_account_id}");

    $page->click("@composer-caption-{$post->social_account_id}")
        ->type("@composer-caption-{$post->social_account_id}", ' my take');
    $page->click('@composer-close');
    waitFor($page, '@unsaved-changes-dialog');

    $page->assertVisible('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
});

test('saving an edited duplicate stays on the board, and one back reaches the page before', function (): void {
    $post = seedUnsavedChangesReel();
    $post->update(['status' => PostStatus::Draft]);
    subscribeAccount($post->user->account);

    $page = visit(route('app.settings.preferences'))->navigate(route('app.posts.board'));
    waitFor($page, "@board-card-menu-{$post->id}");
    $page->click("@board-card-menu-{$post->id}");
    waitForOpen($page, "@post-card-menu-content-board-{$post->id}");
    $page->click("@post-duplicate-board-{$post->id}");
    waitForOpen($page, '@post-composer-dialog');

    $page->click("@composer-caption-{$post->social_account_id}")
        ->type("@composer-caption-{$post->social_account_id}", ' edited copy');
    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    expect(Post::query()->count())->toBe(2);
    $page->assertPathIs((string) parse_url(route('app.posts.board'), PHP_URL_PATH))
        ->assertMissing('@unsaved-changes-dialog');

    $page->back();
    waitForPath($page, (string) parse_url(route('app.settings.preferences'), PHP_URL_PATH));

    $page->assertPathIs((string) parse_url(route('app.settings.preferences'), PHP_URL_PATH))
        ->assertNoJavaScriptErrors();
});

test('the back button on an edited duplicate asks before leaving the board', function (): void {
    $post = seedUnsavedChangesReel();
    $post->update(['status' => PostStatus::Draft]);
    subscribeAccount($post->user->account);

    $page = visit(route('app.settings.preferences'))->navigate(route('app.posts.board'));
    waitFor($page, "@board-card-menu-{$post->id}");
    $page->click("@board-card-menu-{$post->id}");
    waitForOpen($page, "@post-card-menu-content-board-{$post->id}");
    $page->click("@post-duplicate-board-{$post->id}");
    waitForOpen($page, '@post-composer-dialog');

    $page->click("@composer-caption-{$post->social_account_id}")
        ->type("@composer-caption-{$post->social_account_id}", ' edited copy');
    $page->back();
    waitFor($page, '@unsaved-changes-dialog');

    $page->assertPathIs((string) parse_url(route('app.posts.board'), PHP_URL_PATH))
        ->assertVisible('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
});

/** The reel's draft turned into a feed post with one image, whose alt text the media editor changes. */
function seedUnsavedChangesFeedImage(): Post
{
    $post = seedUnsavedChangesReel();
    $post->forceFill([
        'content_type' => ContentType::InstagramFeed,
        'media' => [[
            'id' => 'image-1', 'type' => 'image', 'path' => 'images/trypost/icon.png', 'url' => '/images/trypost/icon.png',
            'mime_type' => 'image/png', 'original_filename' => 'icon.png', 'meta' => ['width' => 512, 'height' => 512],
        ]],
    ])->save();

    return $post;
}

test('an edit applied in the media editor of an edited post asks before closing', function (): void {
    $post = seedUnsavedChangesFeedImage();

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, "@composer-{$post->social_account_id}-alt-0");
    $page->click("@composer-{$post->social_account_id}-alt-0");
    waitFor($page, '@media-editor-alt-text');
    $page->fill('@media-editor-alt-text', 'Four coloured squares');
    waitForState($page, '@media-editor-apply', 'element.disabled === false');
    $page->click('@media-editor-apply');
    waitForGone($page, '@media-editor');

    $page->click('@composer-close');
    waitFor($page, '@unsaved-changes-dialog');

    $page->assertVisible('@post-composer-dialog')->assertNoJavaScriptErrors();
});

test('opening the media editor of an edited post and cancelling it closes without asking', function (): void {
    $post = seedUnsavedChangesFeedImage();

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, "@composer-{$post->social_account_id}-alt-0");
    $page->click("@composer-{$post->social_account_id}-alt-0");
    waitFor($page, '@media-editor-alt-text');
    $page->click('@media-editor-cancel');
    waitForGone($page, '@media-editor');

    $page->click('@composer-close');
    waitForGone($page, '@post-composer-dialog');

    $page->assertMissing('@unsaved-changes-dialog')->assertNoJavaScriptErrors();
});

test('an edit undone in the media editor of an edited post closes without asking', function (): void {
    $post = seedUnsavedChangesFeedImage();
    $alt = "@composer-{$post->social_account_id}-alt-0";

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, $alt);
    $page->click($alt);
    waitFor($page, '@media-editor-alt-text');
    $page->fill('@media-editor-alt-text', 'Four coloured squares');
    waitForState($page, '@media-editor-apply', 'element.disabled === false');
    $page->click('@media-editor-apply');
    waitForGone($page, '@media-editor');

    $page->click($alt);
    waitForState($page, '@media-editor-alt-text', "element.value === 'Four coloured squares'");
    $page->fill('@media-editor-alt-text', '');
    waitForState($page, '@media-editor-apply', 'element.disabled === false');
    $page->click('@media-editor-apply');
    waitForGone($page, '@media-editor');

    $page->click('@composer-close');
    waitForGoneOrShown($page, gone: '@post-composer-dialog', shown: '@unsaved-changes-dialog');

    $page->assertMissing('@unsaved-changes-dialog')->assertNoJavaScriptErrors();
});
