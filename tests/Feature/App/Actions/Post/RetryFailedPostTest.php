<?php

declare(strict_types=1);

use App\Actions\Post\RetryFailedPost;
use App\Enums\Post\PublishStatus as PlatformStatus;
use App\Enums\Post\RetryCheck;
use App\Enums\Post\RetryOutcome;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Exceptions\Social\ErrorCategory;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Jobs\PublishToSocialPlatform;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Social\DailyPostingLimit;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);

    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
});

test('it queues a fresh attempt for a failed post and clears its stale result', function (): void {
    Bus::fake([PublishToSocialPlatform::class]);

    $account = SocialAccount::factory()->threads()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $failedThreads = Post::factory()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'platform_post_id' => 'stale-post-id',
        'platform_url' => 'https://threads.net/stale',
        'published_at' => now()->subHour(),
        'error_context' => ['remote_operation_id' => 'stale-operation'],
    ]);

    expect(app(RetryFailedPost::class)->execute($failedThreads->fresh()))->toBe(RetryOutcome::Queued);

    expect($failedThreads->fresh()->status)->toBe(PostStatus::Publishing)
        ->and($failedThreads->fresh()->publish_status)->toBe(PlatformStatus::Pending)
        ->and($failedThreads->fresh()->platform_post_id)->toBeNull()
        ->and($failedThreads->fresh()->platform_url)->toBeNull()
        ->and($failedThreads->fresh()->published_at)->toBeNull()
        ->and($failedThreads->fresh()->error_message)->toBeNull()
        ->and($failedThreads->fresh()->error_context)->toBeNull();

    Bus::assertDispatchedTimes(PublishToSocialPlatform::class, 1);
    Bus::assertDispatched(
        PublishToSocialPlatform::class,
        fn (PublishToSocialPlatform $job): bool => $job->post->is($failedThreads),
    );
});

test('it resumes a TikTok publish_id instead of starting from scratch', function (): void {
    Bus::fake([PublishToSocialPlatform::class]);
    Storage::fake();

    $derivativePath = 'social-tiktok-photos/123e4567-e89b-12d3-a456-426614174000.jpg';
    Storage::put($derivativePath, 'temporary image');
    $account = SocialAccount::factory()->tiktok()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $failedTikTok = Post::factory()->tiktok()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => [
            'tiktok_publish_id' => 'stale-publish-id',
            'tiktok_derivative_paths' => [$derivativePath],
            'retry_count' => 120,
            'max_retries' => 120,
            'category' => 'platform_unavailable',
        ],
    ]);

    expect(app(RetryFailedPost::class)->execute($failedTikTok->fresh()))->toBe(RetryOutcome::Queued);

    Storage::assertExists($derivativePath);
    expect($failedTikTok->fresh()->publish_status)->toBe(PlatformStatus::Pending)
        ->and($failedTikTok->fresh()->error_context)->toEqual([
            'tiktok_publish_id' => 'stale-publish-id',
            'tiktok_derivative_paths' => [$derivativePath],
        ]);

    Bus::assertDispatched(PublishToSocialPlatform::class, fn (PublishToSocialPlatform $job): bool => $job->post->is($failedTikTok));
});

test('it resumes a TikTok publish_id after an account or job interruption', function (ErrorCategory $category): void {
    Bus::fake([PublishToSocialPlatform::class]);

    $account = SocialAccount::factory()->tiktok()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $failedTikTok = Post::factory()->tiktok()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => [
            'tiktok_publish_id' => 'pub_in_flight',
            'category' => $category->value,
        ],
    ]);

    expect(app(RetryFailedPost::class)->execute($failedTikTok->fresh()))->toBe(RetryOutcome::Queued);

    expect($failedTikTok->fresh()->publish_status)->toBe(PlatformStatus::Pending)
        ->and($failedTikTok->fresh()->error_context)->toEqual([
            'tiktok_publish_id' => 'pub_in_flight',
        ]);
})->with([
    'token expired' => [ErrorCategory::TokenExpired],
    'job failed' => [ErrorCategory::JobFailed],
]);

