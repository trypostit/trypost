<?php

declare(strict_types=1);

use App\Enums\Post\Status as PostStatus;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Social\ErrorCategory;
use App\Jobs\PublishPost;
use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Queue;

function dailyLimitFailedLinkedInPost(SocialAccount $channel, string $userId, ErrorCategory $category, string $errorMessage): Post
{
    return Post::factory()->forAccount($channel)->failed()->create([
        'user_id' => $userId,
        'content' => '<p>Launch day</p>',
        'error_message' => $errorMessage,
        'error_context' => ['category' => $category->value],
    ]);
}

beforeEach(function (): void {
    Queue::fake();

    $this->owner = workspaceOwner();
    subscribeAccount($this->owner->account);
    connectAiTo($this->owner);
    $this->channel = SocialAccount::factory()->linkedin()->create(['workspace_id' => $this->owner->current_workspace_id, 'timezone' => 'UTC']);
    $this->limitMessage = __('posts.errors.daily_limit.channel', ['limit' => $this->channel->dailyPostingLimit(), 'network' => Platform::LinkedIn->label()]);
});

test('a post failed for the daily limit shows its error with Edit and Publish now, and a content policy failure shows neither', function () {
    $limited = dailyLimitFailedLinkedInPost($this->channel, $this->owner->id, ErrorCategory::DailyLimit, $this->limitMessage);
    $refused = dailyLimitFailedLinkedInPost($this->channel, $this->owner->id, ErrorCategory::ContentPolicy, 'Content refused');

    $this->actingAs($this->owner);
    $page = visit(route('app.posts.index', ['tab' => 'sent']));

    waitFor($page, "@post-edit-{$limited->id}");
    $page->assertVisible("@post-publish-now-{$limited->id}")
        ->assertMissing("@post-edit-{$refused->id}")
        ->assertMissing("@post-publish-now-{$refused->id}");

    $page->click("@post-status-{$limited->id}");
    waitForOpen($page, "@post-failure-{$limited->id}");
    $page->assertSeeIn("@post-failure-details-{$limited->id}", $this->limitMessage)
        ->assertSeeIn("@post-failure-reason-{$limited->id}", __('posts.publish.failure.categories.daily_limit'))
        ->assertMissing("@post-failure-details-label-{$limited->id}");

    $page->keys("@post-failure-{$limited->id}", 'Escape');
    waitForGone($page, "@post-failure-{$limited->id}");
    $page->click("@post-status-{$refused->id}");
    waitForOpen($page, "@post-failure-{$refused->id}");
    $page->assertVisible("@post-failure-details-label-{$refused->id}")
        ->assertSeeIn("@post-failure-details-{$refused->id}", 'Content refused');
    $page->keys("@post-failure-{$refused->id}", 'Escape');
    waitForGone($page, "@post-failure-{$refused->id}");

    $page->click("@post-edit-{$limited->id}");
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, "@composer-caption-{$this->channel->id}");

    $page->assertSeeIn('@composer-header', __('posts.edit.title'))
        ->assertNoJavaScriptErrors();
});

test('Publish now sends a post failed for the daily limit again', function () {
    $limited = dailyLimitFailedLinkedInPost($this->channel, $this->owner->id, ErrorCategory::DailyLimit, $this->limitMessage);

    $this->actingAs($this->owner);
    $page = visit(route('app.posts.index', ['tab' => 'sent']));

    waitFor($page, "@post-publish-now-{$limited->id}");
    $page->click("@post-publish-now-{$limited->id}");
    waitForDatabase($page, fn () => $limited->refresh()->status === PostStatus::Publishing);

    expect($limited->refresh()->status)->toBe(PostStatus::Publishing);
    Queue::assertPushed(PublishPost::class, 1);
    $page->assertNoJavaScriptErrors();
});

test('the post details of a post failed for the daily limit offer Edit and Publish now', function () {
    $limited = dailyLimitFailedLinkedInPost($this->channel, $this->owner->id, ErrorCategory::DailyLimit, $this->limitMessage);
    $refused = dailyLimitFailedLinkedInPost($this->channel, $this->owner->id, ErrorCategory::ContentPolicy, 'Content refused');

    $this->actingAs($this->owner);
    $page = visit(route('app.posts.board'))->resize(1280, 900);

    $page->click("@board-card-open-{$refused->id}");
    waitForOpen($page, "@post-details-{$refused->id}");
    $page->assertMissing("@post-details-edit-{$refused->id}")
        ->assertMissing("@post-details-publish-now-{$refused->id}")
        ->assertNoJavaScriptErrors();

    $page = visit(route('app.posts.board'))->resize(1280, 900);
    $page->click("@board-card-open-{$limited->id}");
    waitForOpen($page, "@post-details-{$limited->id}");
    $page->assertVisible("@post-details-edit-{$limited->id}")
        ->assertVisible("@post-details-publish-now-{$limited->id}")
        ->assertNoJavaScriptErrors();
});
