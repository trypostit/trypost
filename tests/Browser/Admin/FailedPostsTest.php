<?php

declare(strict_types=1);

use App\Actions\Post\RetryFailedPost;
use App\Enums\Post\Status;
use App\Enums\SocialAccount\Platform;
use App\Jobs\PublishToSocialPlatform;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use Illuminate\Support\Facades\Queue;

function adminBrowserFailedPost(array $attributes = []): Post
{
    $owner = workspaceOwner(['name' => 'Owner'], ['name' => 'Acme']);
    $channel = SocialAccount::factory()->create(['workspace_id' => $owner->current_workspace_id, 'platform' => Platform::X]);

    return Post::factory()->forAccount($channel)->failed()->create(['user_id' => $owner->id, ...$attributes]);
}

test('an admin reads a failed post and retries it', function () {
    Queue::fake();
    $this->actingAs(admin());
    $post = adminBrowserFailedPost(['content' => '<p>Launch day</p>']);
    $other = adminBrowserFailedPost();

    $page = visit(route('admin.posts.index', ['tab' => 'failed']));

    waitFor($page, "@admin-failed-post-{$post->id}");
    $page->click("@admin-view-post-{$post->id}");
    waitForOpen($page, '@admin-failed-post-dialog');
    $page->assertSeeIn('@admin-failed-post-content', 'Launch day');
    $page->keys('@admin-failed-post-dialog', 'Escape');
    waitForGone($page, '@admin-failed-post-dialog');

    $page->click("@admin-retry-post-{$post->id}");
    waitForGone($page, "@admin-failed-post-{$post->id}");
    waitFor($page, "@admin-failed-post-{$other->id}");
    waitForCondition($page, "new URLSearchParams(location.search).get('tab') === 'failed'");

    Queue::assertPushed(PublishToSocialPlatform::class, 1);
    expect($post->fresh()->status)->toBe(Status::Publishing);
    $page->assertNoJavaScriptErrors();
});

test('the causes filter picks one or more causes of the failed posts', function () {
    $this->actingAs(admin());
    $limited = adminBrowserFailedPost(['error_context' => ['category' => 'rate_limit']]);
    $timedOut = adminBrowserFailedPost(['error_context' => ['category' => 'timeout']]);
    $other = adminBrowserFailedPost(['error_context' => ['category' => 'server_error']]);

    $page = visit(route('admin.posts.index', ['tab' => 'failed']));

    waitFor($page, "@admin-failed-post-{$other->id}");
    $page->click('@admin-failed-category-filter');
    waitFor($page, '@admin-failed-category-option-rate_limit');
    $page->click('@admin-failed-category-option-rate_limit');
    waitForGone($page, "@admin-failed-post-{$other->id}");
    $page->click('@admin-failed-category-option-timeout');
    waitFor($page, "@admin-failed-post-{$timedOut->id}");
    waitFor($page, "@admin-failed-post-{$limited->id}");
    waitForGone($page, "@admin-failed-post-{$other->id}");
    waitForCondition($page, "location.search.includes('categories')");
    letPageRun($page, 500);
    waitForCount($page, '@admin-failed-posts [data-testid^="admin-failed-post-"]', 2);
    $page->assertNoJavaScriptErrors();
});

test('the failed list loads its next page on scroll and filters by network', function () {
    config(['app.pagination.default' => 2]);
    $this->actingAs(admin());
    $older = adminBrowserFailedPost(['publication_updated_at' => now()->subDays(3)]);
    adminBrowserFailedPost(['publication_updated_at' => now()->subDays(2)]);
    adminBrowserFailedPost(['publication_updated_at' => now()->subDay()]);
    $owner = workspaceOwner();
    $linkedin = SocialAccount::factory()->create(['workspace_id' => $owner->current_workspace_id, 'platform' => Platform::LinkedInPage]);
    $linkedinPost = Post::factory()->forAccount($linkedin)->failed()->create(['user_id' => $owner->id, 'publication_updated_at' => now()->subDays(4)]);
    $rows = '@admin-failed-posts [data-testid^="admin-failed-post-"]';

    $page = visit(route('admin.posts.index', ['tab' => 'failed']));

    waitForCount($page, $rows, 2);
    $page->script('window.scrollTo(0, document.body.scrollHeight)');
    waitFor($page, "@admin-failed-post-{$older->id}");

    $page->click('@admin-posts-network-filter');
    waitFor($page, '@admin-posts-network-option-linkedin');
    $page->click('@admin-posts-network-option-linkedin');
    waitForGone($page, "@admin-failed-post-{$older->id}");
    waitForCount($page, $rows, 1);
    waitFor($page, "@admin-failed-post-{$linkedinPost->id}");
    $page->assertNoJavaScriptErrors();
});

