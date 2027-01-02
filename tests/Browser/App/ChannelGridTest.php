<?php

declare(strict_types=1);

use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Enums\User\Locale;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonInterface;

const CHANNEL_GRID_PIXEL = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

function channelGridBrowserUser(): User
{
    $user = User::factory()->create(['timezone' => 'UTC', 'locale' => Locale::DEFAULT]);
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);

    return $user->fresh();
}

/**
 * @param  list<array<string, mixed>>  $media
 */
function channelGridBrowserPost(SocialAccount $account, CarbonInterface $publishedAt, ContentType $contentType, array $media): Post
{
    return Post::factory()->forAccount($account, $contentType)->published()->create([
        'published_at' => $publishedAt,
        'media' => $media,
    ]);
}

/**
 * @return array<string, mixed>
 */
function channelGridImage(): array
{
    return ['id' => (string) str()->uuid(), 'path' => 'media/pixel.png', 'url' => CHANNEL_GRID_PIXEL, 'type' => 'image', 'mime_type' => 'image/png'];
}

beforeEach(function (): void {
    $this->user = channelGridBrowserUser();
    $this->instagram = SocialAccount::factory()->create([
        'workspace_id' => $this->user->current_workspace_id,
        'platform' => Platform::Instagram,
    ]);
});

test('an instagram channel offers the grid view and the grid lays posts out in three columns', function (): void {
    $reel = channelGridBrowserPost($this->instagram, now()->subDays(10)->setTime(10, 0), ContentType::InstagramReel, [
        ['id' => (string) str()->uuid(), 'path' => 'media/reel.mp4', 'url' => 'https://cdn.test/reel.mp4', 'type' => 'video', 'mime_type' => 'video/mp4'],
    ]);
    $carousel = channelGridBrowserPost($this->instagram, now()->subDays(20)->setTime(10, 0), ContentType::InstagramFeed, [channelGridImage(), channelGridImage()]);
    $single = channelGridBrowserPost($this->instagram, now()->subDays(29)->setTime(10, 0), ContentType::InstagramFeed, [channelGridImage()]);
    $story = channelGridBrowserPost($this->instagram, now()->subDays(5)->setTime(10, 0), ContentType::InstagramStory, [channelGridImage()]);

    $this->actingAs($this->user);

    $page = visit(route('app.channels.publish', $this->instagram));
    waitFor($page, '@schedule-view-grid');

    $page->assertVisible('@schedule-view-grid')
        ->click('@schedule-view-grid');

    waitFor($page, '@channel-grid');

    $page->assertPathIs(route('app.channels.grid', $this->instagram, false))
        ->assertVisible("@grid-tile-{$reel->id}")
        ->assertVisible("@grid-tile-{$carousel->id}")
        ->assertVisible("@grid-tile-{$single->id}")
        ->assertMissing("@grid-tile-{$story->id}")
        ->assertVisible("@grid-tile-reel-{$reel->id}")
        ->assertVisible("@grid-tile-carousel-{$carousel->id}")
        ->assertMissing("@grid-tile-reel-{$single->id}")
        ->assertMissing("@grid-tile-carousel-{$single->id}");

    $columns = $page->script(<<<'JS'
        getComputedStyle(document.querySelector('[data-testid="channel-grid"]')).gridTemplateColumns.split(' ').length
    JS);
    expect($columns)->toBe(3);

    $tops = $page->script(<<<JS
        ['{$reel->id}', '{$carousel->id}', '{$single->id}']
            .map((id) => Math.round(document.querySelector(`[data-testid="grid-tile-\${id}"]`).getBoundingClientRect().top))
    JS);
    expect(array_unique($tops))->toHaveCount(1);

    $page->hover("@grid-tile-{$reel->id}");
    waitFor($page, "@grid-tile-tooltip-{$reel->id}");

    expect(trim((string) $page->script("document.querySelector('[data-testid=\"grid-tile-tooltip-{$reel->id}\"] [role=\"tooltip\"]').textContent")))
        ->toBe("This post was sent {$reel->published_at->format('F j, Y \\a\\t g:i A')}");

    $page->assertNoJavaScriptErrors();
});

test('the grid sits under the shared channel header, which stays put while the grid scrolls', function (): void {
    foreach (range(1, 9) as $day) {
        channelGridBrowserPost($this->instagram, now()->subDays($day)->setTime(10, 0), ContentType::InstagramFeed, [channelGridImage()]);
    }

    $this->actingAs($this->user);

    $page = visit(route('app.channels.grid', $this->instagram));
    waitFor($page, '@channel-grid');

    $page->assertVisible('@header-title')
        ->assertVisible('@channel-grid-divider')
        ->assertMissing('@posts-tabs')
        ->assertMissing('@publish-filters');

    $before = $page->script('Math.round(document.querySelector(\'[data-testid="header-title"]\').getBoundingClientRect().top)');
    $scrolled = $page->script(<<<'JS'
        (() => {
            const scroller = document.querySelector('[data-testid="channel-grid-scroll"]');
            scroller.scrollTop = 600;
            return scroller.scrollTop;
        })()
    JS);
    $after = $page->script('Math.round(document.querySelector(\'[data-testid="header-title"]\').getBoundingClientRect().top)');

    expect($scrolled)->toBeGreaterThan(0)
        ->and($after)->toBe($before);

    $page->hover('@schedule-view-grid');
    waitFor($page, '@schedule-view-grid-note');

    expect(trim((string) $page->script('document.querySelector(\'[data-testid="schedule-view-grid-note"] [role="tooltip"]\').textContent')))
        ->toBe('This is an approximation of your post grid. It may differ on other devices, and posts published directly on Instagram update when we sync them.');

    $page->assertNoJavaScriptErrors();
});

