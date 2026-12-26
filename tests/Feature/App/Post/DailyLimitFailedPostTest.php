<?php

declare(strict_types=1);

use App\Actions\Post\RetryFailedPost;
use App\Enums\Post\DailyLimit;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\RecurrenceFrequency;
use App\Enums\Post\RetryOutcome;
use App\Enums\Post\ScheduleAction;
use App\Enums\Post\ScheduleMode;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status as SocialAccountStatus;
use App\Exceptions\Social\ErrorCategory;
use App\Jobs\PublishPost;
use App\Jobs\PublishToSocialPlatform;
use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Post\PublishPostTool;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Social\InstagramPublisher;
use App\Services\Social\LinkedInPagePublisher;
use App\Services\Social\LinkedInPublisher;
use App\Services\Social\ThreadsPublisher;
use App\Services\Social\TikTokPublisher;
use App\Services\Social\XPublisher;
use App\Support\ChannelPermissions;
use App\Support\PostingSchedule;
use App\Support\Social\DailyPostingLimit;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();
    $this->travelTo(now()->startOfMinute());

    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->user->account_id, 'user_id' => $this->user->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);

    $this->channel = SocialAccount::factory()->linkedin()->create([
        'workspace_id' => $this->workspace->id,
        'timezone' => 'UTC',
        'posting_schedule' => PostingSchedule::empty()
            ->withTime(0, '09:00')->withTime(1, '09:00')->withTime(2, '09:00')->withTime(3, '09:00')
            ->withTime(4, '09:00')->withTime(5, '09:00')->withTime(6, '09:00'),
    ]);
});

function dailyLimitExpectPublicationPending(Post $post): void
{
    expect($post->publish_status)->toBe(PublishStatus::Pending)
        ->and($post->error_message)->toBeNull()
        ->and($post->error_context)->toBeNull()
        ->and($post->retry_at)->toBeNull();
}

test('a limit-failed post can be rescheduled', function (): void {
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();
    $tomorrow = now()->addDay()->toIso8601String();

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => ScheduleAction::Reschedule->value, 'scheduled_at' => $tomorrow])
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('flash.banner');

    $post->refresh();

    expect($post->status)->toBe(PostStatus::Scheduled)
        ->and($post->scheduled_at->toIso8601String())->toBe($tomorrow);
    dailyLimitExpectPublicationPending($post);
});

test('a limit-failed post can be retried with Publish now and publishes', function (): void {
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => ScheduleAction::PublishNow->value])
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('flash.banner');

    $post->refresh();

    expect($post->status)->toBe(PostStatus::Publishing);
    dailyLimitExpectPublicationPending($post);
    Queue::assertPushed(PublishPost::class);

    $publisher = Mockery::mock(LinkedInPublisher::class);
    $publisher->shouldReceive('publish')->once()->andReturn(['id' => 'live-1', 'url' => 'https://example.test/live-1']);
    app()->instance(LinkedInPublisher::class, $publisher);

    (new PublishToSocialPlatform($post))->handle();

    expect($post->fresh()->status)->toBe(PostStatus::Published)
        ->and($post->fresh()->publish_status)->toBe(PublishStatus::Published);
});

test('a limit-failed post can be added to the queue', function (): void {
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => ScheduleAction::QueueNext->value])
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('flash.banner');

    $post->refresh();

    expect($post->status)->toBe(PostStatus::Scheduled)
        ->and($post->schedule_mode)->toBe(ScheduleMode::Queue)
        ->and($post->scheduled_at->isFuture())->toBeTrue();
    dailyLimitExpectPublicationPending($post);
});

test('a limit-failed post saved as a draft no longer carries the failure', function (): void {
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => ScheduleAction::Draft->value])
        ->assertSessionHasNoErrors();

    $post->refresh();

    expect($post->status)->toBe(PostStatus::Draft);
    dailyLimitExpectPublicationPending($post);
});

