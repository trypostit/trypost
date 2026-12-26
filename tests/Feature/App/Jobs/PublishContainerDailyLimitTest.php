<?php

declare(strict_types=1);

use App\Actions\Post\RetryFailedPost;
use App\Enums\Post\DailyLimit;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\RetryOutcome;
use App\Enums\Post\Status;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Events\PostStatusUpdated;
use App\Exceptions\Social\ErrorCategory;
use App\Jobs\PublishToSocialPlatform;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Social\DailyPostingLimit;
use App\Support\Social\LimitRetryPolicy;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Mail::fake();
    Sleep::fake();
    Event::fake([PostStatusUpdated::class]);
    Queue::fake();
    $this->travelTo(now()->startOfMinute());

    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->user->account_id, 'user_id' => $this->user->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
});

function containerLimitChannel(object $test, Platform $platform): SocialAccount
{
    $factory = SocialAccount::factory()->threads();

    if ($platform === Platform::Instagram) {
        $factory = SocialAccount::factory()->instagram();
    }

    return $factory->create([
        'workspace_id' => $test->workspace->id,
        'platform_user_id' => 'user-123',
        'token_expires_at' => now()->addDays(60),
    ]);
}

function containerLimitPost(object $test, SocialAccount $channel, ContentType $type, array $errorContext = []): Post
{
    return Post::factory()->forAccount($channel, $type)->create([
        'user_id' => $test->user->id,
        'content' => 'A caption',
        'status' => Status::Publishing,
        'scheduled_at' => now()->subMinute(),
        'publish_status' => PublishStatus::Pending,
        'scheduled_before_media_checks' => true,
        'error_context' => filled($errorContext) ? $errorContext : null,
        'media' => [[
            'id' => 'photo-1',
            'path' => 'media/photo.jpg',
            'url' => 'https://example.com/media/photo.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'photo.jpg',
        ]],
    ]);
}

function publishContainerJob(Post $post): void
{
    (new PublishToSocialPlatform($post->fresh()))->withFakeQueueInteractions()->handle();
}

test('an Instagram container that fails while processing ends failed without counting toward the daily limit', function (): void {
    config()->set('trypost.platforms.instagram.daily_post_limit', 1);
    $channel = containerLimitChannel($this, Platform::Instagram);
    $post = containerLimitPost($this, $channel, ContentType::InstagramFeed);
    $graph = Platform::Instagram->graphApiUrl();
    Http::fake([
        "{$graph}/user-123/media" => Http::response(['id' => 'container-1']),
        "{$graph}/container-1?*" => Http::sequence()
            ->push(['status_code' => 'IN_PROGRESS'])
            ->push(['status_code' => 'ERROR', 'status' => 'Error: media could not be processed']),
    ]);

    publishContainerJob($post);
    expect($post->fresh()->publish_status)->toBe(PublishStatus::Retrying)
        ->and(data_get($post->fresh()->error_context, [PublishCheckpoint::INSTAGRAM_WORKFLOW, PublishCheckpoint::PUBLISH_SENT]))->toBeFalse();

    $this->travel(1)->minute();
    publishContainerJob($post);

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Failed)
        ->and(PublishCheckpoint::mayHaveReachedNetwork($post->fresh()->error_context))->toBeFalse()
        ->and(DailyPostingLimit::reachedBy(containerLimitPost($this, $channel, ContentType::InstagramFeed)))->toBeNull();
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/media_publish'));
});

