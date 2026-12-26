<?php

declare(strict_types=1);

use App\Enums\Notification\Type;
use App\Enums\Post\DailyLimit;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\Status;
use App\Enums\PostHog\PostEvent;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Enums\Webhook\EventType;
use App\Events\PostStatusUpdated;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\LinkedInPublishException;
use App\Jobs\DispatchWebhook;
use App\Jobs\PostHog\SendEvent;
use App\Jobs\PostHog\TrackPostFailed;
use App\Jobs\PublishToSocialPlatform;
use App\Jobs\SendNotification;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Webhook;
use App\Models\Workspace;
use App\Services\PostHogService;
use App\Services\Social\FacebookPublisher;
use App\Services\Social\InstagramPublisher;
use App\Services\Social\LinkedInPublisher;
use App\Services\Social\ThreadsPublisher;
use App\Support\Social\DailyPostingLimit;
use App\Support\Social\PublishCheckpoint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function (): void {
    Mail::fake();
    Event::fake([PostStatusUpdated::class]);
    Queue::fake([SendNotification::class, DispatchWebhook::class]);
    $this->travelTo(now()->startOfMinute());
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
});

function dailyLimitAccount(object $test, Platform $platform = Platform::LinkedIn): SocialAccount
{
    $factory = match ($platform) {
        Platform::LinkedIn => SocialAccount::factory()->linkedin(),
        Platform::Facebook => SocialAccount::factory()->facebook(),
        Platform::Instagram => SocialAccount::factory()->instagram(),
        Platform::Threads => SocialAccount::factory()->threads(),
    };

    return $factory->create(['workspace_id' => $test->workspace->id]);
}

function dailyLimitDuePost(object $test, SocialAccount $account, ?ContentType $type = null): Post
{
    return Post::factory()->forAccount($account, $type)->create([
        'user_id' => $test->user->id,
        'status' => Status::Publishing,
        'scheduled_at' => now()->subMinute(),
        'publish_status' => PublishStatus::Pending,
        'scheduled_before_media_checks' => true,
    ]);
}

function dailyLimitSentPosts(SocialAccount $account, int $count, ?ContentType $type = null): void
{
    Post::factory()->count($count)->forAccount($account, $type)->published()->create([
        'submitted_at' => now()->subHour(),
        'published_at' => now()->subHour(),
    ]);
}

function dailyLimitPublisherPublishes(string $publisherClass, int $times = 1): void
{
    $publisher = Mockery::mock($publisherClass);
    $publisher->shouldReceive('publish')->times($times)->andReturn(['id' => 'live-1', 'url' => 'https://example.test/live-1']);
    app()->instance($publisherClass, $publisher);
}

function dailyLimitPublisherNeverCalled(string $publisherClass): void
{
    $publisher = Mockery::mock($publisherClass);
    $publisher->shouldNotReceive('publish');
    app()->instance($publisherClass, $publisher);
}

test('a post over the limit fails with the daily limit category and the publisher is not called', function (): void {
    config()->set('trypost.platforms.linkedin.daily_post_limit', 2);
    $account = dailyLimitAccount($this);
    dailyLimitSentPosts($account, 2);
    $post = dailyLimitDuePost($this, $account);
    dailyLimitPublisherNeverCalled(LinkedInPublisher::class);

    (new PublishToSocialPlatform($post))->handle();

    $post->refresh();
    expect($post->status)->toBe(Status::Failed)
        ->and($post->publish_status)->toBe(PublishStatus::Failed)
        ->and($post->error_message)->toBe(__('posts.errors.daily_limit.channel', ['limit' => 2, 'network' => $account->platform->label()]))
        ->and($post->error_message)->toContain('2')
        ->and(data_get($post->error_context, 'category'))->toBe(ErrorCategory::DailyLimit->value)
        ->and(data_get($post->error_context, DailyPostingLimit::FAILURE_LIMIT_KEY))->toBe(DailyLimit::Channel->value)
        ->and(data_get($post->error_context, 'limit'))->toBe(2)
        ->and(data_get($post->error_context, 'failed_at'))->toBe(now()->toIso8601String())
        ->and(data_get($post->error_context, PublishCheckpoint::DAILY_LIMIT_CHECKED_AT))->toBeNull();
});

