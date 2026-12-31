<?php

declare(strict_types=1);

use App\Dto\MediaItem;
use App\Enums\Media\Type as MediaType;
use App\Enums\Post\Status;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Enums\User\TimeFormat;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Social\ContentSanitizer;
use Carbon\Carbon;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * @param  array<int, array<string, mixed>>  $media
 */
function seedChannelSettingsPost(Platform $platform, ContentType $contentType, array $media = []): Post
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('member'));
    $user->update(['current_workspace_id' => $workspace->id]);

    $account = SocialAccount::factory()->create([
        'workspace_id' => $workspace->id,
        'platform' => $platform,
        'username' => 'trypostit',
        'access_token' => 'channel-token',
        'token_expires_at' => now()->addDays(20),
    ]);

    $post = Post::factory()->forAccount($account, $contentType)->create([
        'user_id' => $user->id,
        'content' => 'Channel settings',
        'media' => $media,
    ]);

    test()->actingAs($user);

    return $post;
}

/**
 * @return array<string, mixed>
 */
function facebookLabelMedia(MediaType $type): array
{
    $extension = Arr::first($type->extensions());

    return [
        'id' => (string) Str::uuid(),
        'path' => "media/label.{$extension}",
        'url' => "https://example.com/media/label.{$extension}",
        'type' => $type->value,
        'mime_type' => Arr::first($type->allowedMimeTypes()),
        'original_filename' => "label.{$extension}",
        'meta' => ['width' => 1080, 'height' => 1920, 'duration' => 10],
    ];
}

function channelSettingsEventDay(int $daysAfterStart): string
{
    return now()->addYear()->startOfDay()->addDays($daysAfterStart)->toDateString();
}

function fakeChannelSettingsApis(): void
{
    $boards = [
        ['id' => 'board_1', 'name' => 'Disney', 'media' => ['image_cover_url' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==']],
        ['id' => 'board_2', 'name' => 'Social'],
    ];
    $listCalls = 0;

    Http::fake([
        config('trypost.platforms.pinterest.api').'/boards*' => function (Request $request) use (&$listCalls, $boards) {
            if ($request->method() === 'POST') {
                return Http::response(['id' => 'board_new', 'name' => data_get($request->data(), 'name')], 201);
            }

            $listCalls++;

            return Http::response([
                'items' => $listCalls === 1 ? $boards : [...$boards, ['id' => 'board_3', 'name' => 'Universal']],
            ]);
        },
        '*' => Http::response([], 200),
    ]);
}

test('every network with settings renders them as label and control rows under the editor', function (Platform $platform, ContentType $contentType, array $media) {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost($platform, $contentType, $media);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@channel-settings-rows');

    $layout = $page->script(<<<'JS'
        (() => {
            const card = document.querySelector('[data-testid=composer-customization]');
            const section = card.querySelector('[data-testid=channel-settings-rows]');
            const row = section.querySelector('[data-testid=channel-settings-row]');
            const label = row.firstElementChild;
            const caption = card.querySelector('textarea');
            return {
                insideCard: card.contains(section),
                belowEditor: !!(caption.compareDocumentPosition(section) & Node.DOCUMENT_POSITION_FOLLOWING),
                columns: getComputedStyle(row).gridTemplateColumns.split(' ')[0],
                labelSize: getComputedStyle(label).fontSize,
                labelWeight: getComputedStyle(label).fontWeight,
                divider: getComputedStyle(section).borderTopWidth,
                noOverflow: document.documentElement.scrollWidth <= window.innerWidth,
                inDispatcher: !!card.querySelector('[data-testid=composer-network-settings] [data-testid=channel-settings-rows]'),
            };
        })();
    JS);

    expect($layout)->toEqual([
        'insideCard' => true,
        'belowEditor' => true,
        'columns' => '130px',
        'labelSize' => '13px',
        'labelWeight' => '500',
        'divider' => '1px',
        'noOverflow' => true,
        'inDispatcher' => true,
    ]);
    $page->assertMissing('@facebook-settings-toggle')
        ->assertMissing('@tiktok-settings-toggle')
        ->assertNoJavaScriptErrors();
})->with([
    'tiktok' => [Platform::TikTok, ContentType::TikTokVideo, []],
    'pinterest' => [Platform::Pinterest, ContentType::PinterestPin, []],
    'youtube' => [Platform::YouTube, ContentType::YouTubeShort, []],
    'google business' => [Platform::GoogleBusiness, ContentType::GoogleBusinessPost, []],
    'discord' => [Platform::Discord, ContentType::DiscordMessage, []],
    'linkedin document' => [Platform::LinkedIn, ContentType::LinkedInPost, [[
        'id' => 'd1',
        'type' => 'document',
        'mime_type' => 'application/pdf',
        'path' => 'uploads/deck.pdf',
        'url' => 'https://cdn.test/deck.pdf',
        'size' => 1024,
        'original_filename' => 'deck.pdf',
    ]]],
]);

test('the instagram channel card picks its content type from a radio row above the editor', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramFeed);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, "@composer-type-{$id}-instagram_feed");

    $page->assertAttribute("@composer-type-{$id}-instagram_feed", 'aria-checked', 'true')
        ->assertAttribute("@composer-type-{$id}-instagram_reel", 'aria-checked', 'false')
        ->assertPresent("@composer-type-{$id}-instagram_story")
        ->assertMissing('@instagram-settings-toggle');

    expect($page->script(<<<JS
        (() => {
            const radios = document.querySelector('[data-testid="composer-type-{$id}"]');
            const caption = document.querySelector('[data-testid="composer-caption-{$id}"]');
            return !!(radios.compareDocumentPosition(caption) & Node.DOCUMENT_POSITION_FOLLOWING);
        })();
    JS))->toBeTrue();

    $page->click("@composer-type-{$id}-instagram_reel");
    waitForState($page, "@composer-type-{$id}-instagram_reel", "element.getAttribute('aria-checked') === 'true'");
    $page->assertAttribute("@composer-type-{$id}-instagram_reel", 'aria-checked', 'true')
        ->assertNoJavaScriptErrors();

    $page->click('@composer-save-draft')->assertMissing('@post-composer-dialog');
    expect($post->fresh()->content_type)->toBe(ContentType::InstagramReel);
});

test('a pinterest pin takes its type from the media', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Pinterest, ContentType::PinterestPin);
    $id = $post->social_account_id;
    $images = Media::factory()->count(2)->temporaryUpload($post->workspace)->create(['mime_type' => 'image/png']);
    $post->update(['media' => $images->map(fn (Media $media): array => MediaItem::fromMedia($media)->toArray())->all()]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@pinterest-board-trigger');

    $page->assertMissing("@composer-type-{$id}")
        ->assertNoJavaScriptErrors()
        ->click('@composer-save-draft')
        ->assertMissing('@post-composer-dialog');

    expect($post->fresh()->content_type)->toBe(ContentType::PinterestCarousel);
});

test('the pinterest board picker searches, refreshes and creates boards', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Pinterest, ContentType::PinterestPin);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@pinterest-board-trigger');

    $page->click('@pinterest-board-trigger');
    waitFor($page, '@pinterest-board-option-board_1');
    $page->assertSeeIn('@pinterest-board-picker', '@trypostit')
        ->assertVisible('@pinterest-board-option-board_2');
    expect($page->script("!!document.querySelector('[data-testid=\"pinterest-board-option-board_1\"] img')"))->toBeTrue();

    $page->fill('@pinterest-board-search', 'DÍS');
    waitForGone($page, '@pinterest-board-option-board_2');
    $page->assertMissing('@pinterest-board-option-board_2')
        ->assertVisible('@pinterest-board-option-board_1')
        ->fill('@pinterest-board-search', '');

    $page->click('@pinterest-boards-refresh');
    waitFor($page, '@pinterest-board-option-board_3');
    $page->assertSeeIn('@pinterest-board-option-board_3', 'Universal');

    $page->fill('@pinterest-board-new-name', 'Recipes')
        ->click('@pinterest-board-create');
    waitFor($page, '@pinterest-board-selected');
    $page->assertSeeIn('@pinterest-board-selected', 'Recipes')
        ->assertMissing('@pinterest-board-picker')
        ->assertNoJavaScriptErrors();

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === config('trypost.platforms.pinterest.api').'/boards'
        && $request->data() === ['name' => 'Recipes']);

    $page->click('@pinterest-board-trigger');
    waitFor($page, '@pinterest-board-new-name');
    expect($page->script("document.querySelector('[data-testid=\"pinterest-board-new-name\"]').value"))->toBe('');

    $page->click('@pinterest-boards-refresh');
    waitForGone($page, '@pinterest-board-option-board_new');
    $page->assertMissing('@pinterest-board-option-board_new')
        ->assertVisible('@pinterest-board-option-board_3');
    $page->click('@pinterest-board-option-board_3');
    waitForGone($page, '@pinterest-board-picker');

    $page->click('@composer-save-draft')->assertMissing('@post-composer-dialog');
    expect(data_get($post->fresh()->meta, 'board_id'))->toBe('board_3');
});

test('the google business card picks its type in the header and lists the fields in the reference order', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::GoogleBusiness, ContentType::GoogleBusinessPost);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@google-business-topic-STANDARD');
    $fields = <<<'JS'
        [...document.querySelectorAll('[data-testid="composer-customization"] [data-testid^="google-business-"]')]
            .map((node) => node.dataset.testid)
            .filter((testId) => ['google-business-title', 'google-business-add-time', 'google-business-start', 'google-business-end',
                'google-business-add-details', 'google-business-coupon', 'google-business-redeem', 'google-business-terms',
                'google-business-cta', 'google-business-cta-url'].includes(testId))
    JS;

    expect($page->script("!!document.querySelector('[data-testid=\"composer-customization\"] [data-testid$=\"-header\"] [data-testid=\"google-business-topic\"]')"))->toBeTrue()
        ->and($page->script("!!document.querySelector('[data-testid=\"composer-customization\"] [data-testid$=\"-header\"] [data-testid=\"google-business-topic-help\"]')"))->toBeTrue()
        ->and($page->script($fields))->toBe(['google-business-cta']);

    $page->click('@google-business-topic-OFFER');
    waitFor($page, '@google-business-add-details');
    expect($page->script($fields))->toBe(['google-business-title', 'google-business-start', 'google-business-end', 'google-business-add-details'])
        ->and($page->script("document.querySelector('[data-testid=\"google-business-add-details\"]').getAttribute('aria-checked')"))->toBe('false');

    $page->click('@google-business-topic-STANDARD');
    waitFor($page, '@google-business-cta');
    $page->click('@google-business-cta');
    waitFor($page, '@google-business-cta-option-BOOK');
    $page->click('@google-business-cta-option-BOOK');
    waitFor($page, '@google-business-cta-url');
    $page->fill('@google-business-cta-url', 'https://trypost.it/book')
        ->click('@google-business-topic-OFFER');
    waitFor($page, '@google-business-redeem');

    expect($page->script($fields))->toBe(['google-business-title', 'google-business-start', 'google-business-end',
        'google-business-add-details', 'google-business-coupon', 'google-business-redeem', 'google-business-terms']);
    $page->assertValue('@google-business-redeem', 'https://trypost.it/book')
        ->click('@google-business-add-details');
    waitForGone($page, '@google-business-coupon');
    $page->assertMissing('@google-business-redeem');

    $page->click('@google-business-topic-EVENT');
    waitFor($page, '@google-business-add-time');
    expect($page->script($fields))->toBe(['google-business-title', 'google-business-add-time', 'google-business-start',
        'google-business-end', 'google-business-cta']);

    $page->fill('@google-business-title', 'Launch night')
        ->assertNoJavaScriptErrors()
        ->click('@composer-save-draft')
        ->assertMissing('@post-composer-dialog');

    $meta = $post->fresh()->meta;
    expect(data_get($meta, 'topic_type'))->toBe('EVENT')
        ->and(data_get($meta, 'event.title'))->toBe('Launch night')
        ->and(data_get($meta, 'event.start_date'))->not->toBeNull()
        ->and(data_get($meta, 'event.end_date'))->toBe(Carbon::parse(data_get($meta, 'event.start_date'))->addDays(7)->format('Y-m-d'))
        ->and(data_get($meta, 'event.start_time'))->toBeNull()
        ->and(data_get($meta, 'offer'))->toBeNull()
        ->and(data_get($meta, 'call_to_action'))->toBeNull();
});

