<?php

declare(strict_types=1);

use App\Enums\Post\DailyLimit;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\ScheduleMode;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Social\ErrorCategory;
use App\Jobs\PublishPost;
use App\Jobs\PublishToSocialPlatform;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Social\InstagramPublisher;
use App\Services\Social\LinkedInPublisher;
use App\Services\Social\XPublisher;
use App\Support\PostingSchedule;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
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

function dailyLimitFailedPost(SocialAccount $channel, User $user, string $category = 'daily_limit'): Post
{
    return Post::factory()->forAccount($channel)->failed()->create([
        'user_id' => $user->id,
        'content' => 'A caption',
        'scheduled_at' => now()->subHour(),
        'schedule_mode' => ScheduleMode::Custom,
        'error_context' => [
            'category' => $category,
            'daily_limit' => DailyLimit::Channel->value,
            'limit' => 50,
            'failed_at' => now()->subHour()->toIso8601String(),
        ],
    ])->refresh();
}

function expectPublicationReset(Post $post): void
{
    expect($post->publish_status)->toBe(PublishStatus::Pending)
        ->and($post->error_message)->toBeNull()
        ->and($post->error_context)->toBeNull()
        ->and($post->retry_at)->toBeNull();
}

test('a limit-failed post can be rescheduled', function () {
    $post = dailyLimitFailedPost($this->channel, $this->user);
    $tomorrow = now()->addDay()->toIso8601String();

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => 'reschedule', 'scheduled_at' => $tomorrow])
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('flash.banner');

    $post->refresh();

    expect($post->status)->toBe(PostStatus::Scheduled)
        ->and($post->scheduled_at->toIso8601String())->toBe($tomorrow);
    expectPublicationReset($post);
});

test('a limit-failed post can be retried with Publish now and publishes', function () {
    $post = dailyLimitFailedPost($this->channel, $this->user);

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => 'publish_now'])
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('flash.banner');

    $post->refresh();

    expect($post->status)->toBe(PostStatus::Publishing);
    expectPublicationReset($post);
    Queue::assertPushed(PublishPost::class);

    $publisher = Mockery::mock(LinkedInPublisher::class);
    $publisher->shouldReceive('publish')->once()->andReturn(['id' => 'live-1', 'url' => 'https://example.test/live-1']);
    app()->instance(LinkedInPublisher::class, $publisher);

    (new PublishToSocialPlatform($post))->handle();

    expect($post->fresh()->status)->toBe(PostStatus::Published)
        ->and($post->fresh()->publish_status)->toBe(PublishStatus::Published);
});

test('a limit-failed post can be added to the queue', function () {
    $post = dailyLimitFailedPost($this->channel, $this->user);

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => 'queue_next'])
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('flash.banner');

    $post->refresh();

    expect($post->status)->toBe(PostStatus::Scheduled)
        ->and($post->schedule_mode)->toBe(ScheduleMode::Queue)
        ->and($post->scheduled_at->isFuture())->toBeTrue();
    expectPublicationReset($post);
});

test('a limit-failed post saved as a draft no longer carries the failure', function () {
    $post = dailyLimitFailedPost($this->channel, $this->user);

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => 'draft'])
        ->assertSessionHasNoErrors();

    $post->refresh();

    expect($post->status)->toBe(PostStatus::Draft);
    expectPublicationReset($post);
});

test('a limit-failed post can be edited in the composer and deleted', function () {
    $post = dailyLimitFailedPost($this->channel, $this->user);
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
    expectPublicationReset($post);

    $failedAgain = dailyLimitFailedPost($this->channel, $this->user);

    $this->actingAs($this->user)
        ->delete(route('app.posts.destroy', $failedAgain))
        ->assertSessionMissing('flash.banner');

    expect(Post::query()->find($failedAgain->id))->toBeNull();
});

test('a limit-failed post sent for approval is reset so it publishes once approved', function () {
    $member = workspaceMember($this->workspace, 'approval');
    $post = dailyLimitFailedPost($this->channel, $member);

    $this->actingAs($member)
        ->put(route('app.posts.schedule.update', $post), ['action' => 'reschedule', 'scheduled_at' => now()->addDay()->toIso8601String()])
        ->assertSessionHasNoErrors();

    $post->refresh();

    expect($post->status)->toBe(PostStatus::PendingApproval);
    expectPublicationReset($post);
});