test('a Threads container that fails while processing ends failed without counting toward the daily limit', function (): void {
    config()->set('trypost.platforms.threads.daily_post_limit', 1);
    $channel = containerLimitChannel($this, Platform::Threads);
    $post = containerLimitPost($this, $channel, ContentType::ThreadsPost);
    $graph = config('trypost.platforms.threads.graph_api');
    $containerStatus = 'IN_PROGRESS';
    Http::fake([
        "{$graph}/user-123/threads" => Http::response(['id' => 'container-1']),
        "{$graph}/container-1?*" => function () use (&$containerStatus) {
            return Http::response(['status' => $containerStatus]);
        },
    ]);

    publishContainerJob($post);
    expect($post->fresh()->publish_status)->toBe(PublishStatus::Retrying)
        ->and(data_get($post->fresh()->error_context, [PublishCheckpoint::THREADS_WORKFLOW, PublishCheckpoint::PUBLISH_SENT]))->toBeFalse();

    $containerStatus = 'ERROR';
    $this->travel(1)->minute();
    publishContainerJob($post);

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Failed)
        ->and(PublishCheckpoint::mayHaveReachedNetwork($post->fresh()->error_context))->toBeFalse()
        ->and(DailyPostingLimit::reachedBy(containerLimitPost($this, $channel, ContentType::ThreadsPost)))->toBeNull();
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/threads_publish'));
});

test('an Instagram post whose publish went unanswered stays locked and counts toward the daily limit once it fails', function (Closure $answer): void {
    config()->set('trypost.platforms.instagram.daily_post_limit', 1);
    $channel = containerLimitChannel($this, Platform::Instagram);
    $post = containerLimitPost($this, $channel, ContentType::InstagramFeed, ['processing_retry_count' => 120]);
    $graph = Platform::Instagram->graphApiUrl();
    Http::fake([
        "{$graph}/user-123/media" => Http::response(['id' => 'container-1']),
        "{$graph}/container-1?*" => Http::response(['status_code' => 'FINISHED']),
        "{$graph}/user-123/media_publish" => $answer,
    ]);

    publishContainerJob($post);

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Failed)
        ->and(data_get($post->fresh()->error_context, [PublishCheckpoint::INSTAGRAM_WORKFLOW, PublishCheckpoint::PUBLISH_SENT]))->toBeTrue()
        ->and(PublishCheckpoint::mayHaveReachedNetwork($post->fresh()->error_context))->toBeTrue()
        ->and($post->fresh()->isFailedForDailyLimit())->toBeFalse()
        ->and(DailyPostingLimit::reachedBy(containerLimitPost($this, $channel, ContentType::InstagramFeed)))->toBe(DailyLimit::Channel);
})->with([
    'a timeout' => [fn () => throw new ConnectionException('cURL error 28: Operation timed out')],
    'a success without an id' => [fn () => Http::response([])],
]);

test('an Instagram publish answered without an id waits marked sent and resumes the same container', function (): void {
    config()->set('trypost.platforms.instagram.daily_post_limit', 1);
    $channel = containerLimitChannel($this, Platform::Instagram);
    $post = containerLimitPost($this, $channel, ContentType::InstagramFeed);
    $graph = Platform::Instagram->graphApiUrl();
    $containerStatus = 'FINISHED';
    Http::fake([
        "{$graph}/user-123/media" => Http::response(['id' => 'container-1']),
        "{$graph}/container-1?*" => function () use (&$containerStatus) {
            return Http::response(['status_code' => $containerStatus]);
        },
        "{$graph}/user-123/media_publish" => Http::response([]),
    ]);

    publishContainerJob($post);

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Retrying)
        ->and(data_get($post->fresh()->error_context, [PublishCheckpoint::INSTAGRAM_WORKFLOW, PublishCheckpoint::PUBLISH_SENT]))->toBeTrue()
        ->and(PublishCheckpoint::mayHaveReachedNetwork($post->fresh()->error_context))->toBeTrue();

    $containerStatus = 'PUBLISHED';
    $this->travel(1)->minute();
    publishContainerJob($post);

    expect($post->fresh()->status)->toBe(Status::Published)
        ->and($post->fresh()->platform_post_id)->toBe('container-1');
    expect(Http::recorded(fn (Request $request): bool => $request->url() === "{$graph}/user-123/media"))->toHaveCount(1)
        ->and(Http::recorded(fn (Request $request): bool => $request->url() === "{$graph}/user-123/media_publish"))->toHaveCount(1);
});