test('it keeps an Instagram workflow checkpoint on retry', function (): void {
    Bus::fake([PublishToSocialPlatform::class]);

    $workflow = [
        'stage' => 'final_container',
        'container_id' => 'container-123',
    ];
    $account = SocialAccount::factory()->instagram()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $failedInstagram = Post::factory()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => [
            'instagram_workflow' => $workflow,
            'retry_count' => 90,
            'max_retries' => 90,
            'category' => 'timeout',
        ],
    ]);

    expect(app(RetryFailedPost::class)->execute($failedInstagram->fresh()))->toBe(RetryOutcome::Queued);

    expect($failedInstagram->fresh()->publish_status)->toBe(PlatformStatus::Pending)
        ->and($failedInstagram->fresh()->error_context)->toEqual([
            'instagram_workflow' => $workflow,
        ]);
});

test('it keeps a Threads workflow checkpoint on retry only when the failure can resume or its publish may have gone out', function (string $category, array $mark, bool $kept): void {
    Bus::fake([PublishToSocialPlatform::class]);

    $workflow = [
        'segment' => 'segment-hash',
        'stage' => 'final_container',
        'container_id' => 'container-123',
        ...$mark,
    ];
    $account = SocialAccount::factory()->threads()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $failedThreads = Post::factory()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => [
            'threads_workflow' => $workflow,
            'category' => $category,
        ],
    ]);

    expect(app(RetryFailedPost::class)->execute($failedThreads->fresh()))->toBe(RetryOutcome::Queued);

    expect(data_get($failedThreads->fresh()->error_context, 'threads_workflow'))->toEqual($kept ? $workflow : null);
})->with([
    'timeout' => ['timeout', [PublishCheckpoint::PUBLISH_SENT => false], true],
    'platform unavailable' => ['platform_unavailable', [PublishCheckpoint::PUBLISH_SENT => false], true],
    'server error' => ['server_error', [PublishCheckpoint::PUBLISH_SENT => false], false],
    'server error after a publish that may have gone out' => ['server_error', [PublishCheckpoint::PUBLISH_SENT => true], true],
    'server error on a container checkpointed before the publish mark' => ['server_error', [], true],
]);

test('it keeps an Instagram container whose publish may have gone out whatever the failure, and drops one known not sent', function (string $category, array $mark, bool $kept): void {
    Bus::fake([PublishToSocialPlatform::class]);

    $workflow = [
        'stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER,
        'container_id' => 'container-123',
        ...$mark,
    ];
    $account = SocialAccount::factory()->instagram()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $failedInstagram = Post::factory()->forAccount($account, ContentType::InstagramFeed)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => [
            PublishCheckpoint::INSTAGRAM_WORKFLOW => $workflow,
            'category' => $category,
        ],
    ]);

    expect(app(RetryFailedPost::class)->execute($failedInstagram->fresh()))->toBe(RetryOutcome::Queued);

    expect(data_get($failedInstagram->fresh()->error_context, PublishCheckpoint::INSTAGRAM_WORKFLOW))->toEqual($kept ? $workflow : null);
})->with([
    'server error after a publish that may have gone out' => [ErrorCategory::ServerError->value, [PublishCheckpoint::PUBLISH_SENT => true], true],
    'token expired after a publish that may have gone out' => [ErrorCategory::TokenExpired->value, [PublishCheckpoint::PUBLISH_SENT => true], true],
    'unknown failure after a publish that may have gone out' => [ErrorCategory::Unknown->value, [PublishCheckpoint::PUBLISH_SENT => true], true],
    'server error on a container checkpointed before the publish mark' => [ErrorCategory::ServerError->value, [], true],
    'token expired on a container checkpointed before the publish mark' => [ErrorCategory::TokenExpired->value, [], true],
    'unknown failure on a container checkpointed before the publish mark' => [ErrorCategory::Unknown->value, [], true],
    'server error on a published container' => [ErrorCategory::ServerError->value, ['media_id' => 'published-media'], true],
    'token expired on a published container' => [ErrorCategory::TokenExpired->value, ['media_id' => 'published-media'], true],
    'unknown failure on a published container' => [ErrorCategory::Unknown->value, ['media_id' => 'published-media'], true],
    'server error on a container known not sent' => [ErrorCategory::ServerError->value, [PublishCheckpoint::PUBLISH_SENT => false], false],
]);