test('a limit-failed post can be edited in the composer and deleted', function (): void {
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();
    $tomorrow = now()->addDay()->toIso8601String();

    $this->actingAs($this->user)
        ->get(route('app.posts.edit', $post))
        ->assertRedirect(route('app.posts.index', ['edit' => $post->id]));

    $this->actingAs($this->user)
        ->put(route('app.posts.update', $post), [
            'status' => PostStatus::Scheduled->value,
            'scheduled_at' => $tomorrow,
            'content' => 'An edited caption',
            'content_type' => ContentType::LinkedInPost->value,
        ])
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('flash.banner');

    $post->refresh();

    expect($post->status)->toBe(PostStatus::Scheduled)
        ->and($post->content)->toContain('An edited caption');
    dailyLimitExpectPublicationPending($post);

    $failedAgain = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();

    $this->actingAs($this->user)
        ->delete(route('app.posts.destroy', $failedAgain))
        ->assertSessionMissing('flash.banner');

    expect(Post::query()->find($failedAgain->id))->toBeNull();
});

test('a limit-failed post sent for approval goes back to pending so it publishes once approved', function (): void {
    $member = workspaceMember($this->workspace, 'approval');
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $member->id, 'content' => 'A caption'])->refresh();

    $this->actingAs($member)
        ->put(route('app.posts.schedule.update', $post), ['action' => ScheduleAction::Reschedule->value, 'scheduled_at' => now()->addDay()->toIso8601String()])
        ->assertSessionHasNoErrors();

    $post->refresh();

    expect($post->status)->toBe(PostStatus::PendingApproval);
    dailyLimitExpectPublicationPending($post);
});

test('other failed posts stay locked', function (): void {
    $post = Post::factory()->forAccount($this->channel)->failed()->create([
        'user_id' => $this->user->id,
        'content' => 'A caption',
        'scheduled_at' => now()->subHour(),
        'schedule_mode' => ScheduleMode::Custom,
        'error_context' => ['category' => ErrorCategory::ContentPolicy->value, 'failed_at' => now()->subHour()->toIso8601String()],
    ])->refresh();

    $this->actingAs($this->user)
        ->put(route('app.posts.update', $post), [
            'status' => PostStatus::Scheduled->value,
            'scheduled_at' => now()->addDay()->toIso8601String(),
            'content' => 'An edited caption',
            'content_type' => ContentType::LinkedInPost->value,
        ])
        ->assertSessionHas('flash.banner', __('posts.flash.cannot_edit_finalized'));

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => ScheduleAction::PublishNow->value])
        ->assertSessionHas('flash.banner', __('posts.flash.cannot_edit_finalized'));

    $this->actingAs($this->user)
        ->delete(route('app.posts.destroy', $post))
        ->assertSessionHas('flash.bannerStyle', 'danger');

    $post->refresh();

    expect($post->status)->toBe(PostStatus::Failed)
        ->and($post->publish_status)->toBe(PublishStatus::Failed)
        ->and($post->content)->toBe('A caption');
    Queue::assertNotPushed(PublishPost::class);
});

function dailyLimitFailedXThread(object $test): Post
{
    $channel = SocialAccount::factory()->x()->create(['workspace_id' => $test->workspace->id, 'username' => 'testuser']);

    return Post::factory()->forAccount($channel, ContentType::XPost)->failed()->create([
        'user_id' => $test->user->id,
        'content' => 'Hello from X!',
        'meta' => ['thread_replies' => ['Second']],
        'scheduled_at' => now()->subHour(),
        'schedule_mode' => ScheduleMode::Custom,
    ])->refresh();
}

test('a retried X thread with a live root publishes the rest on a channel at its daily limit', function (): void {
    $post = dailyLimitFailedXThread($this);
    config()->set('trypost.platforms.x.daily_post_limit', 1);
    Post::factory()->forAccount($post->socialAccount)->published()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);
    Http::fake([config('trypost.platforms.x.api').'/tweets' => Http::sequence()
        ->push(['data' => ['id' => '100']], 201)
        ->push(['title' => 'Forbidden', 'detail' => 'Not allowed', 'status' => 403], 403)
        ->push(['data' => ['id' => '101']], 201)]);
    rescue(fn () => (new XPublisher)->publish($post->fresh()), report: false);
    $threadProgress = data_get($post->fresh()->error_context, ThreadProgress::KEY);
    $post->writePublication([
        'publish_status' => PublishStatus::Failed,
        'error_context' => [ThreadProgress::KEY => $threadProgress, 'category' => ErrorCategory::InsufficientBalance->value],
    ]);

    $this->actingAs($this->user)
        ->post(route('app.posts.retry.store', $post))
        ->assertSessionHasNoErrors();

    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->status)->toBe(PostStatus::Published)
        ->and($post->fresh()->platform_post_id)->toBe('100');
    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request): bool => $request->data() === ['text' => 'Second', 'reply' => ['in_reply_to_tweet_id' => '100']]);
});