test('the google business panel shows a server validation error under its field', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::GoogleBusiness, ContentType::GoogleBusinessPost);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@google-business-cta');
    $page->click('@google-business-cta');
    waitFor($page, '@google-business-cta-option-BOOK');
    $page->click('@google-business-cta-option-BOOK');
    waitFor($page, '@google-business-cta-url');
    $page->fill('@google-business-cta-url', 'not a link')
        ->click('@composer-save-draft');
    waitForState($page, '@google-business-cta-url', "element.getAttribute('aria-invalid') === 'true'");

    expect($page->script("document.querySelector('[data-testid=\"google-business-cta-url\"]').getAttribute('aria-invalid')"))->toBe('true')
        ->and($page->script("document.querySelector('[data-testid=\"google-business-cta-url\"]').closest('[data-testid=\"channel-settings-row\"]').textContent"))
        ->toContain(__('validation.url', ['attribute' => __('posts.form.google_business.cta_url')]));
    $page->assertVisible('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
    expect(data_get($post->fresh()->meta, 'call_to_action'))->toBeNull();
});

test('the google business event shows start and end time fields beside the dates when add time is on', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::GoogleBusiness, ContentType::GoogleBusinessPost);
    $post->update(['meta' => ['topic_type' => 'EVENT', 'event' => ['title' => 'Launch night', 'start_date' => channelSettingsEventDay(0), 'end_date' => channelSettingsEventDay(2)]]]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@google-business-add-time');
    $page->assertMissing('@google-business-start-time')
        ->assertMissing('@google-business-end-time')
        ->click('@google-business-add-time');
    waitFor($page, '@google-business-start-time');

    $layout = $page->script(<<<'JS'
        (() => {
            const box = (id) => document.querySelector(`[data-testid="${id}"]`).getBoundingClientRect();
            const [start, startTime, end, endTime] = ['google-business-start', 'google-business-start-time', 'google-business-end', 'google-business-end-time'].map(box);
            return {
                startRow: Math.abs(start.top + start.height / 2 - (startTime.top + startTime.height / 2)) < 4 && startTime.left > start.right,
                endRow: Math.abs(end.top + end.height / 2 - (endTime.top + endTime.height / 2)) < 4 && endTime.left > end.right,
                empty: [document.querySelector('[data-testid="google-business-start-time"]').value, document.querySelector('[data-testid="google-business-end-time"]').value],
            };
        })();
    JS);
    expect($layout)->toEqual(['startRow' => true, 'endRow' => true, 'empty' => ['', '']]);

    $page->fill('@google-business-start-time', '18:30')
        ->fill('@google-business-end-time', '21:00')
        ->assertVisible('@google-business-event-timezone-hint')
        ->assertNoJavaScriptErrors()
        ->click('@composer-save-draft')
        ->assertMissing('@post-composer-dialog');

    expect(data_get($post->fresh()->meta, 'event'))->toEqual([
        'title' => 'Launch night',
        'start_date' => channelSettingsEventDay(0),
        'end_date' => channelSettingsEventDay(2),
        'start_time' => '18:30',
        'end_time' => '21:00',
    ]);
});

test('the youtube card saves its fields in the reference order with the AI label last', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::YouTube, ContentType::YouTubeShort);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@youtube-title');

    $order = ['youtube-title', 'youtube-tags', 'youtube-language', 'youtube-category', 'youtube-privacy', 'youtube-license',
        'youtube-notify-subscribers', 'youtube-embeddable', 'youtube-made-for-kids', 'youtube-ai-generated'];
    $orderJson = json_encode($order);
    expect($page->script(<<<JS
        [...document.querySelectorAll('[data-testid="composer-customization"] [data-testid^="youtube-"]')]
            .map((node) => node.dataset.testid)
            .filter((testId) => {$orderJson}.includes(testId))
    JS))->toBe($order)
        ->and($page->script(<<<'JS'
            (() => {
                const sections = document.querySelectorAll('[data-testid="composer-customization"] [data-testid="channel-settings-rows"]');
                return !!sections[sections.length - 1].querySelector('[data-testid="youtube-ai-generated"]');
            })()
        JS))->toBeTrue();

    $page->assertMissing('@youtube-description-0')
        ->assertValue('@youtube-title', 'Channel settings')
        ->keys('@youtube-tags', ['A', 'I', 'Space', 'a', 'g', 'e', 'n', 't', 's', 'Enter', 'M', 'C', 'P'])
        ->assertValue('@youtube-tags', "AI agents\nMCP")
        ->assertSeeIn('@youtube-tags-count', '15 / 500')
        ->keys('@youtube-tags', ['Home', 'ArrowLeft', ...array_fill(0, 6, 'Backspace'), 't', 'o', 'o', 'l', 's'])
        ->assertValue('@youtube-tags', "AI tools\nMCP")
        ->assertSeeIn('@youtube-tags-count', '14 / 500')
        ->click('@youtube-language');
    waitFor($page, '@youtube-language-en');
    $page->click('@youtube-language-en');
    waitForGone($page, '[role="listbox"]');
    $page->assertValue('@youtube-title', 'Channel settings')
        ->fill('@youtube-title', 'Explicit title')
        ->click('@youtube-category');
    waitFor($page, '@youtube-category-27');
    $page->click('@youtube-category-27');
    waitForGone($page, '[role="listbox"]');
    $page->click('@youtube-privacy');
    waitFor($page, '@youtube-privacy-unlisted');
    $page->click('@youtube-privacy-unlisted');
    waitForGone($page, '[role="listbox"]');
    $page->click('@youtube-license');
    waitFor($page, '@youtube-license-creativeCommon');
    $page->click('@youtube-license-creativeCommon');
    waitForGone($page, '[role="listbox"]');
    $page->click('@youtube-notify-subscribers')
        ->click('@youtube-made-for-kids')
        ->click('@youtube-ai-generated')
        ->assertDontSeeIn('@youtube-preview', 'Explicit title')
        ->assertNoJavaScriptErrors();

    $page->click('@composer-save-draft')->assertMissing('@post-composer-dialog');

    expect($post->fresh()->meta)->toEqual([
        'title' => 'Explicit title',
        'tags' => ['AI tools', 'MCP'],
        'default_language' => 'en',
        'category_id' => '27',
        'privacy_status' => 'unlisted',
        'license' => 'creativeCommon',
        'notify_subscribers' => false,
        'made_for_kids' => true,
        'is_ai_generated' => true,
    ]);
});

test('a reopened YouTube draft counts, edits and clears tags and the text language on mobile', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::YouTube, ContentType::YouTubeShort);
    $post->update(['meta' => ['tags' => ['AI agents', 'MCP'], 'default_language' => 'pt-BR', 'description' => 'A #short']]);
    $page = visit(route('app.posts.edit', $post))->resize(375, 812);
    waitFor($page, '@youtube-tags');
    $page->assertValue('@youtube-tags', "AI agents\nMCP")
        ->assertSeeIn('@youtube-language', 'Português')
        ->fill('@youtube-tags', "MCP\nMCP")
        ->assertSee(__('posts.form.youtube.tags_duplicate'))
        ->assertAttribute('@youtube-tags', 'aria-invalid', 'true')
        ->click('@composer-save-draft');
    waitForText($page, '@composer-errors', __('posts.form.youtube.tags_duplicate'));
    expect($post->fresh()->meta['tags'])->toBe(['AI agents', 'MCP']);

    $tags = [str_repeat('a', 100), str_repeat('b', 100), str_repeat('c', 100), str_repeat('d', 100), str_repeat('é', 96)];
    $page->fill('@youtube-tags', implode("\n", $tags).'!')
        ->assertSeeIn('@youtube-tags-count', '501 / 500')
        ->assertSee(__('posts.form.youtube.tags_max'))
        ->fill('@youtube-tags', implode("\n", $tags)."\u{200B}")
        ->assertSeeIn('@youtube-tags-count', '500 / 500')
        ->assertAttributeMissing('@youtube-tags-count', 'data-exceeded')
        ->assertDontSee(__('posts.form.youtube.tags_max'))
        ->fill('@youtube-tags', "AI tools\nMCP")
        ->click('@composer-save-draft')
        ->assertMissing('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
    expect($post->fresh()->meta['tags'])->toBe(['AI tools', 'MCP']);

    $page = visit(route('app.posts.edit', $post))->resize(375, 812);
    waitFor($page, '@youtube-tags');
    $page->assertValue('@youtube-tags', "AI tools\nMCP")
        ->fill('@youtube-tags', '')
        ->assertSeeIn('@youtube-tags-count', '0 / 500')
        ->click('@youtube-language');
    waitFor($page, '@youtube-language-unset');
    $page->click('@youtube-language-unset');
    waitForGone($page, '[role="listbox"]');
    $page->click('@composer-save-draft')
        ->assertMissing('@post-composer-dialog')
        ->assertNoJavaScriptErrors();

    expect($post->fresh()->meta)->toEqual(['title' => 'Channel settings', 'description' => 'A #short', 'tags' => []]);
});

test('a YouTube draft with a stale language warns until the creator clears it', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::YouTube, ContentType::YouTubeShort);
    $post->update(['meta' => ['default_language' => 'xx', 'tags' => ['MCP']]]);
    $warning = "@composer-meta-warning-{$post->social_account_id}";

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@youtube-language');
    $page->assertSeeIn($warning, __('posts.form.youtube.language_invalid'))
        ->assertAttribute('@youtube-language', 'aria-invalid', 'true')
        ->click('@youtube-language');
    waitFor($page, '@youtube-language-unset');
    $page->click('@youtube-language-unset');
    waitForGone($page, $warning);
    $page->assertSeeIn('@youtube-language', __('posts.form.youtube.language_unset'))
        ->click('@composer-save-draft')
        ->assertMissing('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
    expect($post->fresh()->meta)->not->toHaveKey('default_language')
        ->and($post->fresh()->meta['tags'])->toBe(['MCP']);
});