test('a post under the limit publishes and records the check marker', function (): void {
    config()->set('trypost.platforms.linkedin.daily_post_limit', 2);
    $account = dailyLimitAccount($this);
    dailyLimitSentPosts($account, 1);
    $post = dailyLimitDuePost($this, $account);
    $markers = [];
    $publisher = Mockery::mock(LinkedInPublisher::class);
    $publisher->shouldReceive('publish')->once()->andReturnUsing(function (Post $publishing) use (&$markers): array {
        $markers[] = [
            $publishing->fresh()->publish_status,
            data_get($publishing->fresh()->error_context, PublishCheckpoint::DAILY_LIMIT_CHECKED_AT),
        ];

        return ['id' => 'live-1', 'url' => 'https://example.test/live-1'];
    });
    app()->instance(LinkedInPublisher::class, $publisher);

    (new PublishToSocialPlatform($post))->handle();

    expect($markers)->toBe([[PublishStatus::Publishing, now()->toIso8601String()]])
        ->and($post->fresh()->status)->toBe(Status::Published)
        ->and($post->fresh()->publish_status)->toBe(PublishStatus::Published);
});

test('a post already checked is not checked again on its outage retry', function (): void {
    config()->set('trypost.platforms.linkedin.daily_post_limit', 2);
    $account = dailyLimitAccount($this);
    dailyLimitSentPosts($account, 1);
    $post = dailyLimitDuePost($this, $account);
    $publisher = Mockery::mock(LinkedInPublisher::class);
    $publisher->shouldReceive('publish')->once()->andThrow(new PlatformUnavailableException('LinkedIn is down', 503));
    $publisher->shouldReceive('publish')->once()->andReturn(['id' => 'live-1', 'url' => 'https://example.test/live-1']);
    app()->instance(LinkedInPublisher::class, $publisher);

    (new PublishToSocialPlatform($post))->handle();

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Retrying)
        ->and(data_get($post->fresh()->error_context, PublishCheckpoint::DAILY_LIMIT_CHECKED_AT))->not->toBeNull();

    dailyLimitSentPosts($account, 1);
    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and($post->fresh()->status)->toBe(Status::Published);
});

test('a post sent back to scheduled by a block is checked against the limit again after the unblock', function (): void {
    config()->set('trypost.platforms.linkedin.daily_post_limit', 1);
    $account = dailyLimitAccount($this);
    dailyLimitSentPosts($account, 1);
    $post = dailyLimitDuePost($this, $account);
    $post->writeErrorContext([PublishCheckpoint::DAILY_LIMIT_CHECKED_AT => now()->subHour()->toIso8601String()]);
    $post->markPublicationPublishing();
    dailyLimitPublisherNeverCalled(LinkedInPublisher::class);
    $this->user->forceFill(['blocked_at' => now(), 'blocked_reason' => 'Spam'])->save();

    (new PublishToSocialPlatform($post))->handle();

    expect($post->fresh()->status)->toBe(Status::Scheduled)
        ->and(data_get($post->fresh()->error_context, PublishCheckpoint::DAILY_LIMIT_CHECKED_AT))->toBeNull();

    $this->user->forceFill(['blocked_at' => null, 'blocked_reason' => null])->save();
    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->status)->toBe(Status::Failed)
        ->and(data_get($post->fresh()->error_context, 'category'))->toBe(ErrorCategory::DailyLimit->value);
});