test('an admin retry of an Instagram post whose publish may have gone out reads its container and never makes a new one', function (): void {
    $account = SocialAccount::factory()->instagram()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'ig_123456789',
        'token_expires_at' => now()->addDays(60),
    ]);
    $failedInstagram = Post::factory()->forAccount($account, ContentType::InstagramFeed)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => [
            PublishCheckpoint::INSTAGRAM_WORKFLOW => ['stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'sent-container', PublishCheckpoint::PUBLISH_SENT => true],
            'category' => ErrorCategory::ServerError->value,
        ],
    ]);
    $graph = $account->platform->graphApiUrl();
    Http::fake(["{$graph}/sent-container?*" => Http::response(['status_code' => 'PUBLISHED'])]);

    expect(app(RetryFailedPost::class)->execute($failedInstagram->fresh()))->toBe(RetryOutcome::Queued);

    expect($failedInstagram->fresh()->status)->toBe(PostStatus::Published)
        ->and($failedInstagram->fresh()->platform_post_id)->toBe('sent-container');
    Http::assertNotSent(fn (Request $request): bool => $request->url() === "{$graph}/ig_123456789/media");
    Http::assertNotSent(fn (Request $request): bool => $request->url() === "{$graph}/ig_123456789/media_publish");
});

test('it keeps a pinterest upload checkpoint only when the failure can resume', function (string $category, bool $kept): void {
    Bus::fake([PublishToSocialPlatform::class]);

    $workflow = ['key' => 'media-key', 'media_id' => 'media-123'];
    $account = SocialAccount::factory()->pinterest()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $failedPinterest = Post::factory()->forAccount($account, ContentType::PinterestVideoPin)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => [
            'pinterest_workflow' => $workflow,
            'category' => $category,
        ],
    ]);

    expect(app(RetryFailedPost::class)->execute($failedPinterest->fresh()))->toBe(RetryOutcome::Queued);

    expect(data_get($failedPinterest->fresh()->error_context, 'pinterest_workflow'))->toEqual($kept ? $workflow : null);
})->with([
    'platform unavailable' => ['platform_unavailable', true],
    'job failed' => ['job_failed', true],
    'server error' => ['server_error', false],
    'media format' => ['media_format', false],
]);

test('it keeps a linkedin upload checkpoint only when the failure can resume', function (string $category, bool $kept): void {
    Bus::fake([PublishToSocialPlatform::class]);

    $upload = ['key' => 'media-key', 'urn' => 'urn:li:video:1'];
    $account = SocialAccount::factory()->linkedin()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $failedLinkedIn = Post::factory()->forAccount($account, ContentType::LinkedInPost)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => [
            'linkedin_media' => $upload,
            'category' => $category,
        ],
    ]);

    expect(app(RetryFailedPost::class)->execute($failedLinkedIn->fresh()))->toBe(RetryOutcome::Queued);

    expect(data_get($failedLinkedIn->fresh()->error_context, 'linkedin_media'))->toEqual($kept ? $upload : null);
})->with([
    'platform unavailable' => ['platform_unavailable', true],
    'job failed' => ['job_failed', true],
    'server error' => ['server_error', false],
    'media format' => ['media_format', false],
]);

test('it waits for a check on pinterest before retrying a pin that may be live, keeping its upload', function (string $category): void {
    Bus::fake([PublishToSocialPlatform::class]);

    $workflow = ['key' => 'media-key', 'media_id' => 'media-123'];
    $account = SocialAccount::factory()->pinterest()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $failedPinterest = Post::factory()->forAccount($account, ContentType::PinterestVideoPin)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => [
            'pinterest_workflow' => $workflow,
            'pinterest_pin_pending' => true,
            'category' => $category,
        ],
    ]);
    $retry = app(RetryFailedPost::class);

    expect($retry->check($failedPinterest->fresh()))->toBe(RetryCheck::PinterestPin)
        ->and($retry->execute($failedPinterest->fresh()))->toBe(RetryOutcome::AwaitsNetworkCheck);
    Bus::assertNotDispatched(PublishToSocialPlatform::class);

    expect($retry->execute($failedPinterest->fresh(), networkChecked: true))->toBe(RetryOutcome::Queued);

    expect($failedPinterest->fresh()->error_context)->toEqual(['pinterest_workflow' => $workflow]);
    Bus::assertDispatched(PublishToSocialPlatform::class);
})->with(['job_failed', 'server_error']);

