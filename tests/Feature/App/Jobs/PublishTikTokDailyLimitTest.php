<?php

declare(strict_types=1);

use App\Actions\Admin\Post\BuildPublishingStats;
use App\Dto\Analytics\DateRange;
use App\Enums\Notification\Type;
use App\Enums\Post\DailyLimit;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\ScheduleAction;
use App\Enums\Post\Status;
use App\Enums\SocialAccount\Platform;
use App\Events\PostStatusUpdated;
use App\Exceptions\Social\ErrorCategory;
use App\Jobs\PublishToSocialPlatform;
use App\Jobs\SendNotification;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Social\DailyPostingLimit;
use App\Support\Social\LimitRetryPolicy;
use App\Support\Social\PublishCheckpoint;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function (): void {
    Mail::fake();
    Sleep::fake(syncWithCarbon: true);
    Event::fake([PostStatusUpdated::class]);
    Queue::fake();
    $this->travelTo(now()->startOfMinute());

    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->user->account_id, 'user_id' => $this->user->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);

    $this->channel = SocialAccount::factory()->tiktok()->create([
        'workspace_id' => $this->workspace->id,
        'username' => 'tiktoker',
        'token_expires_at' => now()->addDay(),
    ]);

    $this->api = config('trypost.platforms.tiktok.api');
});

function tiktokDailyLimitPost(object $test): Post
{
    return Post::factory()->forAccount($test->channel)->tiktok()->create([
        'user_id' => $test->user->id,
        'content' => 'A TikTok video',
        'status' => Status::Publishing,
        'scheduled_at' => now()->subMinute(),
        'publish_status' => PublishStatus::Pending,
        'scheduled_before_media_checks' => true,
        'media' => [[
            'id' => 'video-1',
            'path' => 'media/video.mp4',
            'url' => 'https://example.com/media/video.mp4',
            'mime_type' => 'video/mp4',
            'original_filename' => 'video.mp4',
        ]],
    ]);
}

function fakeTikTokPublishes(string $api, array $initResponses, array $statuses): void
{
    $initSequence = Http::sequence();

    foreach ($initResponses as [$body, $status]) {
        $initSequence->push($body, $status);
    }

    Http::fake([
        "{$api}/post/publish/video/init/" => $initSequence,
        "{$api}/post/publish/status/fetch/" => fn (Request $request) => Http::response(data_get($statuses, data_get($request->data(), 'publish_id'))),
    ]);
}

function expectTikTokNetworkQuotaFailure(Post $post): void
{
    expect($post->status)->toBe(Status::Failed)
        ->and($post->publish_status)->toBe(PublishStatus::Failed)
        ->and($post->retry_at)->toBeNull()
        ->and($post->error_message)->toBe(__('posts.errors.daily_limit.network_quota', ['limit' => null, 'network' => Platform::TikTok->label()]))
        ->and(data_get($post->error_context, 'category'))->toBe(ErrorCategory::DailyLimit->value)
        ->and(data_get($post->error_context, DailyPostingLimit::FAILURE_LIMIT_KEY))->toBe(DailyLimit::NetworkQuota->value)
        ->and($post->error_context)->not->toHaveKey(LimitRetryPolicy::ATTEMPTS_KEY)
        ->and($post->isFailedForDailyLimit())->toBeTrue();
}

test('a TikTok init refused for the daily posting cap fails at once as a network quota failure', function (): void {
    fakeTikTokPublishes($this->api, [[['error' => ['code' => 'spam_risk_too_many_posts', 'message' => 'Too many posts']], Response::HTTP_FORBIDDEN]], []);
    $post = tiktokDailyLimitPost($this);

    (new PublishToSocialPlatform($post))->handle();

    expectTikTokNetworkQuotaFailure($post->fresh());
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/status/fetch/'));
    Queue::assertPushed(SendNotification::class, fn (SendNotification $job): bool => $job->type === Type::PostFailed);
});

test('a TikTok publish that ends refused for the daily posting cap is unlocked, not counted, and Publish now starts a new publish', function (): void {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    fakeTikTokPublishes($this->api, [
        [['data' => ['publish_id' => 'pub_dead']], Response::HTTP_OK],
        [['data' => ['publish_id' => 'pub_new']], Response::HTTP_OK],
    ], [
        'pub_dead' => ['data' => ['status' => 'FAILED', 'fail_reason' => 'spam_risk_too_many_posts']],
        'pub_new' => ['data' => ['status' => 'PUBLISH_COMPLETE', 'publicaly_available_post_id' => ['7694308097568836885']]],
    ]);
    $post = tiktokDailyLimitPost($this);

    (new PublishToSocialPlatform($post))->handle();

    $failed = $post->fresh();
    expectTikTokNetworkQuotaFailure($failed);
    expect(PublishCheckpoint::tiktokPublishId($failed->error_context))->toBeNull()
        ->and(PublishCheckpoint::mayHaveReachedNetwork($failed->error_context))->toBeFalse()
        ->and(DailyPostingLimit::reachedBy(tiktokDailyLimitPost($this)))->toBeNull();

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $failed), ['action' => ScheduleAction::PublishNow->value])
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('flash.banner');

    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->status)->toBe(Status::Published)
        ->and($post->fresh()->platform_post_id)->toBe('7694308097568836885');
    Http::assertSentCount(4);
    expect(Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/video/init/')))->toHaveCount(2)
        ->and(Http::recorded(fn (Request $request): bool => data_get($request->data(), 'publish_id') === 'pub_dead'))->toHaveCount(1);
});

test('TikTok pending share cap still waits for a limit retry', function (): void {
    fakeTikTokPublishes($this->api, [[['error' => ['code' => 'spam_risk_too_many_pending_share', 'message' => 'Too many pending']], Response::HTTP_FORBIDDEN]], []);
    $post = tiktokDailyLimitPost($this);

    (new PublishToSocialPlatform($post))->handle();

    $waiting = $post->fresh();
    expect($waiting->publish_status)->toBe(PublishStatus::Retrying)
        ->and($waiting->status)->toBe(Status::Publishing)
        ->and(data_get($waiting->error_context, 'category'))->toBe(ErrorCategory::RateLimit->value)
        ->and(data_get($waiting->error_context, LimitRetryPolicy::ATTEMPTS_KEY))->toBe(1);
});

test('admin publishing stats leave out a TikTok daily posting cap failure', function (): void {
    fakeTikTokPublishes($this->api, [[['error' => ['code' => 'spam_risk_too_many_posts', 'message' => 'Too many posts']], Response::HTTP_FORBIDDEN]], []);
    $post = tiktokDailyLimitPost($this);

    (new PublishToSocialPlatform($post))->handle();

    $now = CarbonImmutable::now('UTC');
    $stats = BuildPublishingStats::execute(new DateRange($now->subDay(), $now->addMinute()));

    expect($post->fresh()->status)->toBe(Status::Failed)
        ->and($stats['totals']['failed'])->toBe(0)
        ->and(collect($stats['categories'])->pluck('category'))->not->toContain(ErrorCategory::DailyLimit->value);
});