test('the tiktok AI label is the last row and saves is_aigc', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::TikTok, ContentType::TikTokVideo);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@tiktok-ai-generated');

    expect($page->script(<<<'JS'
        (() => {
            const sections = document.querySelectorAll('[data-testid="composer-customization"] [data-testid="channel-settings-rows"]');
            return !!sections[sections.length - 1].querySelector('[data-testid="tiktok-ai-generated"]');
        })()
    JS))->toBeTrue();

    $page->click('@tiktok-ai-generated')->assertNoJavaScriptErrors();
    expect($page->script("document.querySelector('[data-testid=\"tiktok-ai-generated\"]').getAttribute('aria-checked')"))->toBe('true');

    $page->click('@composer-save-draft')->assertMissing('@post-composer-dialog');

    expect(data_get($post->fresh()->meta, 'is_aigc'))->toBeTrue();
});

test('a facebook post, reel and story take the AI label', function (ContentType $contentType, ?MediaType $mediaType) {
    $media = Arr::whereNotNull([transform($mediaType, facebookLabelMedia(...))]);
    $post = seedChannelSettingsPost(Platform::Facebook, $contentType, $media);
    $post->update(['meta' => ['link_preview' => false]]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitForState($page, '@facebook-ai-generated', "element.getAttribute('aria-checked') === 'false'");

    $page->click('@facebook-ai-generated');
    waitForState($page, '@facebook-ai-generated', "element.getAttribute('aria-checked') === 'true'");

    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    expect($post->fresh()->meta)->toEqual(['link_preview' => false, 'is_ai_generated' => true]);
    $page->assertNoJavaScriptErrors();
})->with([
    'post' => [ContentType::FacebookPost, null],
    'photo post' => [ContentType::FacebookPost, MediaType::Image],
    'reel' => [ContentType::FacebookReel, MediaType::Video],
    'video story' => [ContentType::FacebookStory, MediaType::Video],
    'story without media' => [ContentType::FacebookStory, null],
]);

test('a facebook photo story turns the AI label off and says why, until its photo goes', function () {
    $post = seedChannelSettingsPost(Platform::Facebook, ContentType::FacebookStory, [facebookLabelMedia(MediaType::Image)]);
    $post->update(['meta' => ['is_ai_generated' => true]]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitForState($page, '@facebook-ai-generated', "element.disabled && element.getAttribute('aria-checked') === 'false'");
    $page->assertSeeIn('@facebook-ai-generated-unavailable', __('posts.form.ai_generated.facebook_photo_story'));

    $page->click("@composer-{$post->social_account_id}-remove-0");
    waitForState($page, '@facebook-ai-generated', "! element.disabled && element.getAttribute('aria-checked') === 'true'");

    $page->assertMissing('@facebook-ai-generated-unavailable')->assertNoJavaScriptErrors();
});

test('google business seeds event dates in the user time zone and an offer drops the event times', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::GoogleBusiness, ContentType::GoogleBusinessPost);
    $timezone = now('Pacific/Kiritimati')->toDateString() === now('UTC')->toDateString() ? 'Pacific/Pago_Pago' : 'Pacific/Kiritimati';
    $post->user->update(['timezone' => $timezone]);
    $this->actingAs($post->user->fresh());
    $today = now($timezone);

    expect($today->format('Y-m-d'))->not->toBe(now('UTC')->format('Y-m-d'));

    $page = visit(route('app.posts.edit', $post))->withTimezone('UTC')->resize(1280, 900);
    waitFor($page, '@google-business-topic-EVENT');
    $page->click('@google-business-topic-EVENT');
    waitFor($page, '@google-business-add-time');
    $page->fill('@google-business-title', 'Launch night')
        ->click('@google-business-add-time');
    waitFor($page, '@google-business-start-time');
    $page->fill('@google-business-start-time', '18:30')
        ->fill('@google-business-end-time', '21:00')
        ->click('@google-business-topic-OFFER');
    waitFor($page, '@google-business-add-details');

    $page->assertMissing('@google-business-start-time')
        ->assertNoJavaScriptErrors()
        ->click('@composer-save-draft')
        ->assertMissing('@post-composer-dialog');

    $meta = $post->fresh()->meta;
    expect(data_get($meta, 'topic_type'))->toBe('OFFER')
        ->and(data_get($meta, 'event'))->toEqual([
            'title' => 'Launch night',
            'start_date' => $today->format('Y-m-d'),
            'end_date' => $today->addDays(7)->format('Y-m-d'),
            'start_time' => null,
            'end_time' => null,
        ]);
});

test('the instagram card shows share to feed on reels, the AI label last and on every type', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramReel);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-share-to-feed');

    expect($page->script("document.querySelector('[data-testid=\"instagram-share-to-feed\"]').getAttribute('aria-checked')"))->toBe('true')
        ->and($page->script(<<<'JS'
            (() => {
                const sections = document.querySelectorAll('[data-testid="composer-customization"] [data-testid="channel-settings-rows"]');
                return !!sections[sections.length - 1].querySelector('[data-testid="instagram-ai-generated"]');
            })()
        JS))->toBeTrue();

    expect($page->script(<<<'JS'
        (() => {
            const size = (id) => {
                const rect = document.querySelector(`[data-testid="${id}"]`).getBoundingClientRect();
                return [Math.round(rect.width), Math.round(rect.height)];
            };
            return JSON.stringify(size('instagram-share-to-feed')) === JSON.stringify(size('instagram-ai-generated'));
        })()
    JS))->toBeTrue();

    $page->click('@instagram-share-to-feed')
        ->click('@instagram-ai-generated')
        ->click("@composer-type-{$id}-instagram_story");
    waitForGone($page, '@instagram-share-to-feed');
    waitFor($page, '@instagram-ai-generated');
    $page->click("@composer-type-{$id}-instagram_feed");
    waitFor($page, '@instagram-ai-generated');
    $page->assertMissing('@instagram-share-to-feed')
        ->click("@composer-type-{$id}-instagram_reel");
    waitFor($page, '@instagram-share-to-feed');
    $page->assertNoJavaScriptErrors();

    $page->click('@composer-save-draft')->assertMissing('@post-composer-dialog');

    expect($post->fresh()->meta)->toEqual([
        'share_to_feed' => false,
        'is_ai_generated' => true,
    ]);
});

test('the instagram reel card adds collaborators and a checked trial reel, and asks to link Facebook for music', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramReel);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-music-add');

    $page->click('@instagram-music-add');
    waitFor($page, '@instagram-music-link-facebook');
    $page->assertPresent('@instagram-music-save-and-link')
        ->click('@instagram-music-maybe-later');
    waitForGone($page, '@instagram-music-link-facebook');

    $page->type('@instagram-collaborator-input', '@alice')
        ->keys('@instagram-collaborator-input', 'Enter');
    waitFor($page, '@instagram-collaborators-notice');
    $page->assertPresent('@instagram-collaborator-alice')
        ->assertPresent('@instagram-trial-reel-unavailable')
        ->click('@instagram-collaborators-notice-dismiss');
    waitForGone($page, '@instagram-collaborators-notice');

    $page->type('@instagram-collaborator-input', 'bob')
        ->click('@instagram-collaborator-add');
    waitFor($page, '@instagram-collaborator-bob');

    $page->click('@instagram-collaborator-remove-alice')
        ->click('@instagram-collaborator-remove-bob');
    waitFor($page, '@instagram-trial-reel-MANUAL');
    $page->click('@instagram-trial-reel-MANUAL');
    waitFor($page, '@instagram-trial-reel-check');
    $page->assertVisible('@instagram-trial-reel-illustration')
        ->click('@instagram-trial-reel-check-no');
    waitForGone($page, '@instagram-trial-reel-check');
    $page->assertAttribute('@instagram-trial-reel-off', 'aria-checked', 'true')
        ->click('@instagram-trial-reel-MANUAL');
    waitFor($page, '@instagram-trial-reel-check');
    $page->click('@instagram-trial-reel-check-yes');
    waitForState($page, '@instagram-trial-reel-MANUAL', "element.getAttribute('aria-checked') === 'true'");
    $page->assertNoJavaScriptErrors();

    $page->click('@composer-save-draft')->assertMissing('@post-composer-dialog');

    expect(data_get($post->fresh()->meta, 'trial_graduation'))->toBe('MANUAL')
        ->and(data_get($post->fresh()->meta, 'collaborators'))->toBe([]);
});