test('the grid keeps the schedule view switch and the new post button', function (): void {
    channelGridBrowserPost($this->instagram, now()->subDays(29)->setTime(10, 0), ContentType::InstagramFeed, [channelGridImage()]);

    $this->actingAs($this->user);

    $page = visit(route('app.channels.grid', $this->instagram));
    waitFor($page, '@schedule-view-grid');

    $page->assertAttribute('@schedule-view-grid', 'aria-current', 'page')
        ->assertAttributeMissing('@schedule-view-list', 'aria-current')
        ->assertVisible('@schedule-view-calendar')
        ->click('@posts-new-post');

    waitFor($page, '@post-composer-dialog');
    waitFor($page, "@composer-account-{$this->instagram->id}");

    $page->assertVisible('@post-composer-dialog')
        ->assertVisible("@composer-account-{$this->instagram->id}")
        ->assertPathIs(route('app.channels.grid', $this->instagram, false));

    $page = visit(route('app.channels.grid', $this->instagram));
    waitFor($page, '@schedule-view-list');
    $page->click('@schedule-view-list');
    waitFor($page, '@publish-page');

    $page->assertPathIs(route('app.channels.publish', $this->instagram, false))
        ->assertAttribute('@schedule-view-list', 'aria-current', 'page')
        ->assertNoJavaScriptErrors();
});

test('clicking a carousel tile opens its media in the lightbox', function (): void {
    $carousel = channelGridBrowserPost($this->instagram, now()->subDays(20)->setTime(10, 0), ContentType::InstagramFeed, [channelGridImage(), channelGridImage()]);

    $this->actingAs($this->user);

    $page = visit(route('app.channels.grid', $this->instagram));
    waitFor($page, "@grid-tile-{$carousel->id}");

    $page->click("@grid-tile-{$carousel->id}");
    waitFor($page, '@media-lightbox-counter');

    $page->assertVisible('@media-lightbox')
        ->assertVisible('@media-lightbox-image')
        ->assertSeeIn('@media-lightbox-counter', '1 / 2')
        ->click('@media-lightbox-next')
        ->assertSeeIn('@media-lightbox-counter', '2 / 2')
        ->assertNoJavaScriptErrors();
});

test('the grid tooltip shows the sent time in the user zone, not the browser zone', function (): void {
    $this->user->update(['timezone' => 'Asia/Tokyo']);
    $reel = channelGridBrowserPost($this->instagram, now()->subDays(10)->setTime(10, 0), ContentType::InstagramReel, [
        ['id' => (string) str()->uuid(), 'path' => 'media/reel.mp4', 'url' => 'https://cdn.test/reel.mp4', 'type' => 'video', 'mime_type' => 'video/mp4'],
    ]);
    $this->actingAs($this->user);

    $page = visit(route('app.channels.grid', $this->instagram));
    waitFor($page, "@grid-tile-{$reel->id}");
    $page->hover("@grid-tile-{$reel->id}");
    waitFor($page, "@grid-tile-tooltip-{$reel->id}");

    expect(trim((string) $page->script("document.querySelector('[data-testid=\"grid-tile-tooltip-{$reel->id}\"] [role=\"tooltip\"]').textContent")))
        ->toBe("This post was sent {$reel->published_at->setTimezone('Asia/Tokyo')->format('F j, Y \\a\\t g:i A')}");
    $page->assertNoJavaScriptErrors();
});

test('the grid links to the channel board', function (): void {
    $this->actingAs($this->user);

    $page = visit(route('app.channels.grid', $this->instagram))->resize(1280, 900);
    waitFor($page, '@schedule-view-board');

    $page->click('@schedule-view-board');

    waitForPath($page, route('app.channels.board', $this->instagram, absolute: false));
    waitFor($page, '@board-column-draft');

    $page->assertNoJavaScriptErrors();
});

test('a reel with an uploaded cover shows that cover on the grid, and one with a picked frame shows the frame', function (): void {
    $video = ['path' => 'media/reel.mp4', 'url' => 'https://cdn.test/reel.mp4', 'type' => 'video', 'mime_type' => 'video/mp4'];
    $covered = channelGridBrowserPost($this->instagram, now()->subDays(10)->setTime(10, 0), ContentType::InstagramReel, [
        [...$video, 'id' => (string) str()->uuid(), 'meta' => ['cover_source' => 'image', 'cover' => channelGridImage()]],
    ]);
    $framed = channelGridBrowserPost($this->instagram, now()->subDays(12)->setTime(10, 0), ContentType::InstagramReel, [
        [...$video, 'id' => (string) str()->uuid(), 'meta' => ['cover_offset_ms' => 2500]],
    ]);

    $this->actingAs($this->user);
    $page = visit(route('app.channels.grid', $this->instagram));

    waitForState($page, "@grid-tile-video-{$covered->id}", "element.tagName === 'IMG' && element.src.startsWith('data:image/png')");
    waitForState($page, "@grid-tile-video-{$framed->id}", "element.tagName === 'VIDEO' && element.src.endsWith('#t=2.5')");

    $page->assertNoJavaScriptErrors();
});
