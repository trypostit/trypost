<?php

declare(strict_types=1);

use App\Enums\Post\PublishStatus;
use App\Enums\Post\Status as PostStatus;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Social\ErrorCategory;
use App\Jobs\PublishPost;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Social\DailyPostingLimit;
use Illuminate\Support\Facades\Queue;

function failedLinkedInPost(SocialAccount $channel, string $userId, ErrorCategory $category, string $errorMessage): Post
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
    $this->limitMessage = __('posts.errors.daily_limit.channel', ['limit' => DailyPostingLimit::forChannel($this->channel), 'network' => Platform::LinkedIn->label()]);
});

test('a post failed for the daily limit shows its error with Edit and Publish now, and a content policy failure shows neither', function (): void {
    $limited = failedLinkedInPost($this->channel, $this->owner->id, ErrorCategory::DailyLimit, $this->limitMessage);
    $refused = failedLinkedInPost($this->channel, $this->owner->id, ErrorCategory::ContentPolicy, 'Content refused');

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

test('Publish now sends a post failed for the daily limit again', function (): void {
    $limited = failedLinkedInPost($this->channel, $this->owner->id, ErrorCategory::DailyLimit, $this->limitMessage);

    $this->actingAs($this->owner);
    $page = visit(route('app.posts.index', ['tab' => 'sent']));

    waitFor($page, "@post-publish-now-{$limited->id}");
    $page->click("@post-publish-now-{$limited->id}");
    waitForDatabase($page, fn () => $limited->refresh()->status === PostStatus::Publishing);

    expect($limited->refresh()->status)->toBe(PostStatus::Publishing);
    Queue::assertPushed(PublishPost::class, 1);
    $page->assertNoJavaScriptErrors();
});

test('the post details of a post failed for the daily limit offer Edit and Publish now', function (): void {
    $limited = failedLinkedInPost($this->channel, $this->owner->id, ErrorCategory::DailyLimit, $this->limitMessage);
    $refused = failedLinkedInPost($this->channel, $this->owner->id, ErrorCategory::ContentPolicy, 'Content refused');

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

test('saving an edit of a post failed for the daily limit schedules it again', function (): void {
    $limited = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->owner->id, 'content' => '<p>Launch day</p>']);
    $day = now('UTC')->addDays(2);

    $this->actingAs($this->owner);
    $page = visit(route('app.posts.index', ['tab' => 'sent']));

    waitFor($page, "@post-edit-{$limited->id}");
    $page->click("@post-edit-{$limited->id}");
    waitForOpen($page, '@post-composer-dialog');
    waitFor($page, "@composer-caption-{$this->channel->id}");
    $page->fill("@composer-caption-{$this->channel->id}", 'Launch day, take two')
        ->click('@composer-schedule-trigger');
    waitForState($page, '@composer-schedule-picker, @composer-schedule-custom', 'true');

    if (blank(elementsMap($page, '@composer-schedule-picker', 'true'))) {
        $page->click('@composer-schedule-custom');
    }

    waitFor($page, '@composer-schedule-picker');

    if (blank(elementsMap($page, "@composer-schedule-day-{$day->format('Y-m-d')}:not([data-outside-view])", 'true'))) {
        $page->click('@composer-schedule-calendar-next');
    }

    waitFor($page, "@composer-schedule-day-{$day->format('Y-m-d')}:not([data-outside-view])");
    $page->click("@composer-schedule-day-{$day->format('Y-m-d')}")
        ->fill('@composer-schedule-time-input', '1000')
        ->click('@composer-schedule-done')
        ->click('@composer-submit');
    waitForGone($page, '@post-composer-dialog');
    waitForDatabase($page, fn () => $limited->refresh()->status === PostStatus::Scheduled);

    expect($limited->refresh()->status)->toBe(PostStatus::Scheduled)
        ->and($limited->publish_status)->toBe(PublishStatus::Pending)
        ->and($limited->error_context)->toBeNull()
        ->and($limited->scheduled_at->toIso8601String())->toBe($day->setTime(10, 0)->toIso8601String())
        ->and($limited->content)->toContain('Launch day, take two');
    $page->assertNoJavaScriptErrors();
});

test('a post failed for the daily limit can be deleted from its card', function (): void {
    $limited = failedLinkedInPost($this->channel, $this->owner->id, ErrorCategory::DailyLimit, $this->limitMessage);

    $this->actingAs($this->owner);
    $page = visit(route('app.posts.index', ['tab' => 'sent']));

    waitFor($page, "@post-card-menu-{$limited->id}");
    $page->click("@post-card-menu-{$limited->id}");
    waitFor($page, "@post-delete-{$limited->id}");
    $page->click("@post-delete-{$limited->id}");
    waitFor($page, '@confirm-delete-action');
    $page->click('@confirm-delete-action');
    waitForGone($page, "@post-card-{$limited->id}");

    expect(Post::query()->whereKey($limited->id)->exists())->toBeFalse();
    $page->assertNoJavaScriptErrors();
});