test('save and link keeps a scheduled reel scheduled and opens the Facebook requirements to reconnect the account', function () {
    fakeChannelSettingsApis();
    $video = [['id' => (string) Str::uuid(), 'type' => 'video', 'path' => 'medias/clip.mp4', 'url' => 'https://example.com/clip.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'clip.mp4']];
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramReel, $video);
    $post->update(['status' => Status::Scheduled, 'scheduled_at' => now()->addDay()]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-music-add');

    $page->click('@instagram-music-add');
    waitFor($page, '@instagram-music-save-and-link');
    $page->click('@instagram-music-save-and-link');
    waitFor($page, '@instagram-facebook-requirements');

    $page->assertMissing('@post-composer-dialog')
        ->assertPresent('@instagram-facebook-requirements-connect')
        ->assertNoJavaScriptErrors();
    expect($post->fresh()->status)->toBe(Status::Scheduled);

    $page->script(<<<'JS'
        document.addEventListener('inertia:before', (event) => {
            window.__connectUrl = event.detail.visit.url.href;
            event.preventDefault();
        });
    JS);
    $page->click('@instagram-facebook-requirements-connect');
    waitForCondition($page, 'window.__connectUrl !== undefined');

    expect($page->script('window.__connectUrl'))->toContain("reconnect={$post->social_account_id}");
});

test('save and link never publishes a scheduled reel switched to share now', function () {
    fakeChannelSettingsApis();
    $video = [['id' => (string) Str::uuid(), 'type' => 'video', 'path' => 'medias/clip.mp4', 'url' => 'https://example.com/clip.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'clip.mp4']];
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramReel, $video);
    $post->update(['status' => Status::Scheduled, 'scheduled_at' => now()->addDay()]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@composer-schedule-trigger');
    $page->click('@composer-schedule-trigger');
    waitFor($page, '@composer-schedule-more-actions');
    $page->click('@composer-schedule-more-actions');
    waitFor($page, '@composer-schedule-now');
    $page->click('@composer-schedule-now');
    waitForState($page, '@composer-submit', "element.dataset.scheduleMode === 'now'");

    $page->click('@instagram-music-add');
    waitFor($page, '@instagram-music-save-and-link');
    $page->click('@instagram-music-save-and-link');
    waitFor($page, '@instagram-facebook-requirements');

    $page->assertNoJavaScriptErrors();
    expect($post->fresh()->status)->toBe(Status::Draft);
});

test('save and link explains why a scheduled reel that cannot be saved stays open', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramReel);
    $post->update(['status' => Status::Scheduled, 'scheduled_at' => now()->addDay()]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-music-add');

    $page->click('@instagram-music-add');
    waitFor($page, '@instagram-music-save-and-link');
    $page->click('@instagram-music-save-and-link');
    waitFor($page, '@instagram-music-save-and-link-blocked');

    $page->assertSee(__('posts.form.instagram.music.save_and_link_blocked'))
        ->assertVisible('@post-composer-dialog')
        ->assertMissing('@instagram-facebook-requirements')
        ->assertNoJavaScriptErrors();
    expect($post->fresh()->status)->toBe(Status::Scheduled);
});

test('save and link keeps a pending reel pending for a member who needs approval', function () {
    fakeChannelSettingsApis();
    $video = [['id' => (string) Str::uuid(), 'type' => 'video', 'path' => 'medias/clip.mp4', 'url' => 'https://example.com/clip.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'clip.mp4']];
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramReel, $video);
    $requester = workspaceMember($post->workspace, 'approval');
    $post->update(['user_id' => $requester->id, 'approval_requested_by' => $requester->id, 'status' => Status::PendingApproval, 'scheduled_at' => now()->addDay()]);
    $this->actingAs($requester);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-music-add');
    $page->click('@instagram-music-add');
    waitFor($page, '@instagram-music-save-and-link');
    $page->click('@instagram-music-save-and-link');
    waitFor($page, '@instagram-facebook-requirements');

    $page->assertNoJavaScriptErrors();
    expect($post->fresh()->status)->toBe(Status::PendingApproval);
});

test('save and link asks an approver to decide on a pending reel first', function () {
    fakeChannelSettingsApis();
    $video = [['id' => (string) Str::uuid(), 'type' => 'video', 'path' => 'medias/clip.mp4', 'url' => 'https://example.com/clip.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'clip.mp4']];
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramReel, $video);
    $post->update(['status' => Status::PendingApproval, 'scheduled_at' => now()->addDay()]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-music-add');
    $page->click('@instagram-music-add');
    waitFor($page, '@instagram-music-save-and-link');
    $page->click('@instagram-music-save-and-link');
    waitFor($page, '@instagram-music-save-and-link-pending');

    $page->assertSee(__('posts.form.instagram.music.save_and_link_pending'))
        ->assertVisible('@post-composer-dialog')
        ->assertNoJavaScriptErrors();
    expect($post->fresh()->status)->toBe(Status::PendingApproval);
});

test('save and link saves a draft reel as a draft before linking Facebook', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramReel);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-music-add');

    $page->click('@instagram-music-add');
    waitFor($page, '@instagram-music-save-and-link');
    $page->click('@instagram-music-save-and-link');
    waitFor($page, '@instagram-facebook-requirements');

    $page->assertMissing('@post-composer-dialog')->assertNoJavaScriptErrors();
    expect($post->fresh()->status)->toBe(Status::Draft);
});

test('the collaborators notice shows once in this browser', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramReel);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-collaborator-input');
    $page->type('@instagram-collaborator-input', 'alice')
        ->keys('@instagram-collaborator-input', 'Enter');
    waitFor($page, '@instagram-collaborators-notice');
    $page->click('@instagram-collaborators-notice-dismiss');
    waitForGone($page, '@instagram-collaborators-notice');

    expect(browserStorageItem($page, $post->user, 'composer.instagramCollaboratorsNoticeSeen'))->toBeTrue();

    $page->navigate(route('app.posts.edit', $post));
    waitFor($page, '@instagram-collaborator-input');
    $page->type('@instagram-collaborator-input', 'bob')
        ->keys('@instagram-collaborator-input', 'Enter');
    waitFor($page, '@instagram-collaborator-bob');

    $page->assertMissing('@instagram-collaborators-notice')
        ->assertNoJavaScriptErrors();
});

test('an invalid collaborator in any position shows its error', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramReel);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-collaborator-input');

    $page->type('@instagram-collaborator-input', 'good_user')
        ->keys('@instagram-collaborator-input', 'Enter');
    waitFor($page, '@instagram-collaborators-notice');
    $page->click('@instagram-collaborators-notice-dismiss')
        ->type('@instagram-collaborator-input', 'bad-name!')
        ->click('@instagram-collaborator-add');
    waitFor($page, '[data-testid="instagram-collaborator-bad-name!"]');

    $page->click('@composer-save-draft');
    waitForText($page, '@channel-settings-row:has(@instagram-collaborators)', __('posts.form.instagram.collaborators.invalid'));

    $page->assertSee(__('posts.form.instagram.collaborators.invalid'))->assertNoJavaScriptErrors();
    expect(data_get($post->fresh()->meta, 'collaborators'))->toBeNull();
});

test('a picked track whose cover link expired gets a fresh cover from instagram', function () {
    $freshCover = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
    Http::fake([config('trypost.platforms.instagram-facebook.graph_api').'/846373660299207*' => Http::response([
        'audio_id' => '846373660299207',
        'title' => 'Summer Song',
        'audio_type' => 'music',
        'cover_artwork_thumbnail_url' => $freshCover,
    ])]);
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::InstagramFacebook, ContentType::InstagramReel);
    $post->update(['meta' => ['audio' => [
        'id' => '846373660299207',
        'title' => 'Summer Song',
        'cover_url' => 'http://127.0.0.1:9/expired-cover.jpg',
        'preview_url' => null,
    ]]]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-music-selected');
    waitForState($page, '@instagram-music-selected-cover', "element.getAttribute('src')?.startsWith('data:image/gif')");

    expect($page->script("document.querySelector('[data-testid=\"instagram-music-selected-cover\"]')?.getAttribute('src')"))->toBe($freshCover);
    $page->assertNoJavaScriptErrors();
});

test('a picked track whose cover cannot be refreshed shows the music icon instead', function () {
    Http::fake([config('trypost.platforms.instagram-facebook.graph_api').'/846373660299207*' => Http::response(['error' => ['code' => 100]], 400)]);
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::InstagramFacebook, ContentType::InstagramReel);
    $post->update(['meta' => ['audio' => [
        'id' => '846373660299207',
        'title' => 'Summer Song',
        'cover_url' => 'http://127.0.0.1:9/expired-cover.jpg',
        'preview_url' => null,
    ]]]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-music-selected');
    waitForGone($page, '@instagram-music-selected-cover');

    $page->assertMissing('@instagram-music-selected-cover')
        ->assertSeeIn('@instagram-music-selected', 'Summer Song');
});

test('the instagram reel card picks music for an account connected through Facebook', function () {
    Http::fake([config('trypost.platforms.instagram-facebook.graph_api').'/ig_audio*' => Http::response(['audio' => [[
        'audio_id' => '1234567890',
        'title' => 'Summer Song',
        'display_artist' => 'The Band',
        'cover_artwork_thumbnail_uri' => null,
        'download_url' => null,
    ]]])]);
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::InstagramFacebook, ContentType::InstagramReel);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-music-add');
    $page->script(<<<'JS'
        (() => {
            window.__trackLookups = 0;
            const open = XMLHttpRequest.prototype.open;
            XMLHttpRequest.prototype.open = function (method, url, ...rest) {
                if (/\/instagram\/accounts\/[^/]+\/audio\/\d+/.test(String(url))) window.__trackLookups++;
                return open.call(this, method, url, ...rest);
            };
        })()
    JS);

    $page->click('@instagram-music-add');
    waitFor($page, '@instagram-music-track-1234567890');
    $page->click('@instagram-music-track-1234567890');
    waitFor($page, '@instagram-music-selected');
    $page->assertSeeIn('@instagram-music-selected', 'Summer Song')
        ->assertSeeIn('@instagram-preview-audio', 'Summer Song')
        ->assertPresent('@instagram-music-part-hint')
        ->assertNoJavaScriptErrors();

    $page->click('@instagram-music-volume');
    waitFor($page, '@instagram-music-video_volume');
    $page->script(<<<'JS'
        (() => {
            const slider = document.querySelector('[data-testid="instagram-music-video_volume"]');
            slider.value = '30';
            slider.dispatchEvent(new Event('input', { bubbles: true }));
        })()
    JS);
    waitForText($page, '@instagram-music-volume-panel', '30%');
    $page->assertSeeIn('@instagram-music-volume-panel', '30%')
        ->keys('@instagram-music-video_volume', 'Escape');
    waitForGone($page, '@instagram-music-volume-panel');

    $page->click('@composer-save-draft')->assertMissing('@post-composer-dialog');

    expect(data_get($post->fresh()->meta, 'audio'))->toEqual([
        'id' => '1234567890',
        'title' => 'Summer Song',
        'artist' => 'The Band',
        'cover_url' => null,
        'preview_url' => null,
        'video_volume' => 30,
    ])->and($page->script('window.__trackLookups'))->toBe(0);
});

test('the instagram card counts hashtags down to five and warns past the limit', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramFeed);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, "@composer-hashtags-remaining-{$id}");

    expect($page->script(<<<JS
        (() => {
            const count = document.querySelector('[data-testid="composer-char-count-{$id}"]');
            const hashtags = document.querySelector('[data-testid="composer-hashtags-remaining-{$id}"]');
            return {
                borders: [getComputedStyle(count).borderTopWidth, getComputedStyle(hashtags).borderTopWidth],
                gap: Math.round(hashtags.getBoundingClientRect().left - count.getBoundingClientRect().right) >= 8,
            };
        })()
    JS))->toBe(['borders' => ['0px', '0px'], 'gap' => true]);

    $page->fill("@composer-caption-{$id}", 'Launch #a #b #c')
        ->assertSeeIn("@composer-hashtags-remaining-{$id}", '2')
        ->assertMissing("@composer-hashtag-warning-{$id}")
        ->fill("@composer-caption-{$id}", 'Launch #a #b #c #d #e #f');
    waitFor($page, "@composer-hashtag-warning-{$id}");

    $page->assertMissing("@composer-hashtags-remaining-{$id}")
        ->assertSeeIn("@composer-hashtag-warning-{$id}", 'Instagram only allows 5 hashtags per post.')
        ->fill("@composer-caption-{$id}", 'Launch #a #b #c #d #e');
    waitForGone($page, "@composer-hashtag-warning-{$id}");

    $page->assertSeeIn("@composer-hashtags-remaining-{$id}", '0')
        ->assertNoJavaScriptErrors();
});

test('the mastodon content warning counts against the post', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Mastodon, ContentType::MastodonPost);
    $id = $post->social_account_id;
    $limit = Platform::Mastodon->maxContentLength();

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@mastodon-content-warning');

    $page->assertSeeIn("@composer-char-count-{$id}", (string) ($limit - mb_strlen('Channel settings')))
        ->fill('@mastodon-content-warning', 'Spoilers')
        ->assertSeeIn("@composer-char-count-{$id}", (string) ($limit - mb_strlen('Channel settings') - mb_strlen('Spoilers')))
        ->assertNoJavaScriptErrors();

    $page->click('@composer-save-draft')->assertMissing('@post-composer-dialog');

    expect($post->fresh()->meta)->toEqual(['spoiler_text' => 'Spoilers']);
});

test('a duplicated followers-only mastodon post stays followers only', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Mastodon, ContentType::MastodonPost);
    $post->update(['status' => Status::Draft, 'meta' => ['visibility' => 'private']]);

    $page = visit(route('app.posts.board'))->resize(1280, 900);
    waitFor($page, "@board-card-menu-{$post->id}");
    $page->click("@board-card-menu-{$post->id}");
    waitForOpen($page, "@post-card-menu-content-board-{$post->id}");
    $page->click("@post-duplicate-board-{$post->id}");
    waitFor($page, '@mastodon-visibility');

    $page->assertSeeIn('@mastodon-visibility', __('posts.form.mastodon.visibility.private'))
        ->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    expect(Post::query()->whereKeyNot($post->id)->sole()->meta)->toEqual(['visibility' => 'private']);
    $page->assertNoJavaScriptErrors();
});