test('a Threads post whose publish went unanswered stays locked and counts toward the daily limit once it fails', function (Closure $answer): void {
    config()->set('trypost.platforms.threads.daily_post_limit', 1);
    $channel = containerLimitChannel($this, Platform::Threads);
    $post = containerLimitPost($this, $channel, ContentType::ThreadsPost, ['processing_retry_count' => 120]);
    $graph = config('trypost.platforms.threads.graph_api');
    Http::fake([
        "{$graph}/user-123/threads" => Http::response(['id' => 'container-1']),
        "{$graph}/container-1?*" => Http::response(['status' => 'FINISHED']),
        "{$graph}/user-123/threads_publish" => $answer,
    ]);

    publishContainerJob($post);

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Failed)
        ->and(ErrorCategory::tryFromContext($post->fresh()->error_context))->toBe(ErrorCategory::PlatformUnavailable)
        ->and(PublishCheckpoint::mayHaveReachedNetwork($post->fresh()->error_context))->toBeTrue()
        ->and($post->fresh()->isFailedForDailyLimit())->toBeFalse()
        ->and(DailyPostingLimit::reachedBy(containerLimitPost($this, $channel, ContentType::ThreadsPost)))->toBe(DailyLimit::Channel);
})->with([
    'a server error' => fn (): Closure => fn () => Http::response(['error' => ['message' => 'Unavailable', 'code' => 2]], 503),
    'a transient Graph error' => fn (): Closure => fn () => Http::response(['error' => ['message' => 'An unexpected error has occurred', 'code' => 1]], 400),
    'a success without an id' => fn (): Closure => fn () => Http::response([]),
]);

test('a Threads post whose publish went unanswered resumes the same container when an admin retries it on a channel at its daily limit', function (): void {
    config()->set('trypost.platforms.threads.daily_post_limit', 1);
    $channel = containerLimitChannel($this, Platform::Threads);
    $post = containerLimitPost($this, $channel, ContentType::ThreadsPost, ['processing_retry_count' => 120]);
    $graph = config('trypost.platforms.threads.graph_api');
    $containerStatus = 'FINISHED';
    Http::fake([
        "{$graph}/user-123/threads" => Http::response(['id' => 'container-1']),
        "{$graph}/container-1?*" => function () use (&$containerStatus) {
            return Http::response(['status' => $containerStatus]);
        },
        "{$graph}/user-123/threads_publish" => Http::response(['error' => ['message' => 'Unavailable', 'code' => 2]], 503),
    ]);
    publishContainerJob($post);
    containerLimitPost($this, $channel, ContentType::ThreadsPost)->forceFill(['status' => Status::Published, 'publish_status' => PublishStatus::Published, 'published_at' => now()])->save();

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Failed)
        ->and(app(RetryFailedPost::class)->execute($post->fresh()))->toBe(RetryOutcome::Queued);

    $containerStatus = 'IN_PROGRESS';
    $this->travel(1)->minute();
    publishContainerJob($post);

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Retrying)
        ->and($post->fresh()->isFailedForDailyLimit())->toBeFalse()
        ->and(data_get($post->fresh()->error_context, [PublishCheckpoint::THREADS_WORKFLOW, 'container_id']))->toBe('container-1')
        ->and(data_get($post->fresh()->error_context, [PublishCheckpoint::THREADS_WORKFLOW, PublishCheckpoint::PUBLISH_SENT]))->toBeTrue();
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), "{$graph}/container-1?"));
    expect(Http::recorded(fn (Request $request): bool => $request->url() === "{$graph}/user-123/threads"))->toHaveCount(1)
        ->and(Http::recorded(fn (Request $request): bool => $request->url() === "{$graph}/user-123/threads_publish"))->toHaveCount(1);
});

