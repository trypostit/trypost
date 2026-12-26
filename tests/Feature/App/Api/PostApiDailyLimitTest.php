<?php

declare(strict_types=1);

use App\Enums\Post\PublishStatus;
use App\Enums\Post\QueuePosition;
use App\Enums\Post\ScheduleMode;
use App\Enums\Post\Status as PostStatus;
use App\Exceptions\Social\ErrorCategory;
use App\Jobs\PublishPost;
use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Post\AttachMediaFromUploadTool;
use App\Mcp\Tools\Post\DeletePostTool;
use App\Mcp\Tools\Post\PublishPostTool;
use App\Mcp\Tools\Post\UpdatePostTool;
use App\Mcp\Tools\SocialAccount\MovePostToSlotTool;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Workspace;
use App\Support\PostingSchedule;
use App\Support\Social\PublishCheckpoint;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Queue::fake();
    $this->travelTo(now()->startOfMinute());

    $result = createApiTestToken();
    $this->user = $result['user'];
    $this->workspace = $result['workspace'];
    $this->plainToken = $result['plain_token'];

    $this->channel = SocialAccount::factory()->linkedin()->create(['workspace_id' => $this->workspace->id]);
});

test('the API reschedules and deletes a limit-failed post', function (): void {
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();
    $tomorrow = now()->addDay()->toIso8601String();

    $this->withHeaders(['Authorization' => "Bearer {$this->plainToken}"])
        ->putJson(route('api.posts.update', $post), ['status' => PostStatus::Scheduled->value, 'scheduled_at' => $tomorrow])
        ->assertOk()
        ->assertJsonPath('status', PostStatus::Scheduled->value)
        ->assertJsonPath('publish_status', PublishStatus::Pending->value)
        ->assertJsonPath('error_message', null);

    $failedAgain = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();

    $this->withHeaders(['Authorization' => "Bearer {$this->plainToken}"])
        ->deleteJson(route('api.posts.destroy', $failedAgain))
        ->assertNoContent();

    expect(Post::query()->find($failedAgain->id))->toBeNull();
});

test('the API keeps other failed posts locked', function (): void {
    $post = Post::factory()->forAccount($this->channel)->failed()->create([
        'user_id' => $this->user->id,
        'content' => 'A caption',
        'scheduled_at' => now()->subHour(),
        'schedule_mode' => ScheduleMode::Custom,
        'error_context' => ['category' => ErrorCategory::ContentPolicy->value, 'failed_at' => now()->subHour()->toIso8601String()],
    ])->refresh();

    $this->withHeaders(['Authorization' => "Bearer {$this->plainToken}"])
        ->putJson(route('api.posts.update', $post), ['status' => PostStatus::Scheduled->value, 'scheduled_at' => now()->addDay()->toIso8601String()])
        ->assertUnprocessable();

    $this->withHeaders(['Authorization' => "Bearer {$this->plainToken}"])
        ->deleteJson(route('api.posts.destroy', $post))
        ->assertUnprocessable();

    expect($post->fresh()->status)->toBe(PostStatus::Failed);
});

test('MCP updates, publishes and deletes a limit-failed post', function (): void {
    $edited = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();

    TryPostServer::actingAs($this->user)->tool(UpdatePostTool::class, [
        'post_id' => $edited->id,
        'status' => PostStatus::Draft->value,
        'content' => 'An edited caption',
    ])->assertOk();

    $edited->refresh();

    expect($edited->status)->toBe(PostStatus::Draft)
        ->and($edited->publish_status)->toBe(PublishStatus::Pending)
        ->and($edited->error_context)->toBeNull();

    $published = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();

    TryPostServer::actingAs($this->user)->tool(PublishPostTool::class, ['post_id' => $published->id])->assertOk();

    $published->refresh();

    expect($published->status)->toBe(PostStatus::Publishing)
        ->and($published->publish_status)->toBe(PublishStatus::Pending)
        ->and($published->error_message)->toBeNull();

    $deleted = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();

    TryPostServer::actingAs($this->user)->tool(DeletePostTool::class, ['post_id' => $deleted->id])
        ->assertOk()
        ->assertStructuredContent(['deleted' => true]);

    expect(Post::query()->find($deleted->id))->toBeNull();
});