test('it removes stale TikTok derivatives when there is no publish_id to resume', function (string $category): void {
    Bus::fake([PublishToSocialPlatform::class]);
    Storage::fake();

    $derivativePath = 'social-tiktok-photos/123e4567-e89b-12d3-a456-426614174000.jpg';
    Storage::put($derivativePath, 'temporary image');
    $account = SocialAccount::factory()->tiktok()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $failedTikTok = Post::factory()->tiktok()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => [
            'tiktok_derivative_paths' => [$derivativePath],
            'category' => $category,
        ],
    ]);

    expect(app(RetryFailedPost::class)->execute($failedTikTok->fresh()))->toBe(RetryOutcome::Queued);

    Storage::assertMissing($derivativePath);
    expect($failedTikTok->fresh()->publish_status)->toBe(PlatformStatus::Pending)
        ->and($failedTikTok->fresh()->error_context)->toBeNull();

    Bus::assertDispatched(PublishToSocialPlatform::class, fn (PublishToSocialPlatform $job): bool => $job->post->is($failedTikTok));
})->with(['unknown', 'platform_unavailable']);

test('it rejects posts that are not in a terminal failure state', function (): void {
    Bus::fake([PublishToSocialPlatform::class]);
    $post = Post::factory()->linkedin()->publishing()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]);

    expect(app(RetryFailedPost::class)->execute($post->fresh()))->toBe(RetryOutcome::NotRetryable);

    Bus::assertNotDispatched(PublishToSocialPlatform::class);
});

test('it queues nothing when the post changed after it was read', function (): void {
    Bus::fake([PublishToSocialPlatform::class]);
    $account = SocialAccount::factory()->threads()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $post = Post::factory()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => ['category' => 'rate_limit'],
    ]);
    $stale = $post->fresh();
    Post::query()->whereKey($post->id)->toBase()->update(['error_context' => json_encode(['category' => 'server_error'])]);

    expect(app(RetryFailedPost::class)->execute($stale))->toBe(RetryOutcome::ChangedMeanwhile)
        ->and($post->fresh()->status)->toBe(PostStatus::Failed)
        ->and($post->fresh()->error_context)->toEqual(['category' => 'server_error']);
    Bus::assertNotDispatched(PublishToSocialPlatform::class);
});

test('it retries a completely failed post', function (): void {
    Bus::fake([PublishToSocialPlatform::class]);
    $account = SocialAccount::factory()->threads()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $failedPlatform = Post::factory()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
    ]);

    expect(app(RetryFailedPost::class)->execute($failedPlatform->fresh()))->toBe(RetryOutcome::Queued);

    expect($failedPlatform->fresh()->status)->toBe(PostStatus::Publishing)
        ->and($failedPlatform->fresh()->publish_status)->toBe(PlatformStatus::Pending);

    Bus::assertDispatched(PublishToSocialPlatform::class, fn (PublishToSocialPlatform $job): bool => $job->post->is($failedPlatform));
});

test('it rejects a failed post without a channel', function (): void {
    Bus::fake([PublishToSocialPlatform::class]);
    $post = Post::factory()->failed()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]);

    expect(app(RetryFailedPost::class)->execute($post->fresh()))->toBe(RetryOutcome::NotRetryable);

    expect($post->fresh()->status)->toBe(PostStatus::Failed);
    Bus::assertNotDispatched(PublishToSocialPlatform::class);
});

test('a TikTok retry with a publish_id resumes instead of calling init', function (): void {
    $account = SocialAccount::factory()->tiktok()->create([
        'workspace_id' => $this->workspace->id,
        'username' => 'tiktoker',
        'token_expires_at' => now()->addDay(),
    ]);
    $failedTikTok = Post::factory()->tiktok()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'media' => [[
            'id' => 'test-media-video',
            'path' => 'media/2026-01/test-video.mp4',
            'url' => 'https://example.com/media/2026-01/test-video.mp4',
            'mime_type' => 'video/mp4',
            'original_filename' => 'test-video.mp4',
        ]],
        'error_context' => [
            'tiktok_publish_id' => 'pub_existing',
            'retry_count' => 120,
            'max_retries' => 120,
            'category' => 'platform_unavailable',
        ],
    ]);

    Mail::fake();
    Queue::fake();

    expect(app(RetryFailedPost::class)->execute($failedTikTok->fresh()))->toBe(RetryOutcome::Queued);

    $api = config('trypost.platforms.tiktok.api');
    Http::fake([
        $api.'/post/publish/status/fetch/' => Http::response([
            'data' => [
                'status' => 'PUBLISH_COMPLETE',
                'publicaly_available_post_id' => ['7000000000000000123'],
            ],
        ]),
    ]);

    (new PublishToSocialPlatform($failedTikTok->fresh()))->handle();

    expect($failedTikTok->fresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($failedTikTok->fresh()->platform_post_id)->toBe('7000000000000000123');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/init/'));
});