test('a mastodon draft without a visibility asks for one until it is picked', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Mastodon, ContentType::MastodonPost);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, "@composer-meta-warning-{$id}");

    $page->assertSeeIn("@composer-meta-warning-{$id}", __('posts.form.mastodon.visibility_required'))
        ->click('@mastodon-visibility');
    waitFor($page, '@mastodon-visibility-private');
    $page->click('@mastodon-visibility-private');
    waitForGone($page, "@composer-meta-warning-{$id}");

    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    expect($post->fresh()->meta)->toEqual(['visibility' => 'private']);
    $page->assertNoJavaScriptErrors();
});

test('the threads card offers a topic and a ghost post drops the topic and the media tray', function () {
    fakeChannelSettingsApis();
    config(['services.unsplash.access_key' => 'test-unsplash-key']);
    $post = seedChannelSettingsPost(Platform::Threads, ContentType::ThreadsPost);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@threads-topic-tag');

    $page->fill('@threads-topic-tag', '#laravel')
        ->assertPresent("@composer-{$id}-dropzone")
        ->click("@composer-type-{$id}-threads_ghost_post");
    waitForGone($page, '@threads-topic-tag');
    $page->assertMissing("@composer-{$id}-dropzone")
        ->assertMissing("@composer-{$id}-media-source-menu")
        ->assertVisible("@composer-{$id}-media-source-disabled")
        ->hover("@composer-{$id}-media-source-disabled");
    waitForText($page, '[data-slot="tooltip-content"]', __('posts.form.threads.ghost_post_attachments'));
    $page->assertSeeIn('[data-slot="tooltip-content"]', __('posts.form.threads.ghost_post_attachments'))
        ->click("@composer-type-{$id}-threads_post");
    waitFor($page, '@threads-topic-tag');
    $page->assertVisible("@composer-{$id}-media-source-menu")
        ->assertMissing("@composer-{$id}-media-source-disabled")
        ->assertNoJavaScriptErrors();

    $page->click('@composer-save-draft')->assertMissing('@post-composer-dialog');

    expect($post->fresh()->meta)->toEqual(['topic_tag' => 'laravel']);
});

test('a threads card with a link card can switch to a ghost post, which keeps the link and drops the card', function () {
    $url = 'https://93.184.216.34/article';
    Http::fake([
        $url => Http::response('<meta property="og:title" content="Article card">'),
        '*' => Http::response([], 200),
    ]);
    $post = seedChannelSettingsPost(Platform::Threads, ContentType::ThreadsPost);
    $id = $post->social_account_id;
    $ghost = "composer-type-{$id}-threads_ghost_post";
    $post->update(['content' => "Read {$url}"]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, "@composer-link-card-{$id}");

    expect($page->script("document.querySelector('[data-testid=\"{$ghost}\"]').disabled"))->toBeFalse();

    $page->click("@{$ghost}");
    waitForGone($page, "@composer-link-card-{$id}");
    $page->assertMissing("@composer-text-only-warning-{$id}")
        ->assertNoJavaScriptErrors();

    $page->click('@composer-save-draft')->assertMissing('@post-composer-dialog');

    expect($post->fresh()->content_type)->toBe(ContentType::ThreadsGhostPost);
});

test('a bluesky thread starts from the toolbar and stacks its replies under the post', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Bluesky, ContentType::BlueskyPost);
    $id = $post->social_account_id;
    $limit = Platform::Bluesky->maxContentLength();

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@thread-start');

    expect($page->script("!!document.querySelector('[data-testid=\"composer-{$id}-toolbar\"] [data-testid=\"thread-start\"]')"))->toBeTrue();

    $page->click('@thread-start');
    waitFor($page, '@thread-reply-0');
    $page->assertVisible("@composer-{$id}-caption-collapsed")
        ->fill('@thread-reply-0', 'Second post')
        ->assertSeeIn("@composer-char-count-{$id}", (string) ($limit - mb_strlen('Second post')))
        ->click('@thread-add-reply');
    waitFor($page, '@thread-reply-1');
    $page->fill('@thread-reply-1', 'Third post')
        ->assertVisible('@thread-reply-collapsed-0')
        ->assertSeeIn('@preview-thread-reply-1', 'Third post')
        ->click('@thread-reply-remove-0');
    waitForGone($page, '@thread-reply-1, @thread-reply-collapsed-1');
    $page->click("@composer-{$id}-caption-collapsed");
    waitFor($page, "@composer-caption-{$id}");
    $page->assertNoJavaScriptErrors();

    $page->click('@composer-save-draft')->assertMissing('@post-composer-dialog');

    expect($post->fresh()->meta)->toEqual(['thread_replies' => [['text' => 'Third post', 'media' => []]]]);
});

test('a threads ghost post offers no thread', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Threads, ContentType::ThreadsPost);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@thread-start');

    $page->click("@composer-type-{$id}-threads_ghost_post");
    waitForGone($page, '@thread-start');

    $page->click("@composer-type-{$id}-threads_post");
    waitFor($page, '@thread-start');
    $page->assertNoJavaScriptErrors();
});

test('a threads thread switched to a ghost post is held back with a warning until it is a thread again', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Threads, ContentType::ThreadsPost);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@thread-start');
    $page->click('@thread-start');
    waitFor($page, '@thread-reply-0');
    $page->fill('@thread-reply-0', 'Second post');

    $page->click("@composer-type-{$id}-threads_ghost_post");
    waitForText($page, "@thread-unavailable-warning-{$id}", __('posts.form.thread.ghost_post'));
    waitForState($page, '@composer-submit', "element.getAttribute('aria-disabled') === 'true'");
    $page->assertMissing('@thread-add-reply')
        ->assertMissing('@composer-errors');

    $page->click("@composer-type-{$id}-threads_post");
    waitForGone($page, "@thread-unavailable-warning-{$id}");
    waitForState($page, '@composer-submit', "element.getAttribute('aria-disabled') !== 'true'");
    $page->assertNoJavaScriptErrors();
});

test('a threads thread on an account connected before the replies permission asks to reconnect and stays a draft', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Threads, ContentType::ThreadsPost);
    $post->socialAccount->update(['scopes' => ['threads_basic', 'threads_content_publish', 'threads_manage_insights']]);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@thread-start');
    $page->assertMissing("@channel-permission-warning-{$id}")
        ->click('@thread-start');
    waitFor($page, '@thread-reply-0');
    $page->fill('@thread-reply-0', 'Second post');

    waitForText($page, "@channel-permission-warning-{$id}", __('channels.permissions.thread_replies.message', ['network' => Platform::Threads->label()]));
    waitForState($page, '@composer-submit', "element.getAttribute('aria-disabled') === 'true'");

    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    expect($post->fresh()->meta['thread_replies'])->toEqual([['text' => 'Second post', 'media' => []]]);
    $page->assertNoJavaScriptErrors();
});

test('a member who cannot manage channels is told an admin needs to reconnect, with no button', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Threads, ContentType::ThreadsPost);
    $post->socialAccount->update(['scopes' => ['threads_basic', 'threads_content_publish', 'threads_manage_insights']]);
    $member = workspaceMember($post->workspace);
    $post->update(['user_id' => $member->id]);
    test()->actingAs($member);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@thread-start');
    $page->click('@thread-start');
    waitFor($page, '@thread-reply-0');
    $page->fill('@thread-reply-0', 'Second post');

    $warning = "@channel-permission-warning-{$post->social_account_id}";
    waitForText($page, $warning, __('channels.permissions.thread_replies.member_message', ['network' => Platform::Threads->label()]));
    $page->assertMissing("{$warning}-reconnect")
        ->assertNoJavaScriptErrors();
});

test('a thread reply of invisible characters is empty like on the server', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Bluesky, ContentType::BlueskyPost);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@thread-start');
    $page->click('@thread-start');
    waitFor($page, '@thread-reply-0');
    $page->fill('@thread-reply-0', "\u{200B}\u{00A0}");
    waitForState($page, '@composer-submit', "element.getAttribute('aria-disabled') === 'true'");

    expect($page->script('document.querySelector(\'[data-testid="composer-submit"]\').getAttribute(\'aria-disabled\')'))->toBe('true');
    $page->assertNoJavaScriptErrors();
});

test('a server error on a thread reply shows under that reply', function () {
    fakeChannelSettingsApis();
    app()->instance(ContentSanitizer::class, new class extends ContentSanitizer
    {
        public function displayText(string $content, Platform $platform): string
        {
            return $content === 'Too long for the server' ? str_repeat('a', 400) : parent::displayText($content, $platform);
        }
    });
    $post = seedChannelSettingsPost(Platform::Bluesky, ContentType::BlueskyPost);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@thread-start');
    $page->click('@thread-start');
    waitFor($page, '@thread-reply-0');
    $page->fill('@thread-reply-0', 'Fine')->click('@thread-add-reply');
    waitFor($page, '@thread-reply-1');
    $page->fill('@thread-reply-1', 'Too long for the server')->click('@composer-submit');
    waitFor($page, '@thread-reply-error-1');

    $page->assertSeeIn('@thread-reply-error-1', __('posts.form.thread.reply_too_long', ['limit' => 300, 'over' => 100]))
        ->assertMissing('@thread-reply-error-0')
        ->assertNoJavaScriptErrors();
});

test('a Mastodon reply keeps its media inside the preview, in line with its text', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Mastodon, ContentType::MastodonPost);
    $image = Media::factory()->ownedByPost($post)->create(['mime_type' => 'image/png']);
    $post->update(['meta' => ['thread_replies' => [['text' => 'With a photo', 'media' => [MediaItem::fromMedia($image)->toArray()]]]]]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@preview-thread-reply-0 img');

    $edges = $page->script(<<<'JS'
        (() => {
            const reply = document.querySelector('[data-testid="preview-thread-reply-0"]');
            const walker = document.createTreeWalker(reply, NodeFilter.SHOW_TEXT, (node) => node.textContent.includes('With a photo') ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP);
            const text = document.createRange();
            text.selectNodeContents(walker.nextNode());
            const image = reply.querySelector('img').getBoundingClientRect();
            const box = reply.getBoundingClientRect();

            return { gap: box.right - image.right, offset: Math.abs(Math.round(image.left - text.getBoundingClientRect().left)) };
        })()
        JS);

    expect($edges['gap'])->toBeGreaterThanOrEqual(16)
        ->and($edges['offset'])->toBeLessThanOrEqual(1);
    $page->assertNoJavaScriptErrors();
});