test('a retried TikTok post TikTok already accepted resumes on a channel at its daily limit', function (): void {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $channel = SocialAccount::factory()->tiktok()->create(['workspace_id' => $this->workspace->id]);
    Post::factory()->forAccount($channel)->published()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);
    $post = Post::factory()->forAccount($channel)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => [PublishCheckpoint::TIKTOK_PUBLISH_ID => 'publish-1', 'category' => ErrorCategory::Timeout->value],
    ]);
    $publisher = Mockery::mock(TikTokPublisher::class);
    $publisher->shouldReceive('publish')->once()->andReturn(['id' => 'live-1', 'url' => 'https://example.test/live-1']);
    app()->instance(TikTokPublisher::class, $publisher);

    expect(app(RetryFailedPost::class)->execute($post))->toBe(RetryOutcome::Queued);

    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->status)->toBe(PostStatus::Published);
});

test('a retried Threads post already live resumes on a channel at its daily limit without being counted', function (): void {
    config()->set('trypost.platforms.threads.daily_post_limit', 1);
    $channel = SocialAccount::factory()->threads()->create(['workspace_id' => $this->workspace->id]);
    Post::factory()->forAccount($channel)->published()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);
    $post = Post::factory()->forAccount($channel)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => [
            PublishCheckpoint::THREADS_WORKFLOW => ['segment' => 'segment-key', 'stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container', 'media_id' => 'published-media'],
            'category' => ErrorCategory::Timeout->value,
        ],
    ]);
    $publisher = Mockery::mock(ThreadsPublisher::class);
    $publisher->shouldReceive('publish')->once()->andReturnUsing(function (Post $publishing): array {
        expect(data_get($publishing->fresh()->error_context, PublishCheckpoint::DAILY_LIMIT_CHECKED_AT))->toBeNull();

        return ['id' => 'published-media', 'url' => 'https://example.test/published-media'];
    });
    app()->instance(ThreadsPublisher::class, $publisher);

    expect(app(RetryFailedPost::class)->execute($post))->toBe(RetryOutcome::Queued);

    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->status)->toBe(PostStatus::Published);
});

test('a daily limit failure on a post that already reached the network stays locked and cannot take a queue slot', function (array $checkpoint): void {
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();
    $post->writePublication(['error_context' => [...$post->error_context, ...$checkpoint]]);
    $post->refresh();

    expect($post->isFailedForDailyLimit())->toBeFalse();

    $this->actingAs($this->user)
        ->put(route('app.posts.update', $post), [
            'status' => PostStatus::Scheduled->value,
            'scheduled_at' => now()->addDay()->toIso8601String(),
            'content' => 'An edited caption',
            'content_type' => ContentType::LinkedInPost->value,
        ])
        ->assertSessionHas('flash.banner', __('posts.flash.cannot_edit_finalized'));

    $this->actingAs($this->user)
        ->delete(route('app.posts.destroy', $post))
        ->assertSessionHas('flash.bannerStyle', 'danger');

    $this->actingAs($this->user)
        ->put(route('app.channels.queue.slot', $this->channel), ['post_id' => $post->id, 'slot_at' => now('UTC')->addDays(2)->setTime(9, 0)->toIso8601String()])
        ->assertSessionHasErrors(['slot_at' => __('posts.errors.queue_order_stale')]);

    expect($post->fresh()->status)->toBe(PostStatus::Failed)
        ->and($post->fresh()->content)->toBe('A caption');
})->with([
    'a live thread root' => [[ThreadProgress::KEY => [['id' => 'live-root', 'hash' => 'abc']]]],
    'a TikTok publish id' => [[PublishCheckpoint::TIKTOK_PUBLISH_ID => 'publish-1']],
    'a published Instagram container' => [[PublishCheckpoint::INSTAGRAM_WORKFLOW => ['stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container', 'media_id' => 'published-media']]],
    'an Instagram container whose publish went unanswered' => [[PublishCheckpoint::INSTAGRAM_WORKFLOW => ['stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container', PublishCheckpoint::PUBLISH_SENT => true]]],
    'a Threads container whose publish went unanswered' => [[PublishCheckpoint::THREADS_WORKFLOW => ['segment' => 'segment-key', 'stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container', PublishCheckpoint::PUBLISH_SENT => true]]],
    'an Instagram container written before the publish mark' => [[PublishCheckpoint::INSTAGRAM_WORKFLOW => ['stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container']]],
    'a Threads container written before the publish mark' => [[PublishCheckpoint::THREADS_WORKFLOW => ['segment' => 'segment-key', 'stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container']]],
    'a published Threads post' => [[PublishCheckpoint::THREADS_WORKFLOW => ['segment' => 'segment-key', 'stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container', 'media_id' => 'published-media']]],
    'an unanswered X create' => [[PublishCheckpoint::X_CREATE_PENDING => ['segment' => 0, 'hash' => 'abc', 'key' => 'x-post:key:0']]],
    'an unanswered Instagram comment' => [[PublishCheckpoint::INSTAGRAM_COMMENT_PENDING => true]],
    'an unanswered Pinterest Pin' => [[PublishCheckpoint::PINTEREST_PIN_PENDING => true]],
]);

