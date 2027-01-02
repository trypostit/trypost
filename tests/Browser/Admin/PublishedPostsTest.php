<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Models\Post;
use App\Models\SocialAccount;

function adminBrowserPublishedPost(Platform $platform = Platform::X, array $attributes = []): Post
{
    $owner = workspaceOwner(['name' => 'Owner'], ['name' => 'Acme']);
    $channel = SocialAccount::factory()->create(['workspace_id' => $owner->current_workspace_id, 'platform' => $platform]);

    return Post::factory()->forAccount($channel)->published()->create(['user_id' => $owner->id, ...$attributes]);
}

test('an admin reads a published post in its dialog', function (): void {
    $this->actingAs(admin());
    $post = adminBrowserPublishedPost(attributes: ['content' => '<p>Launch day</p>']);

    $page = visit(route('admin.posts.index', ['tab' => 'published']));

    waitFor($page, "@admin-published-post-{$post->id}");
    $page->assertVisible("@admin-open-published-post-{$post->id}");
    $page->click("@admin-view-published-post-{$post->id}");
    waitForOpen($page, '@admin-published-post-dialog');
    $page->assertSeeIn('@admin-published-post-content', 'Launch day');
    $page->assertNoJavaScriptErrors();
});

test('opening a list tab again shows each post once', function (): void {
    $this->actingAs(admin());
    adminBrowserPublishedPost();
    adminBrowserPublishedPost();
    $rows = '@admin-published-posts [data-testid^="admin-published-post-"]';

    $page = visit(route('admin.posts.index', ['tab' => 'published']));

    waitForCount($page, $rows, 2);
    $page->click('@admin-posts-tab-failed');
    waitFor($page, '@admin-failed-empty');
    $page->click('@admin-posts-tab-published');
    waitFor($page, '@admin-published-posts');
    letPageRun($page, 500);
    waitForCount($page, $rows, 2);
    $page->assertNoJavaScriptErrors();
});

test('the published list loads its next page on scroll and filters by network', function (): void {
    config(['app.pagination.default' => 2]);
    $this->actingAs(admin());
    $older = adminBrowserPublishedPost(attributes: ['published_at' => now()->subDays(3)]);
    adminBrowserPublishedPost(attributes: ['published_at' => now()->subDays(2)]);
    adminBrowserPublishedPost(attributes: ['published_at' => now()->subDay()]);
    $linkedin = adminBrowserPublishedPost(Platform::LinkedInPage, ['published_at' => now()->subDays(4)]);
    $rows = '@admin-published-posts [data-testid^="admin-published-post-"]';

    $page = visit(route('admin.posts.index', ['tab' => 'published']));

    waitForCount($page, $rows, 2);
    $page->script('window.scrollTo(0, document.body.scrollHeight)');
    waitFor($page, "@admin-published-post-{$older->id}");

    $page->click('@admin-posts-network-filter');
    waitFor($page, '@admin-posts-network-option-linkedin');
    $page->click('@admin-posts-network-option-linkedin');
    waitForGone($page, "@admin-published-post-{$older->id}");
    waitForCount($page, $rows, 1);
    waitFor($page, "@admin-published-post-{$linkedin->id}");
    $page->assertNoJavaScriptErrors();
});