test('a Threads container Threads cannot find at its last publish ends failed as not sent, without counting toward the daily limit', function (): void {
    config()->set('trypost.platforms.threads.daily_post_limit', 1);
    $channel = containerLimitChannel($this, Platform::Threads);
    $post = containerLimitPost($this, $channel, ContentType::ThreadsPost, ['processing_retry_count' => 120]);
    $graph = config('trypost.platforms.threads.graph_api');
    Http::fake([
        "{$graph}/user-123/threads" => Http::response(['id' => 'container-1']),
        "{$graph}/container-1?*" => Http::response(['status' => 'FINISHED']),
        "{$graph}/user-123/threads_publish" => function () use (&$publishAnswer) {
            return $publishAnswer;
        },
        "{$graph}/post-1*" => Http::response(['permalink' => 'https://www.threads.net/@testuser/post/ABC']),
    ]);
    $publishAnswer = Http::response(['error' => ['message' => 'The requested resource does not exist', 'code' => 24, 'error_subcode' => 4279009]], 400);

    publishContainerJob($post);

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Failed)
        ->and(data_get($post->fresh()->error_context, [PublishCheckpoint::THREADS_WORKFLOW, PublishCheckpoint::PUBLISH_SENT]))->not->toBeTrue()
        ->and(PublishCheckpoint::mayHaveReachedNetwork($post->fresh()->error_context))->toBeFalse()
        ->and(DailyPostingLimit::reachedBy(containerLimitPost($this, $channel, ContentType::ThreadsPost)))->toBeNull();
    expect(Http::recorded(fn (Request $request): bool => $request->url() === "{$graph}/user-123/threads_publish"))->toHaveCount(3);

    $publishAnswer = Http::response(['id' => 'post-1']);
    expect(app(RetryFailedPost::class)->execute($post->fresh()))->toBe(RetryOutcome::Queued);
    publishContainerJob($post);

    expect($post->fresh()->status)->toBe(Status::Published)
        ->and(Http::recorded(fn (Request $request): bool => $request->url() === "{$graph}/user-123/threads"))->toHaveCount(4);
});

test('an Instagram publish Instagram refused ends failed without counting toward the daily limit', function (): void {
    config()->set('trypost.platforms.instagram.daily_post_limit', 1);
    $channel = containerLimitChannel($this, Platform::Instagram);
    $post = containerLimitPost($this, $channel, ContentType::InstagramFeed);
    $graph = Platform::Instagram->graphApiUrl();
    Http::fake([
        "{$graph}/user-123/media" => Http::response(['id' => 'container-1']),
        "{$graph}/container-1?*" => Http::response(['status_code' => 'FINISHED']),
        "{$graph}/user-123/media_publish" => Http::response(['error' => ['message' => 'Rejected', 'code' => 4, 'error_subcode' => 2207051]], 400),
    ]);

    publishContainerJob($post);

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Failed)
        ->and(PublishCheckpoint::mayHaveReachedNetwork($post->fresh()->error_context))->toBeFalse()
        ->and(DailyPostingLimit::reachedBy(containerLimitPost($this, $channel, ContentType::InstagramFeed)))->toBeNull();
});

test('a Threads publish Threads refused ends failed without counting toward the daily limit', function (): void {
    config()->set('trypost.platforms.threads.daily_post_limit', 1);
    $channel = containerLimitChannel($this, Platform::Threads);
    $post = containerLimitPost($this, $channel, ContentType::ThreadsPost);
    $graph = config('trypost.platforms.threads.graph_api');
    Http::fake([
        "{$graph}/user-123/threads" => Http::response(['id' => 'container-1']),
        "{$graph}/container-1?*" => Http::response(['status' => 'FINISHED']),
        "{$graph}/user-123/threads_publish" => Http::response(['error' => ['message' => 'Invalid parameter', 'code' => 100]], 400),
    ]);

    publishContainerJob($post);

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Failed)
        ->and(PublishCheckpoint::mayHaveReachedNetwork($post->fresh()->error_context))->toBeFalse()
        ->and(DailyPostingLimit::reachedBy(containerLimitPost($this, $channel, ContentType::ThreadsPost)))->toBeNull();
});