test('two publishes of one channel at one below the limit: the first goes, the second fails', function (): void {
    config()->set('trypost.platforms.linkedin.daily_post_limit', 2);
    $account = dailyLimitAccount($this);
    dailyLimitSentPosts($account, 1);
    $first = dailyLimitDuePost($this, $account);
    $second = dailyLimitDuePost($this, $account);
    $publisher = Mockery::mock(LinkedInPublisher::class);
    $publisher->shouldReceive('publish')->once()->andReturnUsing(function (Post $publishing) use ($second): array {
        if ($publishing->is($second)) {
            return ['id' => 'live-2', 'url' => 'https://example.test/live-2'];
        }

        (new PublishToSocialPlatform($second))->handle();

        return ['id' => 'live-1', 'url' => 'https://example.test/live-1'];
    });
    app()->instance(LinkedInPublisher::class, $publisher);

    (new PublishToSocialPlatform($first))->handle();

    expect($first->fresh()->status)->toBe(Status::Published)
        ->and($second->fresh()->status)->toBe(Status::Failed)
        ->and(data_get($second->fresh()->error_context, 'category'))->toBe(ErrorCategory::DailyLimit->value);
});

test('a Facebook reel over the reel limit fails with the reels message', function (): void {
    config()->set('trypost.platforms.facebook.daily_reel_limit', 1);
    $account = dailyLimitAccount($this, Platform::Facebook);
    dailyLimitSentPosts($account, 1, ContentType::FacebookReel);
    $post = dailyLimitDuePost($this, $account, ContentType::FacebookReel);
    dailyLimitPublisherNeverCalled(FacebookPublisher::class);

    (new PublishToSocialPlatform($post))->handle();

    $post->refresh();
    expect($post->status)->toBe(Status::Failed)
        ->and($post->error_message)->toBe(__('posts.errors.daily_limit.facebook_reels', ['limit' => 1, 'network' => $account->platform->label()]))
        ->and(data_get($post->error_context, DailyPostingLimit::FAILURE_LIMIT_KEY))->toBe(DailyLimit::FacebookReels->value)
        ->and(data_get($post->error_context, 'limit'))->toBe(1);
});

test('a post waits while another job of its channel holds the daily limit lock', function (): void {
    Sleep::fake(syncWithCarbon: true);
    $account = dailyLimitAccount($this);
    $post = dailyLimitDuePost($this, $account);
    dailyLimitPublisherNeverCalled(LinkedInPublisher::class);
    $channelLock = Cache::lock("daily-limit:{$account->id}", 60);
    $channelLock->get();
    $job = (new PublishToSocialPlatform($post))->withFakeQueueInteractions();

    $job->handle();

    $channelLock->release();
    $job->assertReleased(delay: 10);
    expect($post->fresh()->publish_status)->toBe(PublishStatus::Pending)
        ->and($post->fresh()->status)->toBe(Status::Publishing);
});

test('a final failure drops the check marker', function (Throwable $failure, array $context): void {
    $post = dailyLimitDuePost($this, dailyLimitAccount($this));
    $post->writePublication(['error_context' => $context]);
    $publisher = Mockery::mock(LinkedInPublisher::class);
    $publisher->shouldReceive('publish')->once()->andThrow($failure);
    app()->instance(LinkedInPublisher::class, $publisher);

    (new PublishToSocialPlatform($post->fresh()))->withFakeQueueInteractions()->handle();

    $post->refresh();
    expect($post->status)->toBe(Status::Failed)
        ->and($post->error_context)->not->toHaveKey(PublishCheckpoint::DAILY_LIMIT_CHECKED_AT);
})->with([
    'an outage past its retry budget' => fn () => [new PlatformUnavailableException('down'), ['retry_count' => 99, PublishCheckpoint::DAILY_LIMIT_CHECKED_AT => now()->subHour()->toIso8601String()]],
    'an unexpected error on the first attempt' => fn () => [new RuntimeException('boom'), []],
]);