test('MCP keeps other failed posts locked', function (): void {
    $post = Post::factory()->forAccount($this->channel)->failed()->create([
        'user_id' => $this->user->id,
        'content' => 'A caption',
        'scheduled_at' => now()->subHour(),
        'schedule_mode' => ScheduleMode::Custom,
        'error_context' => ['category' => ErrorCategory::ContentPolicy->value, 'failed_at' => now()->subHour()->toIso8601String()],
    ])->refresh();

    TryPostServer::actingAs($this->user)->tool(PublishPostTool::class, ['post_id' => $post->id])->assertHasErrors();
    TryPostServer::actingAs($this->user)->tool(DeletePostTool::class, ['post_id' => $post->id])->assertHasErrors();

    expect($post->fresh()->status)->toBe(PostStatus::Failed);
});

test('the API refuses to edit a limit-failed post without sending it again', function (): void {
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();

    $this->withHeaders(['Authorization' => "Bearer {$this->plainToken}"])
        ->putJson(route('api.posts.update', $post), ['content' => 'An edited caption'])
        ->assertUnprocessable();

    expect($post->fresh()->status)->toBe(PostStatus::Failed)
        ->and(ErrorCategory::tryFromContext($post->fresh()->error_context))->toBe(ErrorCategory::DailyLimit);
});

test('media attached to a limit-failed post through the API or MCP keeps it failed and recoverable', function (Closure $attach): void {
    Storage::fake();
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();
    $token = (string) Str::uuid();
    Media::factory()->stored()->create([
        'mediable_type' => (new Workspace)->getMorphClass(),
        'mediable_id' => $this->workspace->id,
        'collection' => 'uploads',
        'upload_token' => $token,
    ]);

    $attach($this, $post, $token);

    expect($post->fresh()->status)->toBe(PostStatus::Failed)
        ->and($post->fresh()->isFailedForDailyLimit())->toBeTrue()
        ->and($post->fresh()->media)->toHaveCount(1);
})->with([
    'api' => fn (object $test, Post $post, string $token) => $test->withHeaders(['Authorization' => "Bearer {$test->plainToken}"])
        ->postJson(route('api.posts.attach-media-from-upload', $post), ['upload_token' => $token])
        ->assertSuccessful(),
    'mcp' => fn (object $test, Post $post, string $token) => TryPostServer::actingAs($test->user)
        ->tool(AttachMediaFromUploadTool::class, ['post_id' => $post->id, 'upload_token' => $token])
        ->assertOk(),
]);

function apiDailyLimitFailedPost(object $test, array $checkpoint = []): Post
{
    $test->channel->update(['timezone' => 'UTC', 'posting_schedule' => PostingSchedule::empty()->withTime(0, '09:00')->withTime(1, '09:00')->withTime(2, '09:00')->withTime(3, '09:00')->withTime(4, '09:00')->withTime(5, '09:00')->withTime(6, '09:00')]);
    $post = Post::factory()->forAccount($test->channel)->failedForDailyLimit()->create(['user_id' => $test->user->id, 'content' => 'A caption'])->refresh();

    if (filled($checkpoint)) {
        $post->writePublication(['error_context' => [...$post->error_context, ...$checkpoint]]);
    }

    return $post->refresh();
}

test('the API sends a limit-failed post again with Publish now or the queue', function (array $request, PostStatus $status, ?ScheduleMode $mode): void {
    $post = apiDailyLimitFailedPost($this);

    $this->withHeaders(['Authorization' => "Bearer {$this->plainToken}"])
        ->putJson(route('api.posts.update', $post), $request)
        ->assertOk()
        ->assertJsonPath('status', $status->value)
        ->assertJsonPath('publish_status', PublishStatus::Pending->value)
        ->assertJsonPath('error_message', null);

    expect($post->fresh()->error_context)->toBeNull()
        ->and($post->fresh()->schedule_mode)->toBe($mode);

    if ($status === PostStatus::Publishing) {
        Queue::assertPushed(PublishPost::class, fn (PublishPost $job): bool => $job->post->is($post));
    }
})->with([
    'Publish now' => [['status' => PostStatus::Publishing->value], PostStatus::Publishing, null],
    'the queue' => [['status' => PostStatus::Scheduled->value, 'queue' => QueuePosition::Next->value], PostStatus::Scheduled, ScheduleMode::Queue],
]);