test('a resumed container whose publish may have gone out keeps it marked sent while its status cannot be read', function (Platform $platform, ContentType $type, string $workflowKey, Closure $segment, string $graph, array $mark): void {
    $post = containerLimitPost($this, containerLimitChannel($this, $platform), $type);
    $post->writePublication(['error_context' => [
        $workflowKey => [...$segment($post), 'stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container-1', ...$mark],
        PublishCheckpoint::DAILY_LIMIT_CHECKED_AT => now()->toIso8601String(),
    ]]);
    Http::fake(["{$graph}/container-1?*" => Http::response(['error' => ['message' => 'Unavailable', 'code' => 2, 'is_transient' => true]], 503)]);

    publishContainerJob($post);

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Retrying)
        ->and(data_get($post->fresh()->error_context, [$workflowKey, PublishCheckpoint::PUBLISH_SENT]))->toBeTrue();
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'publish'));
})->with([
    'Instagram, marked sent' => fn (): array => [...instagramResumeCase(), [PublishCheckpoint::PUBLISH_SENT => true]],
    'Instagram, written before the publish mark' => fn (): array => [...instagramResumeCase(), []],
    'Threads, marked sent' => fn (): array => [...threadsResumeCase(), [PublishCheckpoint::PUBLISH_SENT => true]],
    'Threads, written before the publish mark' => fn (): array => [...threadsResumeCase(), []],
]);

function instagramResumeCase(): array
{
    return [Platform::Instagram, ContentType::InstagramFeed, PublishCheckpoint::INSTAGRAM_WORKFLOW, fn (Post $post): array => [], Platform::Instagram->graphApiUrl()];
}

function threadsResumeCase(): array
{
    return [
        Platform::Threads,
        ContentType::ThreadsPost,
        PublishCheckpoint::THREADS_WORKFLOW,
        fn (Post $post): array => ['segment' => PublishCheckpoint::threadsSegment(ThreadProgress::hash('A caption', $post->mediaItems), [])],
        config('trypost.platforms.threads.graph_api'),
    ];
}

test('a final publish refused for a rate limit waits for a limit retry marked not sent', function (Platform $platform, ContentType $type, string $workflowKey, string $publishPath, Closure $answer): void {
    $post = containerLimitPost($this, containerLimitChannel($this, $platform), $type);
    $graph = containerLimitGraph($platform);
    Http::fake([
        "{$graph}/user-123/{$publishPath}" => $answer,
        ...containerLimitFinishedContainer($platform),
    ]);

    publishContainerJob($post);

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Retrying)
        ->and(ErrorCategory::tryFromContext($post->fresh()->error_context))->toBe(ErrorCategory::RateLimit)
        ->and(data_get($post->fresh()->error_context, [$workflowKey, 'container_id']))->toBe('container-1')
        ->and(data_get($post->fresh()->error_context, [$workflowKey, PublishCheckpoint::PUBLISH_SENT]))->toBeFalse()
        ->and(PublishCheckpoint::mayHaveReachedNetwork($post->fresh()->error_context))->toBeFalse();
})->with('container final publish rate limits');

test('an Instagram container creation refused for a rate limit with a server error subcode is retried, never failed as a server error', function (array $error): void {
    $post = containerLimitPost($this, containerLimitChannel($this, Platform::Instagram), ContentType::InstagramFeed);
    $graph = Platform::Instagram->graphApiUrl();
    Http::fake(["{$graph}/user-123/media" => Http::response(['error' => $error], 400)]);

    publishContainerJob($post);

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Retrying)
        ->and(ErrorCategory::tryFromContext($post->fresh()->error_context))->toBe(ErrorCategory::PlatformUnavailable)
        ->and(PublishCheckpoint::mayHaveReachedNetwork($post->fresh()->error_context))->toBeFalse();
    Http::assertNotSent(fn (Request $request): bool => $request->url() === "{$graph}/user-123/media_publish");
})->with([
    'code 4' => [['message' => 'Application request limit reached', 'code' => 4, 'error_subcode' => 2207001]],
    'code 17' => [['message' => 'User request limit reached', 'code' => 17, 'error_subcode' => 2207032]],
]);