test('an Instagram retry with a workflow resumes instead of creating a container', function (): void {
    $account = SocialAccount::factory()->instagram()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'ig_123456789',
        'token_expires_at' => now()->addDays(60),
    ]);
    $failedInstagram = Post::factory()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
        'content_type' => ContentType::InstagramFeed,
        'error_context' => [
            'instagram_workflow' => [
                'stage' => 'final_container',
                'container_id' => 'container-123',
            ],
            'retry_count' => 90,
            'max_retries' => 90,
            'category' => 'platform_unavailable',
        ],
    ]);

    Mail::fake();
    Queue::fake();

    expect(app(RetryFailedPost::class)->execute($failedInstagram->fresh()))->toBe(RetryOutcome::Queued);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response(['status_code' => 'FINISHED'], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response(['id' => 'media-123456789'], 200),
        config('trypost.platforms.instagram.graph_api').'/media-123456789*' => Http::response([
            'permalink' => 'https://www.instagram.com/p/ABC123/',
        ], 200),
    ]);

    (new PublishToSocialPlatform($failedInstagram->fresh()))->handle();

    expect($failedInstagram->fresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($failedInstagram->fresh()->platform_post_id)->toBe('media-123456789');

    Http::assertNotSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/ig_123456789/media'));
});

test('it treats an empty TikTok publish_id as a new attempt', function (): void {
    Bus::fake([PublishToSocialPlatform::class]);
    Storage::fake();

    $derivativePath = 'social-tiktok-photos/123e4567-e89b-12d3-a456-426614174000.jpg';
    Storage::put($derivativePath, 'temporary image');
    $account = SocialAccount::factory()->tiktok()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $failedTikTok = Post::factory()->tiktok()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => [
            'tiktok_publish_id' => '',
            'tiktok_derivative_paths' => [$derivativePath],
            'category' => 'unknown',
        ],
    ]);

    expect(app(RetryFailedPost::class)->execute($failedTikTok->fresh()))->toBe(RetryOutcome::Queued);

    Storage::assertMissing($derivativePath);
    expect($failedTikTok->fresh()->publish_status)->toBe(PlatformStatus::Pending)
        ->and($failedTikTok->fresh()->error_context)->toBeNull();
});

test('it treats an empty Instagram workflow as a new attempt', function (): void {
    Bus::fake([PublishToSocialPlatform::class]);

    $account = SocialAccount::factory()->instagram()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $failedInstagram = Post::factory()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => [
            'instagram_workflow' => [],
            'category' => 'unknown',
        ],
    ]);

    expect(app(RetryFailedPost::class)->execute($failedInstagram->fresh()))->toBe(RetryOutcome::Queued);

    expect($failedInstagram->fresh()->publish_status)->toBe(PlatformStatus::Pending)
        ->and($failedInstagram->fresh()->error_context)->toBeNull();
});

test('it starts over when the failure category is not resumable', function (?string $category): void {
    Bus::fake([PublishToSocialPlatform::class]);

    $errorContext = ['tiktok_publish_id' => 'pub_dead'];

    if ($category !== null) {
        $errorContext['category'] = $category;
    }

    $account = SocialAccount::factory()->tiktok()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $failedTikTok = Post::factory()->tiktok()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => $errorContext,
    ]);

    expect(app(RetryFailedPost::class)->execute($failedTikTok->fresh()))->toBe(RetryOutcome::Queued);

    expect($failedTikTok->fresh()->publish_status)->toBe(PlatformStatus::Pending)
        ->and($failedTikTok->fresh()->error_context)->toBeNull();
})->with([
    'media format' => ['media_format'],
    'content policy' => ['content_policy'],
    'server error' => ['server_error'],
    'permission' => ['permission'],
    'rate limit' => ['rate_limit'],
    'unknown' => ['unknown'],
    'missing category' => [null],
]);