test('a thread reply shows its own media under it and keeps it on save', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::X, ContentType::XPost);
    $id = $post->social_account_id;
    $image = Media::factory()->ownedByPost($post)->create(['mime_type' => 'image/png']);
    $post->update(['meta' => ['thread_replies' => [['text' => 'With a photo', 'media' => [MediaItem::fromMedia($image)->toArray()]], ['text' => 'Plain reply', 'media' => []]]]]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, "@composer-{$id}-reply-0-media-item-0");

    $page->assertMissing("@composer-{$id}-media-item-0")
        ->assertMissing("@composer-{$id}-reply-0-dropzone")
        ->assertMissing("@composer-{$id}-reply-1-media-tray")
        ->assertPresent("@composer-{$id}-dropzone")
        ->assertPresent("@composer-{$id}-media-source-menu")
        ->assertNotPresent("@composer-{$id}-add-media")
        ->click('@thread-reply-collapsed-0');
    waitFor($page, '@thread-reply-0');
    $page->assertPresent("@composer-{$id}-reply-0-media-item-0")
        ->assertPresent("@composer-{$id}-reply-0-dropzone")
        ->assertMissing("@composer-{$id}-dropzone");

    expect($page->script("!!document.querySelector('[data-testid=\"preview-thread-reply-0\"] img')"))->toBeTrue()
        ->and($page->script("!!document.querySelector('[data-testid=\"preview-thread-reply-1\"] img')"))->toBeFalse();

    $page->fill('@thread-reply-0', 'Still with a photo')
        ->assertNoJavaScriptErrors()
        ->click('@composer-save-draft')
        ->assertMissing('@post-composer-dialog');

    $replies = $post->fresh()->meta['thread_replies'];

    expect($replies[0]['text'])->toBe('Still with a photo')
        ->and($replies[0]['media'][0]['id'])->toBe($image->id)
        ->and($replies[1])->toEqual(['text' => 'Plain reply', 'media' => []])
        ->and($post->fresh()->media)->toBe([]);
});

test('the mastodon preview hides the post behind its content warning on every post of the thread', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Mastodon, ContentType::MastodonPost);
    $post->update(['meta' => ['spoiler_text' => 'Spoilers', 'thread_replies' => [['text' => 'Hidden reply', 'media' => []]]]]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@mastodon-preview-content-warning');

    expect($page->script("[...document.querySelectorAll('[data-testid=\"preview-thread\"] [data-testid=\"mastodon-preview-content-warning\"]')].map((warning) => warning.innerText.replace(/\\s+/g, ' ').trim())"))
        ->toBe(array_fill(0, 2, 'Spoilers '.__('posts.composer.preview.tap_to_reveal')));

    $page->assertDontSeeIn('@preview-thread', 'Channel settings')
        ->assertDontSeeIn('@preview-thread', 'Hidden reply')
        ->assertNoJavaScriptErrors();
});

test('the mastodon preview marks every post of the thread with its visibility', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Mastodon, ContentType::MastodonPost);
    $post->update(['meta' => ['visibility' => 'private', 'thread_replies' => [['text' => 'Reply', 'media' => []]]]]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitForCount($page, '@preview-thread @mastodon-preview-visibility', 2);

    expect(elementsMap($page, '@preview-thread @mastodon-preview-visibility', 'element.dataset.visibility'))->toBe(['private', 'private']);

    $page->click('@mastodon-visibility');
    waitFor($page, '@mastodon-visibility-unlisted');
    $page->click('@mastodon-visibility-unlisted');
    waitForState($page, '@preview-thread @mastodon-preview-visibility', "element.dataset.visibility === 'unlisted'");

    $page->assertNoJavaScriptErrors();
});

test('an x thread starts from the toolbar and counts each reply against the account limit', function (array $accountMeta, int $limit) {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::X, ContentType::XPost);
    $post->socialAccount->update(['meta' => [...(array) $post->socialAccount->meta, ...$accountMeta]]);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@thread-start');

    $page->click('@thread-start');
    waitFor($page, '@thread-reply-0');
    $page->fill('@thread-reply-0', 'Second tweet')
        ->assertSeeIn("@composer-char-count-{$id}", (string) ($limit - mb_strlen('Second tweet')));
    waitFor($page, '@preview-thread-reply-0');
    $page->assertSeeIn('@preview-thread-reply-0', 'Second tweet')
        ->assertNoJavaScriptErrors();

    $page->click('@composer-save-draft')->assertMissing('@post-composer-dialog');

    expect($post->fresh()->meta)->toEqual(['thread_replies' => [['text' => 'Second tweet', 'media' => []]]]);
})->with([
    'standard account' => [[], 280],
    'premium account' => [['x_subscription_type' => 'Premium'], 25000],
]);

test('the x card offers the ai-generated switch with its explanation and saves it', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::X, ContentType::XPost);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@x-ai-generated');

    $page->assertVisible('@x-ai-generated-info')
        ->click('@x-ai-generated')
        ->assertNoJavaScriptErrors();

    $page->click('@composer-save-draft')->assertMissing('@post-composer-dialog');

    expect($post->fresh()->meta)->toEqual(['is_ai_generated' => true]);
});

test('a story with a stored thread can be saved to the schedule after removing its replies', function (Platform $platform, ContentType $type, string $warningKey) {
    fakeChannelSettingsApis();
    $photo = [[
        'id' => (string) Str::uuid(),
        'type' => 'image',
        'path' => 'medias/story.jpg',
        'url' => 'https://example.com/story.jpg',
        'mime_type' => 'image/jpeg',
        'original_filename' => 'story.jpg',
        'meta' => ['width' => 1080, 'height' => 1920],
    ]];
    $post = seedChannelSettingsPost($platform, $type, $photo);
    $scheduledAt = now()->addDay()->startOfHour();
    $post->update([
        'status' => Status::Scheduled,
        'scheduled_at' => $scheduledAt,
        'meta' => ['thread_replies' => [['text' => 'Stored reply', 'media' => []]]],
    ]);
    $warning = "@thread-unavailable-warning-{$post->social_account_id}";

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitForText($page, $warning, __($warningKey));
    waitForState($page, '@composer-submit', "element.getAttribute('aria-disabled') === 'true'");
    $page->assertMissing('@preview-thread')
        ->assertVisible('@thread-reply-collapsed-0')
        ->assertMissing('@thread-add-reply')
        ->click('@thread-reply-remove-0');

    waitForGone($page, $warning);
    waitForState($page, '@composer-submit', "element.getAttribute('aria-disabled') !== 'true'");
    $page->assertMissing('@thread-replies')->click('@composer-submit');
    waitForGone($page, '@post-composer-dialog');

    $saved = $post->fresh();
    expect($saved->status)->toBe(Status::Scheduled)
        ->and($saved->scheduled_at->equalTo($scheduledAt))->toBeTrue()
        ->and(data_get($saved->meta, 'thread_replies'))->toBeNull();
    $page->assertNoJavaScriptErrors();
})->with([
    'Instagram' => [Platform::Instagram, ContentType::InstagramStory, 'posts.form.thread.instagram_story'],
    'Facebook' => [Platform::Facebook, ContentType::FacebookStory, 'posts.form.thread.unsupported'],
]);

test('shift enter opens the next post of an x thread and backspace on an empty post folds it back', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::X, ContentType::XPost);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, "@composer-caption-{$id}");

    $page->keys("@composer-caption-{$id}", 'Shift+Enter');
    waitFor($page, '@thread-reply-0');
    $page->fill('@thread-reply-0', 'Second tweet')
        ->keys('@thread-reply-0', 'Shift+Enter');
    waitFor($page, '@thread-reply-1');

    expect($page->script('document.activeElement?.dataset.testid'))->toBe('thread-reply-1');

    $page->keys('@thread-reply-1', 'Backspace');
    waitFor($page, '@thread-reply-0');

    expect($page->script("document.querySelectorAll('[data-testid^=\"thread-reply-collapsed-\"], [data-testid^=\"thread-reply-\"]:not([data-testid*=\"remove\"]):not([data-testid*=\"error\"]):not([data-testid*=\"collapsed\"])').length"))->toBe(1)
        ->and($page->script('document.activeElement?.dataset.testid'))->toBe('thread-reply-0');

    $page->fill('@thread-reply-0', '')
        ->keys('@thread-reply-0', 'Backspace');
    waitFor($page, "@composer-caption-{$id}");

    expect($page->script('document.activeElement?.dataset.testid'))->toBe("composer-caption-{$id}");
    $page->assertMissing('@thread-reply-0')
        ->assertMissing('@thread-reply-collapsed-0')
        ->assertNoJavaScriptErrors();
});

test('arrow keys move between the posts of a thread from the end and the start of each one', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::X, ContentType::XPost);
    $post->update(['content' => 'Root']);
    $post->update(['meta' => ['thread_replies' => [['text' => 'First reply', 'media' => []], ['text' => 'Second reply', 'media' => []]]]]);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1440, 1000);
    waitFor($page, "@composer-caption-{$id}");

    $page->script("(() => { const c = document.querySelector('[data-testid=\"composer-caption-{$id}\"]'); c.focus(); c.setSelectionRange(c.value.length, c.value.length); })()");
    $page->keys("@composer-caption-{$id}", 'ArrowDown');
    waitFor($page, '@thread-reply-0');

    expect($page->script('[document.activeElement?.dataset.testid, document.activeElement?.selectionStart]'))->toBe(['thread-reply-0', 0]);

    $page->script("(() => { const r = document.querySelector('[data-testid=\"thread-reply-0\"]'); r.setSelectionRange(r.value.length, r.value.length); })()");
    $page->keys('@thread-reply-0', 'ArrowDown');
    waitFor($page, '@thread-reply-1');

    expect($page->script('document.activeElement?.dataset.testid'))->toBe('thread-reply-1');

    $page->keys('@thread-reply-1', 'ArrowUp');
    waitFor($page, '@thread-reply-0');

    expect($page->script('[document.activeElement?.dataset.testid, document.activeElement?.selectionStart === document.activeElement?.value.length]'))->toBe(['thread-reply-0', true]);

    $page->script("document.querySelector('[data-testid=\"thread-reply-0\"]').setSelectionRange(0, 0)");
    $page->keys('@thread-reply-0', 'ArrowUp');
    waitFor($page, "@composer-caption-{$id}");

    expect($page->script('document.activeElement?.dataset.testid'))->toBe("composer-caption-{$id}");
    $page->assertNoJavaScriptErrors();
});

test('the preview scrolls to the thread post being edited', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::X, ContentType::XPost);
    $post->update(['content' => str_repeat('Root post text. ', 40)]);
    $post->update(['meta' => ['thread_replies' => [
        ['text' => str_repeat('First reply text. ', 40), 'media' => []],
        ['text' => str_repeat('Second reply text. ', 40), 'media' => []],
        ['text' => 'Last reply', 'media' => []],
    ]]]);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1280, 700);
    waitFor($page, '@thread-reply-collapsed-2');

    $page->click('@thread-reply-collapsed-2');
    waitForState($page, '@preview-thread-reply-2', 'element.getBoundingClientRect().top >= 0 && element.getBoundingClientRect().bottom <= window.innerHeight');

    $page->assertNoJavaScriptErrors();
});

test('editing a scheduled post offers to move it back to drafts', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::X, ContentType::XPost);
    $post->update(['content' => 'Scheduled post', 'status' => Status::Scheduled, 'scheduled_at' => now()->addDays(2)]);

    $page = visit(route('app.posts.edit', $post))->resize(1440, 1000);
    waitFor($page, '@composer-save-draft');

    $page->assertSeeIn('@composer-save-draft', __('posts.publish.actions.move_to_drafts'))
        ->click('@composer-save-draft');
    waitForGone($page, '@composer-save-draft');

    expect($post->fresh()->status)->toBe(Status::Draft);
    $page->assertNoJavaScriptErrors();
});

test('the google business preview shows no verified badge', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::GoogleBusiness, ContentType::GoogleBusinessPost);

    $page = visit(route('app.posts.edit', $post))->resize(1440, 1000);
    waitFor($page, '@google-business-preview');

    expect($page->script("document.querySelector('[data-testid=\"google-business-preview\"] .text-info.rounded-full, [data-testid=\"google-business-preview\"] [data-testid=\"preview-verified\"]') === null"))->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