test('Publish now, the queue and draft refuse a limit-failed post that may be live', function (ScheduleAction $action): void {
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();
    $post->writePublication(['error_context' => [...$post->error_context, PublishCheckpoint::X_CREATE_PENDING => ['segment' => 0, 'hash' => 'abc', 'key' => 'x-post:key:0']]]);

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => $action->value])
        ->assertSessionHas('flash.banner', __('posts.flash.cannot_edit_finalized'));

    expect($post->fresh()->status)->toBe(PostStatus::Failed)
        ->and($post->fresh()->schedule_mode)->toBe(ScheduleMode::Custom)
        ->and(PublishCheckpoint::mayHaveReachedNetwork($post->fresh()->error_context))->toBeTrue();
    Queue::assertNotPushed(PublishPost::class);
})->with([
    'Publish now' => [ScheduleAction::PublishNow],
    'add to the queue' => [ScheduleAction::QueueNext],
    'save as draft' => [ScheduleAction::Draft],
]);

function dailyLimitFailedInstagramPost(object $test, array $workflow): Post
{
    $channel = SocialAccount::factory()->instagram()->create([
        'workspace_id' => $test->workspace->id,
        'platform_user_id' => 'ig_123456789',
        'token_expires_at' => now()->addDays(60),
    ]);

    $post = Post::factory()->forAccount($channel, ContentType::InstagramFeed)->failed()->create([
        'user_id' => $test->user->id,
        'content' => 'The old caption',
        'scheduled_at' => now()->subHour(),
        'schedule_mode' => ScheduleMode::Custom,
    ]);
    $photo = Media::factory()->ownedByPost($post)->create(['meta' => ['width' => 1080, 'height' => 1080]]);
    $post->forceFill([
        'media' => [['id' => $photo->id, 'path' => $photo->path, 'url' => $photo->url, 'type' => 'image', 'mime_type' => 'image/jpeg', 'meta' => ['width' => 1080, 'height' => 1080]]],
        'error_context' => [
            PublishCheckpoint::INSTAGRAM_WORKFLOW => $workflow,
            'category' => ErrorCategory::DailyLimit->value,
            DailyPostingLimit::FAILURE_LIMIT_KEY => DailyLimit::Channel->value,
            DailyPostingLimit::FAILURE_CAP_KEY => 50,
            'failed_at' => now()->toIso8601String(),
        ],
    ])->save();

    return $post->refresh();
}