test('a TikTok retry after a remote FAILED starts a new publish', function (): void {
    Sleep::fake();

    $account = SocialAccount::factory()->tiktok()->create([
        'workspace_id' => $this->workspace->id,
        'username' => 'tiktoker',
        'token_expires_at' => now()->addDay(),
    ]);
    $failedTikTok = Post::factory()->tiktok()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'media' => [[
            'id' => 'test-media-video',
            'path' => 'media/2026-01/test-video.mp4',
            'url' => 'https://example.com/media/2026-01/test-video.mp4',
            'mime_type' => 'video/mp4',
            'original_filename' => 'test-video.mp4',
        ]],
        'error_context' => [
            'tiktok_publish_id' => 'pub_dead',
            'category' => 'media_format',
        ],
    ]);

    Mail::fake();
    Queue::fake();

    expect(app(RetryFailedPost::class)->execute($failedTikTok->fresh()))->toBe(RetryOutcome::Queued);

    expect($failedTikTok->fresh()->error_context)->toBeNull();

    $api = config('trypost.platforms.tiktok.api');
    Http::fake([
        $api.'/post/publish/video/init/' => Http::response([
            'data' => ['publish_id' => 'pub_fresh'],
        ], 200),
        $api.'/post/publish/status/fetch/' => Http::response([
            'data' => [
                'status' => 'PUBLISH_COMPLETE',
                'publicaly_available_post_id' => ['7000000000000000456'],
            ],
        ]),
    ]);

    (new PublishToSocialPlatform($failedTikTok->fresh()))->handle();

    expect($failedTikTok->fresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($failedTikTok->fresh()->platform_post_id)->toBe('7000000000000000456');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/init/'));
});

test('an Instagram retry after a container ERROR starts a new container', function (): void {
    $account = SocialAccount::factory()->instagram()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'ig_123456789',
        'token_expires_at' => now()->addDays(60),
    ]);
    $failedInstagram = Post::factory()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
        'content_type' => ContentType::InstagramFeed,
        'error_context' => [
            'instagram_workflow' => [
                'stage' => 'final_container',
                'container_id' => 'container-dead',
                PublishCheckpoint::PUBLISH_SENT => false,
            ],
            'category' => 'server_error',
        ],
    ]);

    Mail::fake();
    Queue::fake();

    expect(app(RetryFailedPost::class)->execute($failedInstagram->fresh()))->toBe(RetryOutcome::Queued);

    expect($failedInstagram->fresh()->error_context)->toBeNull();

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'container-fresh'], 200),
        config('trypost.platforms.instagram.graph_api').'/container-fresh*' => Http::response(['status_code' => 'FINISHED'], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response(['id' => 'media-456'], 200),
        config('trypost.platforms.instagram.graph_api').'/media-456*' => Http::response([
            'permalink' => 'https://www.instagram.com/p/DEF456/',
        ], 200),
    ]);

    (new PublishToSocialPlatform($failedInstagram->fresh()))->handle();

    expect($failedInstagram->fresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($failedInstagram->fresh()->platform_post_id)->toBe('media-456');

    Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/ig_123456789/media'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'container-dead'));
});

test('an Instagram retry after a resumed container reads ERROR or EXPIRED starts a new container', function (string $status, array $mark): void {
    config()->set('trypost.platforms.instagram.daily_post_limit', 1);
    $account = SocialAccount::factory()->instagram()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'ig_123456789',
        'token_expires_at' => now()->addDays(60),
    ]);
    $failedInstagram = Post::factory()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
        'content_type' => ContentType::InstagramFeed,
        'error_context' => [
            'instagram_workflow' => [
                'stage' => 'final_container',
                'container_id' => 'container-dead',
                ...$mark,
            ],
            'category' => 'platform_unavailable',
        ],
    ]);

    Mail::fake();
    Queue::fake();

    expect(app(RetryFailedPost::class)->execute($failedInstagram->fresh()))->toBe(RetryOutcome::Queued);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/container-dead*' => Http::response(['status_code' => $status], 200),
    ]);

    (new PublishToSocialPlatform($failedInstagram->fresh()))->handle();

    expect($failedInstagram->fresh()->publish_status)->toBe(PlatformStatus::Failed)
        ->and(PublishCheckpoint::mayHaveReachedNetwork($failedInstagram->fresh()->error_context))->toBeFalse()
        ->and(DailyPostingLimit::reachedBy(Post::factory()->forAccount($account)->scheduled()->create()))->toBeNull();

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/media_publish'));

    expect(app(RetryFailedPost::class)->execute($failedInstagram->fresh()))->toBe(RetryOutcome::Queued);

    expect($failedInstagram->fresh()->error_context)->toBeNull();

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'container-fresh'], 200),
        config('trypost.platforms.instagram.graph_api').'/container-fresh*' => Http::response(['status_code' => 'FINISHED'], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response(['id' => 'media-789'], 200),
        config('trypost.platforms.instagram.graph_api').'/media-789*' => Http::response([
            'permalink' => 'https://www.instagram.com/p/GHI789/',
        ], 200),
    ]);

    (new PublishToSocialPlatform($failedInstagram->fresh()))->handle();

    expect($failedInstagram->fresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($failedInstagram->fresh()->platform_post_id)->toBe('media-789');

    Http::assertSentCount(4);
    Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/ig_123456789/media_publish'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'container-dead'));
})->with([
    'EXPIRED, never sent' => ['EXPIRED', [PublishCheckpoint::PUBLISH_SENT => false]],
    'EXPIRED, publish sent' => ['EXPIRED', [PublishCheckpoint::PUBLISH_SENT => true]],
    'EXPIRED, checkpointed before the publish mark' => ['EXPIRED', []],
    'ERROR, publish sent' => ['ERROR', [PublishCheckpoint::PUBLISH_SENT => true]],
    'ERROR, checkpointed before the publish mark' => ['ERROR', []],
]);