test('other failed posts stay locked', function () {
    $post = dailyLimitFailedPost($this->channel, $this->user, ErrorCategory::ContentPolicy->value);

    $this->actingAs($this->user)
        ->put(route('app.posts.update', $post), [
            'status' => PostStatus::Scheduled->value,
            'scheduled_at' => now()->addDay()->toIso8601String(),
            'content' => 'An edited caption',
            'content_type' => ContentType::LinkedInPost->value,
        ])
        ->assertSessionHas('flash.banner', __('posts.flash.cannot_edit_finalized'));

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => 'publish_now'])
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

test('a limit-failed X thread sent again with Publish now resumes after its live root', function () {
    $post = dailyLimitFailedXThread($this);
    Http::fake([config('trypost.platforms.x.api').'/tweets' => Http::sequence()
        ->push(['data' => ['id' => '100']], 201)
        ->push(['title' => 'Forbidden', 'detail' => 'Not allowed', 'status' => 403], 403)
        ->push(['data' => ['id' => '101']], 201)]);
    rescue(fn () => (new XPublisher)->publish($post->fresh()), report: false);
    $threadProgress = data_get($post->fresh()->error_context, ThreadProgress::KEY);
    $post->writePublication([
        'publish_status' => PublishStatus::Failed,
        'error_context' => [
            ThreadProgress::KEY => $threadProgress,
            'category' => ErrorCategory::DailyLimit->value,
            'daily_limit' => DailyLimit::Channel->value,
            'limit' => 50,
            'failed_at' => now()->toIso8601String(),
        ],
    ]);

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => 'publish_now'])
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('flash.banner');

    expect($post->fresh()->error_context)->toEqual([ThreadProgress::KEY => $threadProgress]);

    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->status)->toBe(PostStatus::Published)
        ->and($post->fresh()->platform_post_id)->toBe('100');
    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request): bool => $request->data() === ['text' => 'Second', 'reply' => ['in_reply_to_tweet_id' => '100']]);
});

test('an unanswered X create survives the reset of a limit-failed post', function () {
    $post = dailyLimitFailedXThread($this);
    $pending = ['segment' => 0, 'hash' => ThreadProgress::hash('Hello from X!'), 'key' => "x-post:{$post->id}:0"];
    $post->writePublication(['error_context' => [
        PublishCheckpoint::X_CREATE_PENDING => $pending,
        'category' => ErrorCategory::DailyLimit->value,
        'daily_limit' => DailyLimit::Channel->value,
        'limit' => 50,
        'failed_at' => now()->toIso8601String(),
        PublishToSocialPlatform::DAILY_LIMIT_PASSED_KEY => now()->subDay()->toIso8601String(),
    ]]);

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => 'reschedule', 'scheduled_at' => now()->addDay()->toIso8601String()])
        ->assertSessionHasNoErrors();

    $post->refresh();

    expect($post->status)->toBe(PostStatus::Scheduled)
        ->and($post->publish_status)->toBe(PublishStatus::Pending)
        ->and($post->error_context)->toEqual([PublishCheckpoint::X_CREATE_PENDING => $pending])
        ->and(PublishCheckpoint::xPostIsUnconfirmed($post->error_context))->toBeTrue();
});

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
            'daily_limit' => DailyLimit::Channel->value,
            'limit' => 50,
            'failed_at' => now()->toIso8601String(),
        ],
    ])->save();

    return $post->refresh();
}

test('an edited limit-failed Instagram post builds a new container with its new caption', function () {
    $post = dailyLimitFailedInstagramPost($this, ['stage' => 'final_container', 'container_id' => 'old-container']);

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

test('an Instagram workflow already published survives the reset of a limit-failed post', function () {
    $workflow = ['stage' => 'final_container', 'container_id' => 'container', 'media_id' => 'published-media'];
    $post = dailyLimitFailedInstagramPost($this, $workflow);

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => 'reschedule', 'scheduled_at' => now()->addDay()->toIso8601String()])
        ->assertSessionHasNoErrors();

    expect($post->fresh()->error_context)->toEqual([PublishCheckpoint::INSTAGRAM_WORKFLOW => $workflow]);
});