test('a retried Instagram post whose publish went unanswered resumes its container on a channel at its daily limit, never a new one', function (): void {
    config()->set('trypost.platforms.instagram.daily_post_limit', 1);
    $post = dailyLimitFailedInstagramPost($this, ['stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'sent-container']);
    $post->writePublication(['error_context' => [
        PublishCheckpoint::INSTAGRAM_WORKFLOW => ['stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'sent-container', PublishCheckpoint::PUBLISH_SENT => true],
        'category' => ErrorCategory::PlatformUnavailable->value,
    ]]);
    Post::factory()->forAccount($post->socialAccount)->published()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);
    $graph = Platform::Instagram->graphApiUrl();
    Http::fake(["{$graph}/sent-container?*" => Http::response(['status_code' => 'PUBLISHED'])]);

    expect($post->fresh()->isFailedForDailyLimit())->toBeFalse()
        ->and(app(RetryFailedPost::class)->execute($post->fresh()))->toBe(RetryOutcome::Queued);

    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->status)->toBe(PostStatus::Published)
        ->and($post->fresh()->platform_post_id)->toBe('sent-container');
    Http::assertNotSent(fn (Request $request): bool => $request->url() === "{$graph}/ig_123456789/media");
});

test('a limit-failed Instagram post whose container was still processing can be sent again', function (): void {
    $post = dailyLimitFailedInstagramPost($this, ['stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'processing-container', PublishCheckpoint::PUBLISH_SENT => false]);

    expect($post->isFailedForDailyLimit())->toBeTrue();
});

test('an edited limit-failed Instagram post builds a new container with its new caption', function (): void {
    $post = dailyLimitFailedInstagramPost($this, ['stage' => 'carousel_children', 'child_container_ids' => ['old-container'], 'processing_child_container_ids' => []]);

    $this->actingAs($this->user)
        ->put(route('app.posts.update', $post), [
            'status' => PostStatus::Publishing->value,
            'content' => 'The new caption',
            'content_type' => ContentType::InstagramFeed->value,
            'media' => $post->media,
        ])
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('flash.banner');

    expect($post->fresh()->error_context)->toBeNull();

    $graph = Platform::Instagram->graphApiUrl();
    Http::fake([
        "{$graph}/ig_123456789/media" => Http::response(['id' => 'new-container']),
        "{$graph}/new-container?*" => Http::response(['status_code' => 'FINISHED']),
        "{$graph}/ig_123456789/media_publish" => Http::response(['id' => 'published-media']),
        "{$graph}/published-media?*" => Http::response(['permalink' => 'https://www.instagram.com/p/PUBLISHED/']),
    ]);

    expect((new InstagramPublisher)->publish($post->fresh()))->toMatchArray(['id' => 'published-media']);
    Http::assertSent(fn (Request $request): bool => $request->url() === "{$graph}/ig_123456789/media" && $request['caption'] === 'The new caption');
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'old-container') || data_get($request->data(), 'creation_id') === 'old-container');
});

function failedThreadsPost(object $test, string $stage = PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, ErrorCategory $category = ErrorCategory::DailyLimit, array $workflow = []): Post
{
    $channel = SocialAccount::factory()->threads()->create([
        'workspace_id' => $test->workspace->id,
        'platform_user_id' => '123456789',
        'token_expires_at' => now()->addDays(60),
    ]);

    return Post::factory()->forAccount($channel, ContentType::ThreadsPost)->failed()->create([
        'user_id' => $test->user->id,
        'content' => 'Hello from Threads!',
        'scheduled_at' => now()->subHour(),
        'schedule_mode' => ScheduleMode::Custom,
        'error_context' => [
            PublishCheckpoint::THREADS_WORKFLOW => [
                'segment' => PublishCheckpoint::threadsSegment(ThreadProgress::hash('Hello from Threads!'), []),
                'stage' => $stage,
                'container_id' => 'container-1',
                'child_container_ids' => ['container-1'],
                ...$workflow,
            ],
            'category' => $category->value,
            DailyPostingLimit::FAILURE_LIMIT_KEY => DailyLimit::Channel->value,
            DailyPostingLimit::FAILURE_CAP_KEY => 250,
        ],
    ])->refresh();
}

function fakeThreadsForDailyLimitResume(): void
{
    $base = config('trypost.platforms.threads.graph_api');
    Http::fake([
        "{$base}/container-1*" => Http::response(['status' => 'FINISHED']),
        "{$base}/container-2*" => Http::response(['status' => 'FINISHED']),
        "{$base}/123456789/threads" => Http::response(['id' => 'container-2']),
        "{$base}/123456789/threads_publish" => Http::response(['id' => 'post-1']),
        "{$base}/post-1*" => Http::response(['permalink' => 'https://www.threads.net/@testuser/post/ABC']),
    ]);
}

test('a retried Threads post whose publish went unanswered publishes the container it already made on a channel at its daily limit', function (): void {
    config()->set('trypost.platforms.threads.daily_post_limit', 1);
    $post = failedThreadsPost($this, category: ErrorCategory::PlatformUnavailable, workflow: [PublishCheckpoint::PUBLISH_SENT => true]);
    Post::factory()->forAccount($post->socialAccount)->published()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);
    fakeThreadsForDailyLimitResume();

    expect($post->isFailedForDailyLimit())->toBeFalse()
        ->and(app(RetryFailedPost::class)->execute($post))->toBe(RetryOutcome::Queued);

    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->status)->toBe(PostStatus::Published);
    Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'creation_id') === 'container-1');
    Http::assertNotSent(fn (Request $request): bool => $request->url() === config('trypost.platforms.threads.graph_api').'/123456789/threads');
});