test('a final publish still refused for a rate limit after its last limit retry fails without counting toward the daily limit', function (Platform $platform, ContentType $type, string $workflowKey, string $publishPath, Closure $answer): void {
    config()->set("trypost.platforms.{$platform->value}.daily_post_limit", 1);
    $channel = containerLimitChannel($this, $platform);
    $post = containerLimitPost($this, $channel, $type, [LimitRetryPolicy::ATTEMPTS_KEY => count(LimitRetryPolicy::BACKOFF_SECONDS)]);
    $graph = containerLimitGraph($platform);
    Http::fake([
        "{$graph}/user-123/{$publishPath}" => $answer,
        ...containerLimitFinishedContainer($platform),
    ]);

    publishContainerJob($post);

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Failed)
        ->and(ErrorCategory::tryFromContext($post->fresh()->error_context))->toBe(ErrorCategory::RateLimit)
        ->and(PublishCheckpoint::mayHaveReachedNetwork($post->fresh()->error_context))->toBeFalse()
        ->and(DailyPostingLimit::reachedBy(containerLimitPost($this, $channel, $type)))->toBeNull();
})->with('container final publish rate limits');

dataset('container final publish rate limits', function (): array {
    $cases = [];
    $networks = [
        'Instagram' => [Platform::Instagram, ContentType::InstagramFeed, PublishCheckpoint::INSTAGRAM_WORKFLOW, 'media_publish'],
        'Threads' => [Platform::Threads, ContentType::ThreadsPost, PublishCheckpoint::THREADS_WORKFLOW, 'threads_publish'],
    ];
    $answers = [
        'HTTP 429' => fn () => Http::response('', 429),
        'code 4' => fn () => Http::response(['error' => ['message' => 'Application request limit reached', 'code' => 4]], 400),
        'code 17' => fn () => Http::response(['error' => ['message' => 'User request limit reached', 'code' => 17]], 400),
        'code 32' => fn () => Http::response(['error' => ['message' => 'Page request limit reached', 'code' => 32]], 400),
        'code 80002' => fn () => Http::response(['error' => ['message' => 'Too many calls to this Instagram account', 'code' => 80002]], 400),
    ];

    foreach ($networks as $network => $case) {
        foreach ($answers as $answerName => $answer) {
            $cases["{$network}, {$answerName}"] = [...$case, $answer];
        }
    }

    $cases['Instagram, code 4 with a server error subcode'] = [
        ...$networks['Instagram'],
        fn () => Http::response(['error' => ['message' => 'Application request limit reached', 'code' => 4, 'error_subcode' => 2207001]], 400),
    ];
    $cases['Instagram, code 17 with a server error subcode'] = [
        ...$networks['Instagram'],
        fn () => Http::response(['error' => ['message' => 'User request limit reached', 'code' => 17, 'error_subcode' => 2207032]], 400),
    ];

    return $cases;
});

function containerLimitGraph(Platform $platform): string
{
    if ($platform === Platform::Instagram) {
        return Platform::Instagram->graphApiUrl();
    }

    return config('trypost.platforms.threads.graph_api');
}

function containerLimitFinishedContainer(Platform $platform): array
{
    $graph = containerLimitGraph($platform);

    if ($platform === Platform::Instagram) {
        return [
            "{$graph}/user-123/media" => Http::response(['id' => 'container-1']),
            "{$graph}/container-1?*" => Http::response(['status_code' => 'FINISHED']),
        ];
    }

    return [
        "{$graph}/user-123/threads" => Http::response(['id' => 'container-1']),
        "{$graph}/container-1?*" => Http::response(['status' => 'FINISHED']),
    ];
}