test('the failed email and webhook are sent as for any failure', function (): void {
    config()->set('trypost.platforms.linkedin.daily_post_limit', 1);
    Webhook::factory()->create([
        'workspace_id' => $this->workspace->id,
        'events' => [EventType::PostFailed->value],
    ]);
    $account = dailyLimitAccount($this);
    dailyLimitSentPosts($account, 1);
    $post = dailyLimitDuePost($this, $account);
    dailyLimitPublisherNeverCalled(LinkedInPublisher::class);

    (new PublishToSocialPlatform($post))->handle();

    Queue::assertPushed(SendNotification::class, fn (SendNotification $job): bool => $job->type === Type::PostFailed);
    Queue::assertPushed(
        DispatchWebhook::class,
        fn (DispatchWebhook $job): bool => $job->eventType === EventType::PostFailed->value
            && data_get($job->payload, 'id') === $post->id,
    );
});

test('a daily limit failure is tracked in PostHog with the daily limit as its error type', function (): void {
    enablePostHog();
    Queue::fake([SendNotification::class, DispatchWebhook::class, TrackPostFailed::class, SendEvent::class]);
    config()->set('trypost.platforms.linkedin.daily_post_limit', 1);
    $account = dailyLimitAccount($this);
    dailyLimitSentPosts($account, 1);
    $post = dailyLimitDuePost($this, $account);
    dailyLimitPublisherNeverCalled(LinkedInPublisher::class);

    (new PublishToSocialPlatform($post))->handle();

    Queue::assertPushedOnce(TrackPostFailed::class, fn (TrackPostFailed $job): bool => $job->postId === (string) $post->id);

    Queue::pushed(TrackPostFailed::class)->sole()->handle(app(PostHogService::class));

    Queue::assertPushed(SendEvent::class, fn (SendEvent $job): bool => data_get($job->payload, 'event') === PostEvent::Failed->value
        && data_get($job->payload, 'properties.post_id') === (string) $post->id
        && data_get($job->payload, 'properties.error_type') === ErrorCategory::DailyLimit->value);
});

test('an Instagram post publishes while the quota has one left', function (): void {
    $account = dailyLimitAccount($this, Platform::Instagram);
    fakePublishingQuota(fn () => Http::response(['data' => [['quota_usage' => 99, 'config' => ['quota_total' => 100]]]]));
    $post = dailyLimitDuePost($this, $account);
    dailyLimitPublisherPublishes(InstagramPublisher::class);

    (new PublishToSocialPlatform($post))->handle();

    expect($post->fresh()->status)->toBe(Status::Published);
});

test('an Instagram post fails with the network quota message when the quota is used up or exceeded', function (int $usage): void {
    $account = dailyLimitAccount($this, Platform::Instagram);
    fakePublishingQuota(fn () => Http::response(['data' => [['quota_usage' => $usage, 'config' => ['quota_total' => 100]]]]));
    $post = dailyLimitDuePost($this, $account);
    dailyLimitPublisherNeverCalled(InstagramPublisher::class);

    (new PublishToSocialPlatform($post))->handle();

    $post->refresh();
    expect($post->status)->toBe(Status::Failed)
        ->and($post->error_message)->toBe(__('posts.errors.daily_limit.network_quota', ['limit' => null, 'network' => $account->platform->label()]))
        ->and(data_get($post->error_context, 'category'))->toBe(ErrorCategory::DailyLimit->value)
        ->and(data_get($post->error_context, DailyPostingLimit::FAILURE_LIMIT_KEY))->toBe(DailyLimit::NetworkQuota->value);
})->with([
    'used up' => [100],
    'exceeded' => [101],
]);

test('a failed quota read publishes normally', function (): void {
    $account = dailyLimitAccount($this, Platform::Threads);
    fakePublishingQuota(fn () => Http::response([], Response::HTTP_INTERNAL_SERVER_ERROR));
    $post = dailyLimitDuePost($this, $account);
    dailyLimitPublisherPublishes(ThreadsPublisher::class);

    (new PublishToSocialPlatform($post))->handle();

    expect($post->fresh()->status)->toBe(Status::Published);
});