test('an edited limit-failed Threads post makes a new container with its new text', function (): void {
    $post = failedThreadsPost($this, 'carousel_children');
    fakeThreadsForDailyLimitResume();

    $this->actingAs($this->user)
        ->put(route('app.posts.update', $post), [
            'status' => PostStatus::Publishing->value,
            'content' => 'An edited caption',
            'content_type' => ContentType::ThreadsPost->value,
        ])
        ->assertSessionHasNoErrors();

    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->status)->toBe(PostStatus::Published);
    Http::assertSent(fn (Request $request): bool => $request->url() === config('trypost.platforms.threads.graph_api').'/123456789/threads'
        && data_get($request->data(), 'text') === 'An edited caption');
    Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'creation_id') === 'container-2');
});

test('Publish now while the channel is still at its limit fails again, and can be tried once more', function (): void {
    config()->set('trypost.platforms.linkedin.daily_post_limit', 1);
    Post::factory()->forAccount($this->channel)->published()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();
    $publisher = Mockery::mock(LinkedInPublisher::class);
    $publisher->shouldNotReceive('publish');
    app()->instance(LinkedInPublisher::class, $publisher);

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => ScheduleAction::PublishNow->value])
        ->assertSessionHasNoErrors();
    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->isFailedForDailyLimit())->toBeTrue()
        ->and(data_get($post->fresh()->error_context, DailyPostingLimit::FAILURE_LIMIT_KEY))->toBe(DailyLimit::Channel->value);

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => ScheduleAction::PublishNow->value])
        ->assertSessionHasNoErrors();

    expect($post->fresh()->status)->toBe(PostStatus::Publishing);
    dailyLimitExpectPublicationPending($post->fresh());
});

test('a limit-failed post a member sends with Publish now waits for approval and publishes once approved', function (): void {
    $member = workspaceMember($this->workspace, 'approval');
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $member->id, 'content' => 'A caption'])->refresh();
    $publisher = Mockery::mock(LinkedInPublisher::class);
    $publisher->shouldReceive('publish')->once()->andReturn(['id' => 'live-1', 'url' => 'https://example.test/live-1']);
    app()->instance(LinkedInPublisher::class, $publisher);

    $this->actingAs($member)
        ->put(route('app.posts.schedule.update', $post), ['action' => ScheduleAction::PublishNow->value])
        ->assertSessionHasNoErrors();

    expect($post->fresh()->status)->toBe(PostStatus::PendingApproval);
    dailyLimitExpectPublicationPending($post->fresh());

    $this->actingAs($this->user)
        ->put(route('app.posts.approve', $post), ['publish_now' => true])
        ->assertSessionHasNoErrors();

    expect($post->fresh()->approved_by)->toBe($this->user->id);
    Queue::assertPushed(PublishPost::class);

    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->status)->toBe(PostStatus::Published);
});

test('a limit-failed post a member publishes through MCP waits for approval', function (): void {
    $member = workspaceMember($this->workspace, 'approval');
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $member->id, 'content' => 'A caption'])->refresh();

    TryPostServer::actingAs($member)->tool(PublishPostTool::class, ['post_id' => $post->id])->assertOk();

    expect($post->fresh()->status)->toBe(PostStatus::PendingApproval);
    dailyLimitExpectPublicationPending($post->fresh());
});

test('a limit-failed post dropped on a free queue slot takes it as a queue post', function (): void {
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();
    $slot = now('UTC')->addDays(2)->setTime(9, 0);

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => ScheduleAction::Reschedule->value, 'scheduled_at' => $slot->toIso8601String(), 'queue_slot' => true])
        ->assertSessionHasNoErrors();

    $post->refresh();

    expect($post->status)->toBe(PostStatus::Scheduled)
        ->and($post->schedule_mode)->toBe(ScheduleMode::Queue)
        ->and($post->scheduled_at->toIso8601String())->toBe($slot->toIso8601String());
    dailyLimitExpectPublicationPending($post);
});