test('a youtube video with neither text nor a title warns in its card until a title is set', function () {
    fakeChannelSettingsApis();
    $video = [['id' => (string) Str::uuid(), 'type' => 'video', 'path' => 'medias/clip.mp4', 'url' => 'https://example.com/clip.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'clip.mp4']];
    $post = seedChannelSettingsPost(Platform::YouTube, ContentType::YouTubeShort, $video);
    $post->update(['content' => '']);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1440, 1000);
    waitFor($page, "@composer-meta-warning-{$id}");

    $page->assertSeeIn("@composer-meta-warning-{$id}", __('posts.form.youtube.title_required'))
        ->fill('@youtube-title', 'My short');
    waitForGone($page, "@composer-meta-warning-{$id}");

    $page->assertMissing("@composer-meta-warning-{$id}")
        ->assertNoJavaScriptErrors();
});

test('the tiktok interactions read as full sentences and the compliance text lines up with the fields', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::TikTok, ContentType::TikTokVideo);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@tiktok-privacy-level');

    $page->assertMissing('@tiktok-posting-to')
        ->assertVisible('@tiktok-disclose')
        ->assertSeeIn('[data-testid="channel-settings-rows"]', __('posts.form.tiktok.allow_comments'))
        ->assertSeeIn('[data-testid="channel-settings-rows"]', __('posts.form.tiktok.allow_duet'))
        ->assertSeeIn('[data-testid="channel-settings-rows"]', __('posts.form.tiktok.allow_stitch'));

    expect($page->script(<<<'JS'
        (() => {
            const compliance = document.querySelector('[data-testid="tiktok-compliance"] p:last-child').getBoundingClientRect();
            const select = document.querySelector('[data-testid="tiktok-privacy-level"]').getBoundingClientRect();
            const next = document.querySelector('[data-testid="tiktok-ai-generated"]').closest('[data-testid="channel-settings-row"]').parentElement.getBoundingClientRect();
            return { aligned: Math.round(compliance.left) === Math.round(select.left), gap: Math.round(next.top - compliance.bottom) >= 12 };
        })()
    JS))->toBe(['aligned' => true, 'gap' => true]);

    $page->assertNoJavaScriptErrors();
});

test('tiktok has no post type choice: photos make a photo post and a video a video post', function () {
    fakeChannelSettingsApis();
    $photos = collect(range(1, 2))->map(fn (int $index): array => ['id' => (string) Str::uuid(), 'type' => 'image', 'path' => "medias/photo-{$index}.jpg", 'url' => "https://example.com/photo-{$index}.jpg", 'mime_type' => 'image/jpeg', 'original_filename' => "photo-{$index}.jpg"])->all();
    $post = seedChannelSettingsPost(Platform::TikTok, ContentType::TikTokVideo, $photos);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1440, 1000);
    waitFor($page, '@tiktok-privacy-level');

    $page->assertMissing("@composer-type-{$id}-tiktok_video")
        ->assertMissing("@composer-type-{$id}-tiktok_photo")
        ->assertVisible("@composer-{$id}-media-item-0");

    $page->assertVisible('@tiktok-auto-add-music')
        ->assertAttribute('@tiktok-auto-add-music', 'data-state', 'unchecked')
        ->click('@tiktok-auto-add-music');
    waitForState($page, '@tiktok-auto-add-music', "element.dataset.state === 'checked'");
    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    expect($post->fresh()->meta['auto_add_music'] ?? null)->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

test('tiktok takes photos or a single video, never both, and says so in its card', function (array $kinds, string $warning, array $params) {
    fakeChannelSettingsApis();
    $media = collect($kinds)->map(fn (string $kind, int $index): array => $kind === 'image'
        ? ['id' => (string) Str::uuid(), 'type' => 'image', 'path' => "medias/photo-{$index}.jpg", 'url' => "https://example.com/photo-{$index}.jpg", 'mime_type' => 'image/jpeg', 'original_filename' => "photo-{$index}.jpg"]
        : ['id' => (string) Str::uuid(), 'type' => 'video', 'path' => "medias/clip-{$index}.mp4", 'url' => "https://example.com/clip-{$index}.mp4", 'mime_type' => 'video/mp4', 'original_filename' => "clip-{$index}.mp4"])->all();
    $post = seedChannelSettingsPost(Platform::TikTok, ContentType::TikTokVideo, $media);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1440, 1000);
    waitFor($page, "@composer-media-warning-{$id}");

    $page->assertSeeIn("@composer-media-warning-{$id}", __("posts.form.warnings.{$warning}", $params))
        ->assertNoJavaScriptErrors();
})->with([
    'photos and a video' => [['image', 'video'], 'no_mixed_media', []],
    'two videos' => [['video', 'video'], 'max_files_exceeded', ['max' => '1', 'current' => '2']],
]);

test('every action on a media tile shows its name in a tooltip', function () {
    fakeChannelSettingsApis();
    $media = collect(range(1, 2))->map(fn (int $index): array => ['id' => (string) Str::uuid(), 'type' => 'image', 'path' => "medias/photo-{$index}.jpg", 'url' => "https://example.com/photo-{$index}.jpg", 'mime_type' => 'image/jpeg', 'original_filename' => "photo-{$index}.jpg"])->all();
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramFeed, $media);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1440, 1000);
    waitFor($page, "@composer-{$id}-media-item-1");

    foreach ([
        "composer-{$id}-drag-handle-0" => 'reorder',
        "composer-{$id}-remove-0" => 'remove',
        "composer-{$id}-tag-0" => 'tag_people',
        "composer-{$id}-alt-0" => 'alt',
        "composer-{$id}-edit-0" => 'edit',
    ] as $testId => $key) {
        $page->hover('@composer-save-draft');
        waitForGone($page, '[data-slot="tooltip-content"]');
        $page->hover("@composer-{$id}-media-item-0")->hover("@{$testId}");
        waitForText($page, '[data-slot="tooltip-content"]', __("posts.composer.media_actions.{$key}"));

        expect($page->script("[...document.querySelectorAll('[data-slot=\"tooltip-content\"]')].map((tip) => tip.textContent.trim()).join('|')"))
            ->toContain(__("posts.composer.media_actions.{$key}"));
    }

    $page->assertNoJavaScriptErrors();
});

test('the tiktok preview shows a photo on black, with no blurred fill around it', function () {
    fakeChannelSettingsApis();
    $photo = [['id' => (string) Str::uuid(), 'type' => 'image', 'path' => 'medias/photo.jpg', 'url' => 'https://example.com/photo.jpg', 'mime_type' => 'image/jpeg', 'original_filename' => 'photo.jpg']];
    $post = seedChannelSettingsPost(Platform::TikTok, ContentType::TikTokPhoto, $photo);

    $page = visit(route('app.posts.edit', $post))->resize(1440, 1000);
    waitFor($page, '@tiktok-preview');

    expect($page->script("document.querySelectorAll('[data-testid=\"tiktok-preview\"] img[aria-hidden=\"true\"]').length"))->toBe(0)
        ->and($page->script("document.querySelectorAll('[data-testid=\"tiktok-preview\"] img').length"))->toBeGreaterThan(0);
    $page->assertNoJavaScriptErrors();
});

test('the google business event times follow the user clock and pick from a list', function (TimeFormat $format, string $typed, string $shown, string $typedShown) {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::GoogleBusiness, ContentType::GoogleBusinessPost);
    auth()->user()->update(['time_format' => $format]);
    $post->update(['meta' => ['topic_type' => 'EVENT', 'event' => ['title' => 'Launch night', 'start_date' => channelSettingsEventDay(0), 'end_date' => channelSettingsEventDay(2), 'start_time' => '09:00']]]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@google-business-start-time');

    expect($page->script("document.querySelector('[data-testid=\"google-business-start-time\"]').type"))->toBe('text');

    $page->click('@google-business-start-time');
    waitFor($page, '@time-field-option-0900');
    expect($page->script("document.querySelector('[data-testid=\"time-field-option-1830\"]').textContent.trim()"))->toBe($shown);
    $page->assertAttribute('@time-field-option-0900', 'aria-selected', 'true')
        ->click('@time-field-option-1830');

    expect($page->script("document.querySelector('[data-testid=\"google-business-start-time\"]').value"))->toBe($shown);

    $page->fill('@google-business-end-time', $typed)
        ->keys('@google-business-end-time', 'Enter');

    expect($page->script("document.querySelector('[data-testid=\"google-business-end-time\"]').value"))->toBe($typedShown);

    $page->assertNoJavaScriptErrors()
        ->click('@composer-save-draft')
        ->assertMissing('@post-composer-dialog');

    expect(data_get($post->fresh()->meta, 'event.start_time'))->toBe('18:30')
        ->and(data_get($post->fresh()->meta, 'event.end_time'))->toBe('21:00');
})->with([
    '12h' => [TimeFormat::TwelveHour, '9 pm', '6:30 PM', '9:00 PM'],
]);

test('the facebook preview lays several photos out as the feed collage, not stacked', function (int $count, array $spans, ?string $more) {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Facebook, ContentType::FacebookPost);
    $images = Media::factory()->count($count)->temporaryUpload($post->workspace)->create(['mime_type' => 'image/png']);
    $post->update(['media' => $images->map(fn (Media $media): array => MediaItem::fromMedia($media)->toArray())->all()]);

    $page = visit(route('app.posts.edit', $post))->resize(1440, 1000);
    waitFor($page, '@preview-media-collage');

    $layout = $page->script(<<<'JS'
        (() => {
            const tiles = [...document.querySelectorAll('[data-testid="preview-media-collage-tile"]')];
            const width = document.querySelector('[data-testid="preview-media-collage"]').getBoundingClientRect().width;
            return {
                spans: tiles.map((tile) => Math.round((tile.getBoundingClientRect().width / width) * 6)),
                more: document.querySelector('[data-testid="preview-media-collage-more"]')?.textContent.trim() ?? null,
            };
        })()
    JS);

    expect($layout)->toBe(['spans' => $spans, 'more' => $more]);
    $page->assertNoJavaScriptErrors();
})->with([
    'three, one big on top' => [3, [6, 3, 3], null],
    'seven: +2 on the last tile' => [7, [3, 3, 2, 2, 2], '+2'],
]);

test('every character counter in the composer shares one design', function (Platform $platform, ContentType $contentType, string $counter) {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost($platform, $contentType);
    $testId = str_replace('{id}', $post->social_account_id, $counter);

    $page = visit(route('app.posts.edit', $post))->resize(1440, 1000);
    waitFor($page, "@{$testId}");

    $look = $page->script(<<<JS
        new Promise((resolve) => {
            const started = Date.now();
            const wait = () => {
                if (document.querySelector('[data-testid="{$testId}"]') || Date.now() - started > 10000) {
                    measure();
                } else {
                    requestAnimationFrame(wait);
                }
            };
            const measure = () => {
            const probe = document.createElement('span');
            probe.className = 'text-xs text-muted-foreground';
            document.body.append(probe);
            const expected = getComputedStyle(probe);
            const counter = getComputedStyle(document.querySelector('[data-testid="{$testId}"]'));
            const result = {
                size: counter.fontSize === expected.fontSize,
                color: counter.color === expected.color,
                numerals: counter.fontVariantNumeric,
                border: counter.borderTopWidth,
            };
            probe.remove();
            resolve(result);
            };
            wait();
        })
    JS);

    expect($look)->toBe(['size' => true, 'color' => true, 'numerals' => 'tabular-nums', 'border' => '0px']);
    $page->assertNoJavaScriptErrors();
})->with([
    'characters left' => [Platform::X, ContentType::XPost, 'composer-char-count-{id}'],
]);