test('other networks never read a quota', function (): void {
    fakePublishingQuota();
    $account = dailyLimitAccount($this);
    $post = dailyLimitDuePost($this, $account);
    dailyLimitPublisherPublishes(LinkedInPublisher::class);

    (new PublishToSocialPlatform($post))->handle();

    Http::assertNothingSent();
    expect($post->fresh()->status)->toBe(Status::Published);
});

test('a channel publishes while another channel of the workspace holds its daily limit lock', function (): void {
    Sleep::fake(syncWithCarbon: true);
    $linkedInPost = dailyLimitDuePost($this, dailyLimitAccount($this));
    dailyLimitPublisherPublishes(LinkedInPublisher::class);
    $linkedInJob = (new PublishToSocialPlatform($linkedInPost))->withFakeQueueInteractions();
    fakePublishingQuota(function () use ($linkedInJob) {
        $linkedInJob->handle();

        return Http::response(['data' => [['quota_usage' => 0, 'config' => ['quota_total' => 100]]]]);
    });
    $instagramPost = dailyLimitDuePost($this, dailyLimitAccount($this, Platform::Instagram));
    dailyLimitPublisherPublishes(InstagramPublisher::class);

    (new PublishToSocialPlatform($instagramPost))->handle();

    $linkedInJob->assertNotReleased();
    expect($linkedInPost->fresh()->status)->toBe(Status::Published)
        ->and($instagramPost->fresh()->status)->toBe(Status::Published);
});

test('a post waiting for a rate limit retry keeps its check marker, counts toward the limit and is not checked again', function (): void {
    config()->set('trypost.platforms.linkedin.daily_post_limit', 2);
    $account = dailyLimitAccount($this);
    dailyLimitSentPosts($account, 1);
    $post = dailyLimitDuePost($this, $account);
    $publisher = Mockery::mock(LinkedInPublisher::class);
    $publisher->shouldReceive('publish')->once()->andThrow(new LinkedInPublishException('Too many requests', ErrorCategory::RateLimit));
    $publisher->shouldReceive('publish')->once()->andReturn(['id' => 'live-1', 'url' => 'https://example.test/live-1']);
    app()->instance(LinkedInPublisher::class, $publisher);

    (new PublishToSocialPlatform($post))->handle();

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Retrying)
        ->and(ErrorCategory::tryFromContext($post->fresh()->error_context))->toBe(ErrorCategory::RateLimit)
        ->and(data_get($post->fresh()->error_context, PublishCheckpoint::DAILY_LIMIT_CHECKED_AT))->not->toBeNull()
        ->and(DailyPostingLimit::reachedBy(dailyLimitDuePost($this, $account)))->toBe(DailyLimit::Channel);

    dailyLimitSentPosts($account, 1);
    $this->travelTo($post->fresh()->retry_at->addMinute());
    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Published);
});

test('a daily limit failure tells the open pages', function (): void {
    config()->set('trypost.platforms.linkedin.daily_post_limit', 1);
    $account = dailyLimitAccount($this);
    dailyLimitSentPosts($account, 1);
    $post = dailyLimitDuePost($this, $account);
    dailyLimitPublisherNeverCalled(LinkedInPublisher::class);

    (new PublishToSocialPlatform($post))->handle();

    Event::assertDispatched(
        PostStatusUpdated::class,
        fn (PostStatusUpdated $event): bool => $event->post->is($post) && $event->post->publish_status === PublishStatus::Failed,
    );
});

test('the network quota is not read when the channel limit already refused the post', function (Platform $platform): void {
    config()->set("trypost.platforms.{$platform->value}.daily_post_limit", 1);
    fakePublishingQuota();
    $account = dailyLimitAccount($this, $platform);
    dailyLimitSentPosts($account, 1);
    $post = dailyLimitDuePost($this, $account);

    (new PublishToSocialPlatform($post))->handle();

    expect(data_get($post->fresh()->error_context, DailyPostingLimit::FAILURE_LIMIT_KEY))->toBe(DailyLimit::Channel->value);
    Http::assertNothingSent();
})->with([
    'Instagram' => [Platform::Instagram],
    'Threads' => [Platform::Threads],
]);
