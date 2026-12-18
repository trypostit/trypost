<?php

declare(strict_types=1);

use App\Enums\Post\PublishStatus;
use App\Enums\Post\ScheduleMode;
use App\Enums\Post\Status as PostStatus;
use App\Exceptions\Social\ErrorCategory;
use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Post\AttachMediaFromUploadTool;
use App\Mcp\Tools\Post\DeletePostTool;
use App\Mcp\Tools\Post\PublishPostTool;
use App\Mcp\Tools\Post\UpdatePostTool;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Workspace;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Queue::fake();
    $this->travelTo(now()->startOfMinute());

    $result = createApiTestToken();
    $this->user = $result['user'];
    $this->workspace = $result['workspace'];
    $this->plainToken = $result['plain_token'];

    $this->channel = SocialAccount::factory()->linkedin()->create(['workspace_id' => $this->workspace->id]);
});

test('the API reschedules and deletes a limit-failed post', function () {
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

test('the API keeps other failed posts locked', function () {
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

test('MCP updates, publishes and deletes a limit-failed post', function () {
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

test('MCP keeps other failed posts locked', function () {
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

test('the API refuses to edit a limit-failed post without sending it again', function () {
    $post = Post::factory()->forAccount($this->channel)->failedForDailyLimit()->create(['user_id' => $this->user->id, 'content' => 'A caption'])->refresh();

    $this->withHeaders(['Authorization' => "Bearer {$this->plainToken}"])
        ->putJson(route('api.posts.update', $post), ['content' => 'An edited caption'])
        ->assertUnprocessable();

    expect($post->fresh()->status)->toBe(PostStatus::Failed)
        ->and(ErrorCategory::tryFromContext($post->fresh()->error_context))->toBe(ErrorCategory::DailyLimit);
});

test('media attached to a limit-failed post through the API or MCP keeps it failed and recoverable', function (Closure $attach) {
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
