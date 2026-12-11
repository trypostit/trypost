<?php

declare(strict_types=1);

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

    $page = visit(route('admin.posts.index', ['tab' => 'failed']));

    waitFor($page, "@admin-failed-post-{$post->id}");
    $page->click("@admin-view-post-{$post->id}");
    waitForOpen($page, '@admin-failed-post-dialog');
    $page->assertSeeIn('@admin-failed-post-content', 'Launch day');
    $page->keys('@admin-failed-post-dialog', 'Escape');
    waitForGone($page, '@admin-failed-post-dialog');

    $page->click("@admin-retry-post-{$post->id}");
    waitForGone($page, "@admin-failed-post-{$post->id}");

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