test('a cause on Insights opens the failed posts of that cause', function () {
    $this->actingAs(admin());
    $limited = adminBrowserFailedPost(['error_context' => ['category' => 'rate_limit'], 'publication_updated_at' => now()->subHour()]);
    $other = adminBrowserFailedPost(['error_context' => ['category' => 'server_error'], 'publication_updated_at' => now()->subHour()]);

    $page = visit(route('admin.posts.index'));

    waitFor($page, '@admin-publishing-categories-row-rate_limit');
    $page->click('@admin-publishing-categories-row-rate_limit');
    waitFor($page, "@admin-failed-post-{$limited->id}");
    waitForGone($page, "@admin-failed-post-{$other->id}");
    waitForCondition($page, "new URLSearchParams(location.search).get('tab') === 'failed'");
    $page->assertNoJavaScriptErrors();
});

test('a picked cause stays picked when the period changes', function () {
    $this->actingAs(admin());
    $limited = adminBrowserFailedPost(['error_context' => ['category' => 'rate_limit']]);
    $other = adminBrowserFailedPost(['error_context' => ['category' => 'server_error']]);

    $page = visit(route('admin.posts.index', ['tab' => 'insights', 'categories' => ['rate_limit']]));

    waitFor($page, '@insights-range-7d');
    $page->click('@insights-range-7d');
    waitForCondition($page, "new URLSearchParams(location.search).get('range') === '7d'");
    waitForCondition($page, "decodeURIComponent(location.search).includes('categories[0]=rate_limit')");

    $page->click('@admin-posts-tab-failed');
    waitFor($page, "@admin-failed-post-{$limited->id}");
    waitForGone($page, "@admin-failed-post-{$other->id}");
    $page->assertNoJavaScriptErrors();
});

test('retrying an Instagram post asks first whether the first comment is missing', function () {
    Queue::fake();
    $this->actingAs(admin());
    $owner = workspaceOwner();
    $instagram = SocialAccount::factory()->instagram()->create(['workspace_id' => $owner->current_workspace_id]);
    $post = Post::factory()->forAccount($instagram)->failed()->create(['user_id' => $owner->id]);
    $post->forceFill(['error_context' => [
        ThreadProgress::KEY => [['hash' => 'root', 'id' => 'published-media']],
        PublishCheckpoint::INSTAGRAM_COMMENT_PENDING => true,
    ]])->save();

    $page = visit(route('admin.posts.index', ['tab' => 'failed']));
    waitFor($page, "@admin-retry-post-{$post->id}");
    $page->click("@admin-retry-post-{$post->id}");
    waitForOpen($page, '@admin-retry-check-dialog');

    Queue::assertNotPushed(PublishToSocialPlatform::class);

    $page->click('@admin-retry-check-confirm');
    waitForGone($page, "@admin-failed-post-{$post->id}");

    Queue::assertPushed(PublishToSocialPlatform::class, 1);
    expect($post->fresh()->status)->toBe(Status::Publishing);
    $page->assertNoJavaScriptErrors();
});

test('retrying a post its network never confirmed asks first whether the post is missing there', function (array $errorContext, string $title) {
    Queue::fake();
    $this->actingAs(admin());
    $post = adminBrowserFailedPost();
    $post->forceFill(['error_context' => $errorContext])->save();

    $page = visit(route('admin.posts.index', ['tab' => 'failed']));
    waitFor($page, "@admin-retry-post-{$post->id}");
    $page->click("@admin-retry-post-{$post->id}");
    waitForOpen($page, '@admin-retry-check-dialog');
    $page->assertSeeIn('@admin-retry-check-dialog', $title);

    Queue::assertNotPushed(PublishToSocialPlatform::class);

    $page->click('@admin-retry-check-confirm');
    waitForGone($page, "@admin-failed-post-{$post->id}");

    Queue::assertPushed(PublishToSocialPlatform::class, 1);
    expect(app(RetryFailedPost::class)->check($post->fresh()))->toBeNull();
    $page->assertNoJavaScriptErrors();
})->with([
    'X' => [[PublishCheckpoint::X_CREATE_PENDING => ['segment' => 0]], 'Check the post on X'],
    'LinkedIn' => [[PublishCheckpoint::LINKEDIN_POST_PENDING => true], 'Check the post on LinkedIn'],
    'LinkedIn comment' => [[
        ThreadProgress::KEY => [['hash' => 'root', 'id' => 'urn:li:share:1']],
        PublishCheckpoint::LINKEDIN_COMMENT_PENDING => true,
    ], 'Check the comment on LinkedIn'],
]);