test('a Threads retry after a resumed container reads ERROR starts a new container', function (array $mark): void {
    config()->set('trypost.platforms.threads.daily_post_limit', 1);
    $account = SocialAccount::factory()->threads()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => '123456789',
        'token_expires_at' => now()->addDays(60),
    ]);
    $failedThreads = Post::factory()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'content' => 'Hello from Threads!',
        'content_type' => ContentType::ThreadsPost,
        'error_context' => [
            'threads_workflow' => [
                'segment' => PublishCheckpoint::threadsSegment(ThreadProgress::hash('Hello from Threads!'), []),
                'stage' => 'final_container',
                'container_id' => 'container-dead',
                ...$mark,
            ],
            'category' => 'platform_unavailable',
        ],
    ]);
    $base = config('trypost.platforms.threads.graph_api');

    Mail::fake();
    Queue::fake();
    Sleep::fake();

    expect(app(RetryFailedPost::class)->execute($failedThreads->fresh()))->toBe(RetryOutcome::Queued);

    Http::fake(["{$base}/container-dead*" => Http::response(['status' => 'ERROR'])]);

    (new PublishToSocialPlatform($failedThreads->fresh()))->handle();

    expect($failedThreads->fresh()->publish_status)->toBe(PlatformStatus::Failed)
        ->and(PublishCheckpoint::mayHaveReachedNetwork($failedThreads->fresh()->error_context))->toBeFalse()
        ->and(DailyPostingLimit::reachedBy(Post::factory()->forAccount($account)->scheduled()->create()))->toBeNull();

    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/threads_publish'));

    expect(app(RetryFailedPost::class)->execute($failedThreads->fresh()))->toBe(RetryOutcome::Queued);

    expect($failedThreads->fresh()->error_context)->toBeNull();

    Http::fake([
        "{$base}/123456789/threads" => Http::response(['id' => 'container-fresh']),
        "{$base}/container-fresh*" => Http::response(['status' => 'FINISHED']),
        "{$base}/123456789/threads_publish" => Http::response(['id' => 'post-123']),
        "{$base}/post-123*" => Http::response(['permalink' => 'https://www.threads.net/@testuser/post/ABC123']),
    ]);

    (new PublishToSocialPlatform($failedThreads->fresh()))->handle();

    expect($failedThreads->fresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($failedThreads->fresh()->platform_post_id)->toBe('post-123');

    Http::assertSentCount(4);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'container-dead'));
})->with([
    'publish sent' => [[PublishCheckpoint::PUBLISH_SENT => true]],
    'checkpointed before the publish mark' => [[]],
]);