test('a limit-failed post moved to the top of the queue becomes a queue post', function (): void {
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => ScheduleAction::QueueTop->value])
        ->assertSessionHasNoErrors();

    $post->refresh();

    expect($post->status)->toBe(PostStatus::Scheduled)
        ->and($post->schedule_mode)->toBe(ScheduleMode::Queue);
    dailyLimitExpectPublicationPending($post);
});

test('sending a limit-failed recurring post again schedules no extra occurrence', function (): void {
    config()->set('trypost.platforms.linkedin.daily_post_limit', 1);
    $sent = Post::factory()->forAccount($this->channel)->published()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);
    $post = Post::factory()->forAccount($this->channel)->create([
        'user_id' => $this->user->id,
        'content' => 'A weekly caption',
        'status' => PostStatus::Publishing,
        'publish_status' => PublishStatus::Pending,
        'scheduled_at' => now()->subMinute(),
        'schedule_mode' => ScheduleMode::Custom,
        'scheduled_before_media_checks' => true,
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 3,
    ]);
    $publisher = Mockery::mock(LinkedInPublisher::class);
    $publisher->shouldReceive('publish')->once()->andReturn(['id' => 'live-1', 'url' => 'https://example.test/live-1']);
    app()->instance(LinkedInPublisher::class, $publisher);

    (new PublishToSocialPlatform($post))->handle();

    expect($post->fresh()->isFailedForDailyLimit())->toBeTrue();
    $occurrences = Post::query()->whereKeyNot([$post->id, $sent->id])->count();

    $sent->forceFill(['submitted_at' => now()->subDays(2), 'published_at' => now()->subDays(2)])->save();
    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => ScheduleAction::PublishNow->value])
        ->assertSessionHasNoErrors();
    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->status)->toBe(PostStatus::Published)
        ->and($occurrences)->toBe(1)
        ->and(Post::query()->whereKeyNot([$post->id, $sent->id])->count())->toBe($occurrences);
});

test('a limit-failed post follows its channel reconnected as the other variant of the network and publishes', function (Platform $from, Platform $to, ContentType $type, ContentType $movedType, string $publisherClass): void {
    $channel = SocialAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'platform' => $from,
        'platform_user_id' => 'same-identity',
        'scopes' => ChannelPermissions::requestedScopes($from),
    ]);
    $post = Post::factory()->forAccount($channel, $type)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption']);
    $photo = Media::factory()->ownedByPost($post)->create(['meta' => ['width' => 1080, 'height' => 1080]]);
    $post->forceFill(['media' => [['id' => $photo->id, 'path' => $photo->path, 'url' => $photo->url, 'type' => 'image', 'mime_type' => 'image/jpeg', 'meta' => ['width' => 1080, 'height' => 1080]]]])->save();
    $post->refresh();
    $live = Post::factory()->forAccount($channel, $type)->failedForDailyLimit()->create(['user_id' => $this->user->id])->refresh();
    $live->writePublication(['error_context' => [...$live->error_context, ThreadProgress::KEY => [['id' => 'live-root', 'hash' => 'abc']]]]);
    $otherFailure = Post::factory()->forAccount($channel, $type)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => ['category' => ErrorCategory::ContentPolicy->value],
    ]);

    SocialAccount::connectIdentity($this->workspace, $to, 'same-identity', ['status' => SocialAccountStatus::Connected, 'scopes' => ChannelPermissions::requestedScopes($to)], $channel);

    expect($post->fresh()->platform)->toBe($to)
        ->and($post->fresh()->content_type)->toBe($movedType)
        ->and($live->fresh()->platform)->toBe($from)
        ->and($otherFailure->fresh()->platform)->toBe($from);

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => ScheduleAction::PublishNow->value])
        ->assertSessionHasNoErrors();
    $publisher = Mockery::mock($publisherClass);
    $publisher->shouldReceive('publish')->once()->andReturn(['id' => 'live-1', 'url' => 'https://example.test/live-1']);
    app()->instance($publisherClass, $publisher);

    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->status)->toBe(PostStatus::Published)
        ->and($post->fresh()->platform)->toBe($to);
})->with([
    'Instagram Login to Instagram via Facebook' => [Platform::Instagram, Platform::InstagramFacebook, ContentType::InstagramFeed, ContentType::InstagramFeed, InstagramPublisher::class],
    'a LinkedIn profile to its page' => [Platform::LinkedIn, Platform::LinkedInPage, ContentType::LinkedInPost, ContentType::LinkedInPagePost, LinkedInPagePublisher::class],
]);