test('MCP sends a limit-failed post again with a new time or the queue', function (array $arguments, ScheduleMode $mode): void {
    $post = apiDailyLimitFailedPost($this);

    TryPostServer::actingAs($this->user)->tool(UpdatePostTool::class, ['post_id' => $post->id, ...$arguments])->assertOk();

    $post->refresh();
    expect($post->status)->toBe(PostStatus::Scheduled)
        ->and($post->schedule_mode)->toBe($mode)
        ->and($post->scheduled_at->isFuture())->toBeTrue();
    dailyLimitApiExpectPublicationPending($post);
})->with([
    'a new time' => fn (): array => [['status' => PostStatus::Scheduled->value, 'scheduled_at' => now()->addDay()->toIso8601String()], ScheduleMode::Custom],
    'the queue' => fn (): array => [['status' => PostStatus::Scheduled->value, 'queue' => QueuePosition::Next->value], ScheduleMode::Queue],
]);

test('the API and MCP keep a limit-failed post that may be live locked', function (): void {
    $post = apiDailyLimitFailedPost($this, [PublishCheckpoint::X_CREATE_PENDING => ['segment' => 0, 'hash' => 'abc', 'key' => 'x-post:key:0']]);

    $this->withHeaders(['Authorization' => "Bearer {$this->plainToken}"])
        ->putJson(route('api.posts.update', $post), ['status' => PostStatus::Publishing->value])
        ->assertUnprocessable();
    $this->withHeaders(['Authorization' => "Bearer {$this->plainToken}"])
        ->putJson(route('api.posts.update', $post), ['status' => PostStatus::Scheduled->value, 'queue' => QueuePosition::Next->value])
        ->assertUnprocessable();
    TryPostServer::actingAs($this->user)->tool(UpdatePostTool::class, ['post_id' => $post->id, 'status' => PostStatus::Scheduled->value, 'scheduled_at' => now()->addDay()->toIso8601String()])->assertHasErrors();
    TryPostServer::actingAs($this->user)->tool(UpdatePostTool::class, ['post_id' => $post->id, 'status' => PostStatus::Scheduled->value, 'queue' => QueuePosition::Next->value])->assertHasErrors();

    expect($post->fresh()->status)->toBe(PostStatus::Failed)
        ->and(PublishCheckpoint::mayHaveReachedNetwork($post->fresh()->error_context))->toBeTrue();
    Queue::assertNotPushed(PublishPost::class);
});

test('every API and MCP way out refuses a limit-failed post that may be live', function (Closure $refuse): void {
    $post = apiDailyLimitFailedPost($this, [PublishCheckpoint::X_CREATE_PENDING => ['segment' => 0, 'hash' => 'abc', 'key' => 'x-post:key:0']]);

    $refuse($this, $post);

    expect($post->fresh()->status)->toBe(PostStatus::Failed)
        ->and($post->fresh()->schedule_mode)->toBe(ScheduleMode::Custom)
        ->and(PublishCheckpoint::mayHaveReachedNetwork($post->fresh()->error_context))->toBeTrue();
    Queue::assertNotPushed(PublishPost::class);
})->with([
    'API delete' => [fn (object $test, Post $post) => $test->withHeaders(['Authorization' => "Bearer {$test->plainToken}"])
        ->deleteJson(route('api.posts.destroy', $post))
        ->assertUnprocessable()],
    'MCP delete' => [fn (object $test, Post $post) => TryPostServer::actingAs($test->user)->tool(DeletePostTool::class, ['post_id' => $post->id])->assertHasErrors()],
    'MCP publish' => [fn (object $test, Post $post) => TryPostServer::actingAs($test->user)->tool(PublishPostTool::class, ['post_id' => $post->id])->assertHasErrors()],
    'API move to a slot' => [fn (object $test, Post $post) => $test->withHeaders(['Authorization' => "Bearer {$test->plainToken}"])
        ->putJson(route('api.channels.queue.slot', $test->channel), ['post_id' => $post->id, 'slot_at' => now('UTC')->addDays(2)->setTime(9, 0)->toIso8601ZuluString()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slot_at' => __('posts.errors.queue_order_stale')])],
    'MCP move to a slot' => [fn (object $test, Post $post) => TryPostServer::actingAs($test->user)
        ->tool(MovePostToSlotTool::class, ['account_id' => $test->channel->id, 'post_id' => $post->id, 'slot_at' => now('UTC')->addDays(2)->setTime(9, 0)->toIso8601ZuluString()])
        ->assertHasErrors([__('posts.errors.queue_order_stale')])],
]);

function dailyLimitApiExpectPublicationPending(Post $post): void
{
    expect($post->publish_status)->toBe(PublishStatus::Pending)
        ->and($post->error_message)->toBeNull()
        ->and($post->error_context)->toBeNull();
}