test('an Instagram resume of a published container completes without media_publish', function (): void {
    $account = SocialAccount::factory()->instagram()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'ig_123456789',
        'token_expires_at' => now()->addDays(60),
    ]);
    $failedInstagram = Post::factory()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'content_type' => ContentType::InstagramFeed,
        'error_context' => [
            'instagram_workflow' => [
                'stage' => 'final_container',
                'container_id' => 'container-123',
            ],
            'category' => 'platform_unavailable',
        ],
    ]);

    Mail::fake();
    Queue::fake();

    expect(app(RetryFailedPost::class)->execute($failedInstagram->fresh()))->toBe(RetryOutcome::Queued);

    Http::fake(function (Request $request) {
        if ($request->method() === 'GET' && str_contains($request->url(), '/container-123')) {
            return Http::response(['status_code' => 'PUBLISHED'], 200);
        }

        if ($request->method() === 'GET' && str_contains($request->url(), '/ig_123456789/media')) {
            return Http::response([
                'data' => [[
                    'id' => 'other-account-post',
                    'permalink' => 'https://www.instagram.com/p/WRONG/',
                ]],
            ], 200);
        }

        return Http::response(['error' => ['message' => 'unexpected']], 500);
    });

    (new PublishToSocialPlatform($failedInstagram->fresh()))->handle();

    expect($failedInstagram->fresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($failedInstagram->fresh()->platform_post_id)->toBe('container-123')
        ->and($failedInstagram->fresh()->platform_url)->toBeNull();

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/ig_123456789/media'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/media_publish'));
    Http::assertNotSent(fn ($request) => $request->method() === 'POST');
});

test('an Instagram resume of a checkpointed media id completes without media_publish', function (): void {
    $account = SocialAccount::factory()->instagram()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'ig_123456789',
        'token_expires_at' => now()->addDays(60),
    ]);
    $failedInstagram = Post::factory()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'content_type' => ContentType::InstagramFeed,
        'error_context' => [
            'instagram_workflow' => [
                'stage' => 'final_container',
                'container_id' => 'container-123',
                'media_id' => 'media-persisted',
            ],
            'category' => 'job_failed',
        ],
    ]);

    Mail::fake();
    Queue::fake();

    expect(app(RetryFailedPost::class)->execute($failedInstagram->fresh()))->toBe(RetryOutcome::Queued);

    Http::fake(function (Request $request) {
        if ($request->method() === 'GET' && str_contains($request->url(), '/media-persisted')) {
            return Http::response([
                'permalink' => 'https://www.instagram.com/p/PERSISTED/',
            ], 200);
        }

        return Http::response(['error' => ['message' => 'unexpected']], 500);
    });

    (new PublishToSocialPlatform($failedInstagram->fresh()))->handle();

    expect($failedInstagram->fresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($failedInstagram->fresh()->platform_post_id)->toBe('media-persisted')
        ->and($failedInstagram->fresh()->platform_url)->toBe('https://www.instagram.com/p/PERSISTED/');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/container-123'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/media_publish'));
    Http::assertNotSent(fn ($request) => $request->method() === 'POST');
});

test('it keeps the live segments of a thread whatever the failure category', function (?string $category): void {
    Bus::fake([PublishToSocialPlatform::class]);

    $progress = [['hash' => 'h0', 'id' => '1'], ['hash' => 'h1', 'id' => '2']];
    $account = SocialAccount::factory()->mastodon()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $failedMastodon = Post::factory()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => array_filter(['category' => $category, 'thread_progress' => $progress, 'failed_at' => now()->toIso8601String()]),
    ]);

    expect(app(RetryFailedPost::class)->execute($failedMastodon->fresh()))->toBe(RetryOutcome::Queued);

    expect($failedMastodon->fresh()->publish_status)->toBe(PlatformStatus::Pending)
        ->and($failedMastodon->fresh()->error_context)->toEqual(['thread_progress' => $progress]);
})->with([
    'media format' => ['media_format'],
    'timeout' => ['timeout'],
    'missing category' => [null],
]);

test('it drops the kept X media and alt text when the post failed for a reason other than the balance', function (): void {
    Bus::fake([PublishToSocialPlatform::class]);

    $account = SocialAccount::factory()->x()->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $failedX = Post::factory()->forAccount($account)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => [
            'category' => ErrorCategory::ServerError->value,
            PublishCheckpoint::X_MEDIA => ['photo' => 'media-1'],
            PublishCheckpoint::X_ALT_TEXT => ['media-1'],
        ],
    ]);

    expect(app(RetryFailedPost::class)->execute($failedX->fresh()))->toBe(RetryOutcome::Queued);

    expect($failedX->fresh()->error_context)->not->toHaveKey(PublishCheckpoint::X_MEDIA)
        ->and($failedX->fresh()->error_context)->not->toHaveKey(PublishCheckpoint::X_ALT_TEXT);
});