test('a failed instagram music search says so and lets the picker close', function () {
    Http::fake([config('trypost.platforms.instagram-facebook.graph_api').'/ig_audio*' => Http::response(['error' => ['code' => 2]], 500)]);
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::InstagramFacebook, ContentType::InstagramReel);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-music-add');

    $page->click('@instagram-music-add');
    waitFor($page, '@instagram-music-failed');

    $page->assertSeeIn('@instagram-music-failed', __('posts.form.instagram.music.search_failed'))
        ->keys('@instagram-music-search', 'Escape');
    waitForGone($page, '@instagram-music-picker');

    $page->assertNoJavaScriptErrors();
});

test('searching instagram music asks instagram once the typing stops', function () {
    $graph = config('trypost.platforms.instagram-facebook.graph_api');
    Http::fake(["{$graph}/ig_audio*" => fn (Request $request) => Http::response(['audio' => str_contains($request->url(), 'search_query=grudge')
        ? [['audio_id' => 'audio-grudge', 'title' => 'Grudge', 'display_artist' => 'Tash']]
        : [['audio_id' => 'audio-trending', 'title' => 'Trending', 'display_artist' => 'Band']]])]);
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::InstagramFacebook, ContentType::InstagramReel);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-music-add');
    $page->click('@instagram-music-add');
    waitFor($page, '@instagram-music-track-audio-trending');

    $page->type('@instagram-music-search', 'grudge');
    waitFor($page, '@instagram-music-track-audio-grudge');

    $page->assertMissing('@instagram-music-track-audio-trending')->assertNoJavaScriptErrors();
    $musicSearches = collect(Http::recorded())
        ->map(fn (array $pair): string => $pair[0]->url())
        ->filter(fn (string $url): bool => str_contains($url, 'audio_type=music') && str_contains($url, 'search_query='))
        ->values();

    expect($musicSearches)->toHaveCount(1)
        ->and($musicSearches->first())->toContain('search_query=grudge');
});

test('the picked track plays and pauses from its card and can be removed', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::InstagramFacebook, ContentType::InstagramReel);
    $post->update(['meta' => ['audio' => [
        'id' => '1234567890',
        'title' => 'Summer Song',
        'preview_url' => 'https://example.com/preview.mp3',
    ]]]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-music-selected-preview');
    $page->script('HTMLMediaElement.prototype.play = function () { return Promise.resolve(); }; HTMLMediaElement.prototype.pause = function () {};');

    $page->click('@instagram-music-selected-preview');
    waitForState($page, '@instagram-music-selected-preview', "element.getAttribute('aria-label') === '".__('posts.form.instagram.music.pause')."'");
    $page->assertAttribute('@instagram-music-selected-preview', 'aria-label', __('posts.form.instagram.music.pause'));

    $page->click('@instagram-music-selected-preview');
    waitForState($page, '@instagram-music-selected-preview', "element.getAttribute('aria-label') === '".__('posts.form.instagram.music.play')."'");
    $page->assertAttribute('@instagram-music-selected-preview', 'aria-label', __('posts.form.instagram.music.play'));

    $page->click('@instagram-music-remove');
    waitFor($page, '@instagram-music-add');
    $page->assertMissing('@instagram-music-selected')
        ->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    $page->assertNoJavaScriptErrors();
    expect(data_get($post->fresh()->meta, 'audio'))->toBeNull();
});

test('a trial reel shows its explanation under the options and its badge on the preview', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramReel);
    $post->update(['meta' => ['trial_graduation' => 'MANUAL']]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-trial-reel-hint');

    $page->assertSeeIn('@instagram-trial-reel-hint', __('posts.form.instagram.trial_reel.manual_hint'))
        ->assertSeeIn('@instagram-preview-trial', __('posts.form.instagram.trial_reel.badge'))
        ->assertNoJavaScriptErrors();
});

test('collaborators added on the instagram card are saved with the post', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramReel);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-collaborator-input');
    $page->type('@instagram-collaborator-input', '@alice')
        ->keys('@instagram-collaborator-input', 'Enter');
    waitFor($page, '@instagram-collaborators-notice');
    $page->click('@instagram-collaborators-notice-dismiss')
        ->type('@instagram-collaborator-input', 'bob')
        ->click('@instagram-collaborator-add');
    waitFor($page, '@instagram-collaborator-bob');

    $page->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    $page->assertNoJavaScriptErrors();
    expect(data_get($post->fresh()->meta, 'collaborators'))->toBe(['alice', 'bob']);
});

test('a collaborator typed without pressing Enter is added when the field loses focus and saved with the post', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramReel);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-collaborator-input');
    $page->type('@instagram-collaborator-input', '@alice')
        ->click('@composer-save-draft');
    waitForGone($page, '@post-composer-dialog');

    $page->assertNoJavaScriptErrors();
    expect(data_get($post->fresh()->meta, 'collaborators'))->toBe(['alice']);
});

test('playing the reel preview video plays the picked track at the chosen music volume and pausing it stops the track', function () {
    fakeChannelSettingsApis();
    $video = [['id' => (string) Str::uuid(), 'type' => 'video', 'path' => 'medias/clip.mp4', 'url' => 'https://example.com/clip.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'clip.mp4']];
    $post = seedChannelSettingsPost(Platform::InstagramFacebook, ContentType::InstagramReel, $video);
    $post->update(['meta' => ['audio' => [
        'id' => '1234567890',
        'title' => 'Summer Song',
        'artist' => 'The Band',
        'preview_url' => 'https://example.com/preview.mp3',
        'audio_volume' => 40,
        'video_volume' => 30,
    ]]]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-music-selected-preview');
    waitFor($page, '@instagram-reel-preview video');
    $page->script(<<<'JS'
        (() => {
            const where = (media, suffix = '') => `${media.closest?.('[data-testid="instagram-reel-preview"]') ? 'PREVIEW' : media.tagName}${suffix}`;
            window.__played = [];
            window.__audioVolume = null;
            HTMLMediaElement.prototype.play = function () {
                window.__played.push(where(this));
                if (this.tagName === 'AUDIO') window.__audioVolume = Math.round(this.volume * 100);
                Object.defineProperty(this, 'paused', { value: false, configurable: true });
                this.dispatchEvent(new Event('play'));
                return Promise.resolve();
            };
            HTMLMediaElement.prototype.pause = function () {
                window.__played.push(where(this, ':paused'));
                Object.defineProperty(this, 'paused', { value: true, configurable: true });
                this.dispatchEvent(new Event('pause'));
            };
            return true;
        })()
    JS);

    $page->script("document.querySelector('[data-testid=\"instagram-reel-preview\"] video').parentElement.click()");
    waitForCondition($page, "window.__played.includes('AUDIO')");

    expect($page->script('window.__played'))->toBe(['PREVIEW', 'AUDIO'])
        ->and($page->script('window.__audioVolume'))->toBe(40)
        ->and($page->script("Math.round(document.querySelector('[data-testid=\"instagram-reel-preview\"] video').volume * 100)"))->toBe(30);

    $page->script("document.querySelector('[data-testid=\"instagram-reel-preview\"] video').parentElement.click()");
    waitForCondition($page, "window.__played.includes('AUDIO:paused')");

    expect($page->script("window.__played.includes('PREVIEW:paused') && window.__played.includes('AUDIO:paused')"))->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

test('playing the picked track from its card plays the music only and leaves the reel preview video still', function () {
    fakeChannelSettingsApis();
    $video = [['id' => (string) Str::uuid(), 'type' => 'video', 'path' => 'medias/clip.mp4', 'url' => 'https://example.com/clip.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'clip.mp4']];
    $post = seedChannelSettingsPost(Platform::InstagramFacebook, ContentType::InstagramReel, $video);
    $post->update(['meta' => ['audio' => [
        'id' => '1234567890',
        'title' => 'Summer Song',
        'artist' => 'The Band',
        'preview_url' => 'https://example.com/preview.mp3',
        'video_volume' => 30,
    ]]]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-music-selected-preview');
    waitFor($page, '@instagram-reel-preview video');
    $page->script(<<<'JS'
        (() => {
            const where = (media, suffix = '') => `${media.closest?.('[data-testid="instagram-reel-preview"]') ? 'PREVIEW' : media.tagName}${suffix}`;
            window.__played = [];
            HTMLMediaElement.prototype.play = function () { window.__played.push(where(this)); return Promise.resolve(); };
            HTMLMediaElement.prototype.pause = function () { window.__played.push(where(this, ':paused')); };
            return true;
        })()
    JS);

    $page->assertSeeIn('@instagram-preview-audio', 'Summer Song · The Band')
        ->click('@instagram-music-selected-preview');
    waitForCondition($page, "window.__played.includes('AUDIO')");
    $page->script('new Promise((resolve) => setTimeout(resolve, 300))');

    expect($page->script('window.__played'))->not->toContain('PREVIEW');
    $page->assertNoJavaScriptErrors();
});

test('a collaborator link shows the link cursor of a link that opens a new tab', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::Instagram, ContentType::InstagramReel);
    $post->update(['meta' => ['collaborators' => ['alice']]]);

    $page = visit(route('app.posts.edit', $post))->resize(1280, 900);
    waitFor($page, '@instagram-collaborator-alice');

    expect($page->script("getComputedStyle(document.querySelector('[data-testid=\"instagram-collaborator-alice\"]')).cursor"))->toBe('alias')
        ->and($page->script("document.querySelector('[data-testid=\"instagram-collaborator-alice\"]').target"))->toBe('_blank');
    $page->assertNoJavaScriptErrors();
});

test('shift enter in an earlier post of an x thread opens the new post right below it', function () {
    fakeChannelSettingsApis();
    $post = seedChannelSettingsPost(Platform::X, ContentType::XPost);
    $post->update(['content' => 'Root', 'meta' => ['thread_replies' => [['text' => 'Second tweet', 'media' => []], ['text' => 'Third tweet', 'media' => []]]]]);
    $id = $post->social_account_id;

    $page = visit(route('app.posts.edit', $post))->resize(1440, 1000);
    waitFor($page, "@composer-caption-{$id}");

    $page->script("(() => { const c = document.querySelector('[data-testid=\"composer-caption-{$id}\"]'); c.focus(); c.setSelectionRange(c.value.length, c.value.length); })()");
    $page->keys("@composer-caption-{$id}", 'ArrowDown');
    waitFor($page, '@thread-reply-0');

    $page->keys('@thread-reply-0', 'Shift+Enter');
    waitFor($page, '@thread-reply-1');

    expect($page->script('document.activeElement?.dataset.testid'))->toBe('thread-reply-1')
        ->and($page->script("document.querySelector('[data-testid=\"thread-reply-1\"]').value"))->toBe('');
    $page->assertSeeIn('@thread-reply-collapsed-0', 'Second tweet')
        ->assertSeeIn('@thread-reply-collapsed-2', 'Third tweet')
        ->assertNoJavaScriptErrors();
});
