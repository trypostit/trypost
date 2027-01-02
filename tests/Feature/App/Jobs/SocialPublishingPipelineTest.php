<?php

declare(strict_types=1);

use App\Actions\Analytics\UpsertAnalyticsPublication;
use App\Actions\Post\ImportExternalPosts;
use App\Actions\Post\RetryFailedPost;
use App\Enums\Post\PublishStatus as PlatformStatus;
use App\Enums\Post\RetryCheck;
use App\Enums\Post\RetryOutcome;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status as AccountStatus;
use App\Enums\TikTok\PrivacyLevel;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\LinkedInPublishException;
use App\Jobs\PublishPost;
use App\Jobs\PublishToSocialPlatform;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Publications\FacebookPublicationCollector;
use App\Services\Analytics\Collectors\Publications\InstagramPublicationCollector;
use App\Services\Analytics\Collectors\Publications\ThreadsPublicationCollector;
use App\Services\Social\BlueskyPublisher;
use App\Services\Social\ConnectionVerifier;
use App\Services\Social\Discord\DiscordPublisher;
use App\Services\Social\FacebookPublisher;
use App\Services\Social\GoogleBusinessPublisher;
use App\Services\Social\InstagramPublisher;
use App\Services\Social\LinkedInPagePublisher;
use App\Services\Social\LinkedInPublisher;
use App\Services\Social\MastodonPublisher;
use App\Services\Social\PinterestPublisher;
use App\Services\Social\Telegram\TelegramPublisher;
use App\Services\Social\ThreadsPublisher;
use App\Services\Social\TikTokPublisher;
use App\Services\Social\XPublisher;
use App\Services\Social\YouTubePublisher;
use App\Support\ChannelPermissions;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->freezeTime();
    Storage::fake();
    Exceptions::fake();
    config()->set('queue.default', 'database');

    // Exercise serialization, queue middleware and the worker on the test database.
    Queue::swap(Queue::getFacadeRoot()->queue);
    $this->publishingQueue = Queue::connection('database');
    $this->publishingWorker = app('queue.worker');
    Bus::fake()->except([PublishPost::class, PublishToSocialPlatform::class]);
    $this->workerOptions = new WorkerOptions(sleep: 0, maxTries: 1);
});

test('a pinterest video refused with code 1 after a long processing wait keeps its refusal retries and its upload', function () {
    $target = scheduledPinterestVideoTarget();
    $workflow = pinterestPipelineWorkflow($target, 'media-123');
    $target->update(['error_context' => [PublishCheckpoint::PINTEREST_WORKFLOW => $workflow, 'processing_retry_count' => 100]]);
    fakePinterestVideoPipeline(
        fn () => Http::response(['status' => 'succeeded']),
        fn () => Http::response(['code' => 1, 'message' => "Sorry! This site doesn't allow you to save Pins."], 400),
    );

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Retrying)
        ->and(data_get($target->error_context, 'ladder_retry_count'))->toBe(1)
        ->and(data_get($target->error_context, PublishCheckpoint::PINTEREST_WORKFLOW))->toBe($workflow);
    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST' && Str::endsWith($request->url(), '/v5/media'));
});

test('a pinterest video still processing after the job waits resumes on the same upload', function () {
    Sleep::fake();
    $target = scheduledPinterestVideoTarget();
    $reads = 0;
    fakePinterestVideoPipeline(function () use (&$reads) {
        $reads++;

        if ($reads <= 30) {
            return Http::response(['status' => 'processing']);
        }

        return Http::response(['status' => 'succeeded']);
    });

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Retrying)
        ->and(data_get($target->error_context, PublishCheckpoint::PINTEREST_WORKFLOW))->toBe(pinterestPipelineWorkflow($target, 'media-123'))
        ->and(data_get($target->error_context, 'retry_delay_seconds'))->toBe(60);

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($target->platform_post_id)->toBe('pin-123')
        ->and($target->error_context)->toBeNull();
    expect(Http::recorded(fn (Request $request): bool => $request->method() === 'POST' && Str::endsWith($request->url(), '/v5/media')))->toHaveCount(1)
        ->and(Http::recorded(fn (Request $request): bool => $request->url() === 'https://pinterest-media-upload.s3.amazonaws.com/upload'))->toHaveCount(1)
        ->and(Http::recorded(fn (Request $request): bool => Str::endsWith($request->url(), '/v5/pins')))->toHaveCount(1);
    Exceptions::assertNothingReported();
});

test('a pinterest video whose token expires on the status read after the upload resumes without uploading again', function () {
    Sleep::fake();
    $target = scheduledPinterestVideoTarget();
    $target->socialAccount->update(['token_expires_at' => now()->addDays(30)]);
    $this->mock(ConnectionVerifier::class)->shouldReceive('verify')->once();
    $reads = 0;
    fakePinterestVideoPipeline(function () use (&$reads) {
        $reads++;

        if ($reads === 1) {
            return Http::response(['message' => 'Access token has expired or been revoked'], 401);
        }

        return Http::response(['status' => 'succeeded']);
    });

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Published);
    expect(Http::recorded(fn (Request $request): bool => $request->method() === 'POST' && Str::endsWith($request->url(), '/v5/media')))->toHaveCount(1)
        ->and(Http::recorded(fn (Request $request): bool => $request->url() === 'https://pinterest-media-upload.s3.amazonaws.com/upload'))->toHaveCount(1);
});

test('a pinterest video still processing when its retries run out fails as taking too long', function () {
    Sleep::fake();
    $target = scheduledPinterestVideoTarget();
    $target->update(['error_context' => [
        PublishCheckpoint::PINTEREST_WORKFLOW => pinterestPipelineWorkflow($target, 'media-123'),
        'processing_retry_count' => 120,
    ]]);
    fakePinterestVideoPipeline(fn () => Http::response(['status' => 'processing']));

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Failed)
        ->and($target->error_message)->toBe('Pinterest took too long to process the video. Try again.');
    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST' && Str::endsWith($request->url(), '/v5/media'));
});

test('a pinterest video uploaded again after pinterest lost the first upload keeps the wait it already used', function () {
    Sleep::fake();
    $target = scheduledPinterestVideoTarget();
    $target->update(['error_context' => [
        PublishCheckpoint::PINTEREST_WORKFLOW => pinterestPipelineWorkflow($target, 'media-lost'),
        'processing_retry_count' => 120,
    ]]);
    fakePinterestVideoPipeline(function (Request $request) {
        if (Str::endsWith($request->url(), '/media-lost')) {
            return Http::response(['message' => 'Not found'], 404);
        }

        return Http::response(['status' => 'processing']);
    });

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Failed)
        ->and($target->error_message)->toBe('Pinterest took too long to process the video. Try again.');
    expect(Http::recorded(fn (Request $request): bool => $request->method() === 'POST' && Str::endsWith($request->url(), '/v5/media')))->toHaveCount(1);
});

test('a linkedin video still processing resumes on the same upload', function (Platform $platform) {
    $target = scheduledLinkedInVideoTarget($platform);
    $statuses = Http::sequence()->push(['status' => 'PROCESSING'])->push(['status' => 'PROCESSING'])->push(['status' => 'AVAILABLE']);
    fakeLinkedInVideoPipeline($statuses(...));

    foreach ([5, 15] as $delay) {
        (new PublishToSocialPlatform($target))->handle();

        expect($target->refresh()->publish_status)->toBe(PlatformStatus::Retrying)
            ->and(data_get($target->error_context, 'next_attempt_at'))->toBe(now()->addSeconds($delay)->toIso8601String())
            ->and(data_get($target->error_context, 'detail'))->toBe("{$platform->label()} video urn:li:video:1 is not ready: PROCESSING");
    }

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($target->platform_post_id)->toBe('urn:li:share:1')
        ->and($target->error_context)->toBeNull();
    expect(linkedInPipelineRequests('/rest/videos?action=initializeUpload'))->toHaveCount(1)
        ->and(linkedInPipelineRequests('/rest/posts'))->toHaveCount(1);
    Exceptions::assertNothingReported();
})->with([Platform::LinkedIn, Platform::LinkedInPage]);

test('a linkedin video the network cannot find yet is not uploaded again', function () {
    $target = scheduledLinkedInVideoTarget();
    $statuses = Http::sequence()->push(['message' => 'Not found'], 404)->push(['message' => 'Not found'], 404)->push(['status' => 'AVAILABLE']);
    fakeLinkedInVideoPipeline($statuses(...));

    (new PublishToSocialPlatform($target))->handle();
    (new PublishToSocialPlatform($target->refresh()))->handle();
    (new PublishToSocialPlatform($target->refresh()))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Published);
    expect(linkedInPipelineRequests('/rest/videos?action=initializeUpload'))->toHaveCount(1)
        ->and(linkedInPipelineRequests('/rest/posts'))->toHaveCount(1);
});

test('a linkedin comment keeps its own retries after a long processing wait', function () {
    $target = scheduledLinkedInVideoTarget();
    $target->update([
        'meta' => ['thread_replies' => [['text' => 'First comment', 'media' => []]]],
        'error_context' => [PublishCheckpoint::LINKEDIN_MEDIA => linkedInPipelineUpload($target), 'ladder_retry_count' => 8],
    ]);
    fakeLinkedInVideoPipeline(
        fn () => Http::response(['status' => 'AVAILABLE']),
        Http::sequence()->push(['message' => 'Not found'], 404)->push(null, 201, ['x-restli-id' => 'comment-1']),
    );

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Retrying)
        ->and(data_get($target->error_context, 'processing_retry_count'))->toBe(1);

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($target->thread_reply_ids)->toBe(['comment-1']);
    expect(linkedInPipelineRequests('/rest/posts'))->toHaveCount(1)
        ->and(linkedInPipelineRequests('/rest/videos?action=initializeUpload'))->toBeEmpty();
});

test('a linkedin video still processing when its retries run out fails with the last answer linkedin gave', function () {
    $target = scheduledLinkedInVideoTarget();
    $target->update(['error_context' => [PublishCheckpoint::LINKEDIN_MEDIA => linkedInPipelineUpload($target), 'ladder_retry_count' => 9]]);
    fakeLinkedInVideoPipeline(fn () => Http::response(['status' => 'PROCESSING', 'id' => 'urn:li:video:1']));

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Failed)
        ->and($target->error_message)->toBe('LinkedIn video processing did not complete in time.')
        ->and(data_get($target->error_context, 'platform_error_code'))->toBe('PROCESSING')
        ->and(data_get($target->error_context, 'raw_response'))->toBe('{"status":"PROCESSING","id":"urn:li:video:1"}');
    Exceptions::assertReported(LinkedInPublishException::class);
    expect(linkedInPipelineRequests('/rest/posts'))->toBeEmpty();
});

test('a pinterest pin interrupted before its answer fails asking to check the board', function (string $recovery) {
    $target = scheduledPinterestVideoTarget();
    $target->forceFill([
        'status' => PostStatus::Publishing,
        'publish_status' => PlatformStatus::Publishing,
        'updated_at' => now()->subHours(2),
        'publication_updated_at' => now()->subHours(2),
        'error_context' => [PublishCheckpoint::PINTEREST_PIN_PENDING => true],
    ])->save();

    if ($recovery === 'worker failure') {
        (new PublishToSocialPlatform($target))->failed(new RuntimeException('Worker timed out'));
    } else {
        $this->artisan('social:recover-stuck-posts')->assertSuccessful();
    }

    $failed = $target->fresh();
    expect($failed->status)->toBe(PostStatus::Failed)
        ->and($failed->error_message)->toBe(__('posts.errors.pinterest.pin_unconfirmed'))
        ->and(app(RetryFailedPost::class)->execute($failed))->toBe(RetryOutcome::AwaitsNetworkCheck);
})->with(['worker failure', 'stale publication']);

test('a linkedin post interrupted before its answer fails asking to check LinkedIn', function (string $recovery) {
    Http::fake();
    $target = scheduledPipelineTarget(Platform::LinkedIn);
    $target->forceFill([
        'status' => PostStatus::Publishing,
        'publish_status' => PlatformStatus::Publishing,
        'updated_at' => now()->subHours(2),
        'publication_updated_at' => now()->subHours(2),
        'error_context' => [PublishCheckpoint::LINKEDIN_POST_PENDING => true],
    ])->save();

    match ($recovery) {
        'worker failure' => (new PublishToSocialPlatform($target))->failed(new RuntimeException('Worker timed out')),
        'job delivered again' => (new PublishToSocialPlatform($target))->handle(),
        'stale publication' => $this->artisan('social:recover-stuck-posts')->assertSuccessful(),
    };

    $failed = $target->fresh();
    expect($failed->status)->toBe(PostStatus::Failed)
        ->and($failed->error_message)->toBe(__('posts.errors.linkedin.post_unconfirmed'))
        ->and(app(RetryFailedPost::class)->execute($failed))->toBe(RetryOutcome::AwaitsNetworkCheck)
        ->and(linkedInPipelineRequests('/rest/posts'))->toBeEmpty();
})->with(['worker failure', 'job delivered again', 'stale publication']);

test('a linkedin post confirmed missing is sent again', function () {
    Http::fake([config('trypost.platforms.linkedin.api').'/rest/posts' => Http::sequence()
        ->push(null, 503)
        ->push(null, 201, ['x-restli-id' => 'urn:li:share:2'])]);
    $target = scheduledPipelineTarget(Platform::LinkedIn);
    $target->forceFill(['status' => PostStatus::Publishing])->save();
    (new PublishToSocialPlatform($target))->handle();
    Queue::fake([PublishToSocialPlatform::class]);

    expect(app(RetryFailedPost::class)->check($target->fresh()))->toBe(RetryCheck::LinkedInPost)
        ->and(app(RetryFailedPost::class)->execute($target->fresh(), networkChecked: true))->toBe(RetryOutcome::Queued);

    (new PublishToSocialPlatform($target->fresh()))->handle();

    expect($target->fresh()->status)->toBe(PostStatus::Published)
        ->and($target->fresh()->platform_post_id)->toBe('urn:li:share:2');
});

function scheduledPipelineTarget(Platform $platform): Post
{
    $account = SocialAccount::factory()->create([
        'platform' => $platform,
        'scopes' => ChannelPermissions::missingFrom([], $platform, GatedFeature::Publish),
    ]);
    $contentType = ContentType::defaultFor($platform);
    $post = Post::factory()->forAccount($account, $contentType)->scheduled()->create([
        'user_id' => $account->workspace->user_id,
        'scheduled_at' => now()->subMinute(),
        'content' => 'Publishing pipeline regression',
        'meta' => $platform === Platform::TikTok ? ['privacy_level' => PrivacyLevel::SelfOnly->value] : [],
    ]);

    if ($contentType->requiresMedia()) {
        $factory = Media::factory()->ownedByPost($post)->stored();
        $meta = ['width' => 1080, 'height' => 1080, 'duration' => 15];
        if (in_array($platform, [Platform::TikTok, Platform::YouTube], true)) {
            $factory = $factory->video();
            $meta = [...$meta, 'height' => 1920];
        }
        $media = $factory->create(['meta' => $meta]);
        $post->update(['media' => [$media->toArray()]]);
    }

    return $post->fresh();
}

test('a published facebook photo is not imported again when publishing returned only the photo id', function () {
    $target = scheduledPipelineTarget(Platform::Facebook);
    $account = $target->socialAccount;
    $account->update(['scopes' => [...$account->scopes, 'pages_read_engagement']]);
    $media = Media::factory()->ownedByPost($target)->stored()->create(['size' => 100000]);
    $target->update(['media' => [$media->toArray()]]);
    $base = config('trypost.platforms.facebook.graph_api');

    Http::fake([
        "{$base}/{$account->platform_user_id}/photos" => Http::response(['id' => 'photo-123']),
        "{$base}/{$account->platform_user_id}/published_posts*" => Http::response(['data' => [[
            'id' => 'page_post-123',
            'status_type' => 'added_photos',
            'message' => $target->content,
            'created_time' => now()->toIso8601String(),
            'attachments' => ['data' => [[
                'type' => 'photo',
                'media_type' => 'photo',
                'target' => ['id' => 'photo-123'],
            ]]],
        ]]]),
    ]);

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($target->platform_post_id)->toBe('photo-123');

    $page = app(FacebookPublicationCollector::class)->page($account, null, now()->subDay()->toImmutable());
    app(UpsertAnalyticsPublication::class)->external($account, $page->publications[0]);

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and(Post::query()->imported()->count())->toBe(0)
        ->and($target->refresh()->status)->toBe(PostStatus::Published);
    Http::assertSentCount(2);
    Exceptions::assertNothingReported();
});

test('an instagram post on a channel Graph can no longer load asks to reconnect and is not reported', function () {
    $target = scheduledPipelineTarget(Platform::Instagram);
    $base = config('trypost.platforms.instagram.graph_api');

    Http::fake([
        "{$base}/{$target->socialAccount->platform_user_id}/media" => Http::response(['error' => [
            'message' => 'Unsupported post request.',
            'type' => 'GraphMethodException',
            'code' => 100,
            'error_subcode' => 33,
        ]], 400),
    ]);

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Failed)
        ->and($target->error_message)->toBe('Instagram could not access this channel. Reconnect it and try again.')
        ->and(data_get($target->error_context, 'category'))->toBe(ErrorCategory::Permission->value);
    Exceptions::assertNothingReported();
});

test('an instagram trial reel over its quota publishes the same container after the wait', function () {
    $target = scheduledPipelineTarget(Platform::Instagram);
    $accountId = $target->socialAccount->platform_user_id;
    $base = config('trypost.platforms.instagram.graph_api');

    Http::fake([
        "{$base}/{$accountId}/media" => Http::response(['id' => 'container-123']),
        "{$base}/container-123*" => Http::response(['status_code' => 'FINISHED']),
        "{$base}/{$accountId}/media_publish" => Http::sequence()
            ->push(['error' => ['message' => 'User is performing too many actions', 'type' => 'OAuthException', 'code' => 9, 'error_subcode' => 2207078]], 400)
            ->push(['id' => 'post-123']),
        "{$base}/post-123*" => Http::response(['permalink' => 'https://www.instagram.com/reel/ABC/']),
    ]);

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Retrying)
        ->and($target->retry_at->toIso8601String())->toBe(now()->addHour()->toIso8601String());

    $this->travel(1)->hour();
    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($target->platform_post_id)->toBe('post-123');
    expect(Http::recorded(fn (Request $request): bool => $request->url() === "{$base}/{$accountId}/media"))->toHaveCount(1);
    Exceptions::assertNothingReported();
});

test('a published threads post keeps its identity through a failed permalink lookup and later import', function () {
    $target = scheduledPipelineTarget(Platform::Threads);
    $account = $target->socialAccount;
    $account->update(['scopes' => [...$account->scopes, 'threads_basic']]);
    $base = config('trypost.platforms.threads.graph_api');

    Http::fake([
        "{$base}/{$account->platform_user_id}/threads" => Http::response(['id' => 'container-123']),
        "{$base}/container-123*" => Http::response(['status' => 'FINISHED']),
        "{$base}/{$account->platform_user_id}/threads_publish" => Http::response(['id' => 'post-123']),
        "{$base}/post-123*" => Http::failedConnection('Permalink connection lost'),
        "{$base}/{$account->platform_user_id}/threads?*" => Http::response(['data' => [[
            'id' => 'post-123',
            'media_type' => 'TEXT_POST',
            'text' => $target->content,
            'timestamp' => now()->toIso8601String(),
        ]]]),
    ]);

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($target->platform_post_id)->toBe('post-123')
        ->and($target->platform_url)->toBeNull();

    $page = app(ThreadsPublicationCollector::class)->page($account, null, now()->subDay()->toImmutable());
    app(UpsertAnalyticsPublication::class)->external($account, $page->publications[0]);

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and(Post::query()->imported()->count())->toBe(0)
        ->and($target->refresh()->status)->toBe(PostStatus::Published);
    expect(Http::recorded(fn (Request $request): bool => $request->method() === 'POST'
        && Str::endsWith($request->url(), '/threads_publish')))->toHaveCount(1);
    Exceptions::assertNothingReported();
});

test('a threads video still processing after the job waits resumes on the same container', function () {
    Sleep::fake();
    $target = scheduledPipelineTarget(Platform::Threads);
    $video = Media::factory()->ownedByPost($target)->stored()->video()->create(['meta' => ['width' => 1080, 'height' => 1920, 'duration' => 254]]);
    $target->update(['media' => [$video->toArray()]]);
    $account = $target->socialAccount;
    $base = config('trypost.platforms.threads.graph_api');
    $processing = Http::sequence();
    Collection::times(30, fn () => $processing->push(['status' => 'IN_PROGRESS']));
    $processing->push(['status' => 'FINISHED']);

    Http::fake([
        "{$base}/{$account->platform_user_id}/threads" => Http::response(['id' => 'container-123']),
        "{$base}/container-123*" => $processing,
        "{$base}/{$account->platform_user_id}/threads_publish" => Http::response(['id' => 'post-123']),
        "{$base}/post-123*" => Http::response(['permalink' => 'https://www.threads.net/@user/post/ABC']),
    ]);

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Retrying)
        ->and(data_get($target->error_context, 'threads_workflow.container_id'))->toBe('container-123')
        ->and(data_get($target->error_context, 'retry_delay_seconds'))->toBe(60);

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($target->platform_post_id)->toBe('post-123');
    expect(Http::recorded(fn (Request $request): bool => $request->method() === 'POST'
        && Str::endsWith($request->url(), '/threads')))->toHaveCount(1);
    Exceptions::assertNothingReported();
});

test('a threads reply still processing resumes on its own container while the post stays live', function () {
    Sleep::fake();
    $target = scheduledPipelineTarget(Platform::Threads);
    $target->update(['meta' => ['thread_replies' => ['Second']]]);
    $account = $target->socialAccount;
    $account->update(['scopes' => [...$account->scopes, 'threads_manage_replies']]);
    $base = config('trypost.platforms.threads.graph_api');
    $replyProcessing = Http::sequence();
    Collection::times(30, fn () => $replyProcessing->push(['status' => 'IN_PROGRESS']));
    $replyProcessing->push(['status' => 'FINISHED']);

    Http::fake([
        "{$base}/{$account->platform_user_id}/threads" => Http::sequence()->push(['id' => 'container-1'])->push(['id' => 'container-2']),
        "{$base}/container-1*" => Http::response(['status' => 'FINISHED']),
        "{$base}/container-2*" => $replyProcessing,
        "{$base}/{$account->platform_user_id}/threads_publish" => Http::sequence()->push(['id' => 'post-1'])->push(['id' => 'post-2']),
        "{$base}/post-*" => Http::response(['permalink' => 'https://www.threads.net/@user/post/ABC']),
    ]);

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Retrying)
        ->and(data_get($target->error_context, 'threads_workflow.container_id'))->toBe('container-2')
        ->and(data_get($target->error_context, 'thread_progress.0.id'))->toBe('post-1');

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($target->platform_post_id)->toBe('post-1')
        ->and($target->thread_reply_ids)->toBe(['post-2']);
    expect(Http::recorded(fn (Request $request): bool => $request->method() === 'POST'
        && Str::endsWith($request->url(), '/threads')))->toHaveCount(2);
    expect(Http::recorded(fn (Request $request): bool => $request->method() === 'POST'
        && Str::endsWith($request->url(), '/threads_publish')))->toHaveCount(2);
});

test('a threads container still processing when its retries run out fails as taking too long', function () {
    Sleep::fake();
    $target = scheduledPipelineTarget(Platform::Threads);
    $target->update(['error_context' => [
        'threads_workflow' => [
            'segment' => PublishCheckpoint::threadsSegment(ThreadProgress::hash($target->content), []),
            'stage' => 'final_container',
            'container_id' => 'container-123',
            PublishCheckpoint::PUBLISH_SENT => false,
        ],
        'processing_retry_count' => 120,
    ]]);
    $base = config('trypost.platforms.threads.graph_api');
    Http::fake(["{$base}/container-123*" => Http::response(['status' => 'IN_PROGRESS'])]);

    (new PublishToSocialPlatform($target))->handle();

    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Failed)
        ->and($target->error_message)->toBe('Threads took too long to process the media. Please try again.');
});

test('instagram does not duplicate a captionless publication after losing its media id', function (Platform $platform, ContentType $contentType) {
    $target = scheduledPipelineTarget($platform);
    $target->update(['content' => '']);
    $target->update([
        'content_type' => $contentType,
        'error_context' => ['instagram_workflow' => [
            'stage' => 'final_container',
            'container_id' => 'container-123',
        ]],
    ]);
    $account = $target->socialAccount;
    $account->update(['scopes' => [...$account->scopes, 'instagram_basic', 'instagram_business_basic']]);
    $base = $platform->graphApiUrl();
    $story = $contentType === ContentType::InstagramStory;
    $discovered = [[
        'id' => 'media-123',
        'media_type' => 'IMAGE',
        'timestamp' => now()->toIso8601String(),
    ]];

    Http::fake([
        "{$base}/container-123*" => Http::sequence()
            ->push(['status_code' => 'FINISHED'])
            ->push(['status_code' => 'PUBLISHED']),
        "{$base}/{$account->platform_user_id}/media_publish" => Http::failedConnection('Publish response lost'),
        "{$base}/{$account->platform_user_id}/media?*" => Http::response(['data' => $story ? [] : $discovered]),
        "{$base}/{$account->platform_user_id}/stories?*" => Http::response(['data' => $story ? $discovered : []]),
    ]);

    (new PublishToSocialPlatform($target))->handle();
    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Retrying);

    $page = app(InstagramPublicationCollector::class)->page($account, null, now()->subDay()->toImmutable());
    expect($page->publications)->toHaveCount(1);
    $publication = app(UpsertAnalyticsPublication::class)->external($account, $page->publications[0]);

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and($publication->refresh()->post_id)->toBeNull();

    $this->travel(61)->seconds();
    (new PublishToSocialPlatform($target))->handle();
    expect($target->refresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($target->platform_post_id)->toBe('container-123');

    expect(ImportExternalPosts::execute($account))->toBe([])
        ->and(Post::query()->imported()->count())->toBe(0)
        ->and($publication->refresh()->post_id)->toBeNull()
        ->and($target->refresh()->platform_post_id)->toBe('container-123');
})->with([
    'Instagram feed' => [Platform::Instagram, ContentType::InstagramFeed],
    'Instagram story' => [Platform::Instagram, ContentType::InstagramStory],
    'Instagram Facebook feed' => [Platform::InstagramFacebook, ContentType::InstagramFeed],
    'Instagram Facebook story' => [Platform::InstagramFacebook, ContentType::InstagramStory],
]);

test('each network queue consumes scheduled posts and delayed retries through the worker', function (Platform $platform, string $publisherClass) {
    $retrying = scheduledPipelineTarget($platform);
    $broken = scheduledPipelineTarget($platform);
    $retryCalls = 0;
    $publisher = Mockery::mock($publisherClass);
    $publisher->shouldReceive('publish')->times(4)->andReturnUsing(function (Post $target) use ($retrying, $broken, &$retryCalls): array {
        if ($target->is($retrying) && ++$retryCalls === 1) {
            throw new PlatformUnavailableException('Temporary outage');
        }
        if ($target->is($broken)) {
            throw new RuntimeException('Unexpected publisher failure');
        }

        return ['id' => 'published-'.$target->id, 'url' => 'https://example.com/published'];
    });
    $this->app->instance($publisherClass, $publisher);

    expect(config('horizon.defaults.supervisor-1.queue'))->toContain('default')
        ->and(config('horizon.defaults.social-publishing.queue'))->toContain($platform->queue());

    $this->artisan('posts:process-scheduled')->assertSuccessful();
    expect($this->publishingQueue->size('default'))->toBe(2);

    for ($i = 0; $i < 2; $i++) {
        $this->publishingWorker->runNextJob('database', 'default', $this->workerOptions);
    }

    expect($this->publishingQueue->size('default'))->toBe(0)
        ->and($this->publishingQueue->size($platform->queue()))->toBe(2);

    for ($i = 0; $i < 2; $i++) {
        $this->publishingWorker->runNextJob('database', $platform->queue(), $this->workerOptions);
    }

    expect($retrying->refresh()->publish_status)->toBe(PlatformStatus::Retrying)
        ->and($broken->refresh()->publish_status)->toBe(PlatformStatus::Failed)
        ->and($this->publishingQueue->pendingSize($platform->queue()))->toBe(0)
        ->and($this->publishingQueue->delayedSize($platform->queue()))->toBe(1);

    $healthy = scheduledPipelineTarget($platform);
    $this->artisan('posts:process-scheduled')->assertSuccessful();
    $this->publishingWorker->runNextJob('database', 'default', $this->workerOptions);
    $this->publishingWorker->runNextJob('database', $platform->queue(), $this->workerOptions);

    expect($healthy->refresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($healthy->status)->toBe(PostStatus::Published);

    $this->travel(10)->minutes();
    $this->publishingWorker->runNextJob('database', $platform->queue(), $this->workerOptions);

    expect($retrying->refresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($retrying->status)->toBe(PostStatus::Published)
        ->and($this->publishingQueue->size($platform->queue()))->toBe(0);
    $this->assertDatabaseCount('failed_jobs', 0);
})->with([
    'LinkedIn' => [Platform::LinkedIn, LinkedInPublisher::class],
    'LinkedIn pages' => [Platform::LinkedInPage, LinkedInPagePublisher::class],
    'X' => [Platform::X, XPublisher::class],
    'TikTok' => [Platform::TikTok, TikTokPublisher::class],
    'YouTube' => [Platform::YouTube, YouTubePublisher::class],
    'Facebook' => [Platform::Facebook, FacebookPublisher::class],
    'Instagram' => [Platform::Instagram, InstagramPublisher::class],
    'Instagram via Facebook' => [Platform::InstagramFacebook, InstagramPublisher::class],
    'Threads' => [Platform::Threads, ThreadsPublisher::class],
    'Pinterest' => [Platform::Pinterest, PinterestPublisher::class],
    'Bluesky' => [Platform::Bluesky, BlueskyPublisher::class],
    'Mastodon' => [Platform::Mastodon, MastodonPublisher::class],
    'Telegram' => [Platform::Telegram, TelegramPublisher::class],
    'Discord' => [Platform::Discord, DiscordPublisher::class],
    'Google Business' => [Platform::GoogleBusiness, GoogleBusinessPublisher::class],
]);

test('the TikTok worker publishes through the real publisher and token refresh flow', function (string $scenario) {
    Sleep::fake();

    $affected = scheduledPipelineTarget(Platform::TikTok);
    $affected->socialAccount->update(['token_expires_at' => now()->subMinute(), 'refresh_token' => 'affected-refresh']);
    $refreshCalls = 0;

    Http::fake(function (Request $request) use ($scenario, &$refreshCalls) {
        if (str_ends_with($request->url(), '/oauth/token/')) {
            $refreshCalls++;
            if ($scenario === 'dead refresh') {
                return Http::response(['error' => 'invalid_grant', 'error_description' => 'Refresh token revoked']);
            }
            if ($scenario === 'temporary refresh' && $refreshCalls === 1) {
                return Http::response(['error' => 'server_error'], 503);
            }

            return Http::response(['access_token' => 'renewed-token', 'refresh_token' => 'rotated-refresh', 'expires_in' => 86400]);
        }
        if (str_ends_with($request->url(), '/post/publish/video/init/')) {
            return Http::response(['data' => ['publish_id' => $request->hasHeader('Authorization', 'Bearer renewed-token') ? 'affected-publish' : 'healthy-publish']]);
        }
        if (str_ends_with($request->url(), '/post/publish/status/fetch/')) {
            return Http::response(['data' => ['status' => 'PUBLISH_COMPLETE', 'publicaly_available_post_id' => [$request['publish_id'].'-public']]]);
        }

        throw new RuntimeException('Unexpected TikTok request: '.$request->url());
    });

    $this->artisan('posts:process-scheduled')->assertSuccessful();
    $this->publishingWorker->runNextJob('database', 'default', $this->workerOptions);
    $this->publishingWorker->runNextJob('database', Platform::TikTok->queue(), $this->workerOptions);

    $healthy = scheduledPipelineTarget(Platform::TikTok);
    $this->artisan('posts:process-scheduled')->assertSuccessful();
    $this->publishingWorker->runNextJob('database', 'default', $this->workerOptions);
    $this->publishingWorker->runNextJob('database', Platform::TikTok->queue(), $this->workerOptions);

    expect($healthy->refresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($healthy->socialAccount->status)->toBe(AccountStatus::Connected)
        ->and($healthy->status)->toBe(PostStatus::Published);

    if ($scenario === 'temporary refresh') {
        expect($affected->refresh()->publish_status)->toBe(PlatformStatus::Retrying)
            ->and($affected->socialAccount->status)->toBe(AccountStatus::Connected);
        $this->travel(10)->minutes();
        $this->publishingWorker->runNextJob('database', Platform::TikTok->queue(), $this->workerOptions);
    }

    expect($affected->refresh()->publish_status)->toBe($scenario === 'dead refresh' ? PlatformStatus::Failed : PlatformStatus::Published)
        ->and($affected->socialAccount->status)->toBe($scenario === 'dead refresh' ? AccountStatus::TokenExpired : AccountStatus::Connected)
        ->and($this->publishingQueue->size(Platform::TikTok->queue()))->toBe(0);
    expect(Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/post/publish/video/init/')))
        ->toHaveCount($scenario === 'dead refresh' ? 1 : 2);
    $this->assertDatabaseCount('failed_jobs', 0);
})->with(['successful refresh', 'dead refresh', 'temporary refresh']);

function scheduledPinterestVideoTarget(): Post
{
    $target = scheduledPipelineTarget(Platform::Pinterest);
    $video = Media::factory()->ownedByPost($target)->stored()->video()->create(['meta' => ['width' => 1080, 'height' => 1920, 'duration' => 60]]);
    $target->update([
        'content_type' => ContentType::PinterestVideoPin,
        'meta' => ['board_id' => 'board-123'],
        'media' => [$video->toArray()],
    ]);

    return $target->fresh();
}

/**
 * @return array{key: string, media_id: string}
 */
function pinterestPipelineWorkflow(Post $target, string $mediaId): array
{
    $media = $target->mediaItems->first();

    return ['key' => PublishCheckpoint::uploadedMediaKey($media->id, $media->url), 'media_id' => $mediaId];
}

function fakePinterestVideoPipeline(Closure $status, ?Closure $pin = null): void
{
    $s3UploadUrl = 'https://pinterest-media-upload.s3.amazonaws.com/upload';
    $mediaUrl = config('trypost.platforms.pinterest.api').'/media';

    Http::fake(function (Request $request) use ($s3UploadUrl, $mediaUrl, $status, $pin) {
        if ($request->method() === 'POST' && $request->url() === $mediaUrl) {
            return Http::response(['media_id' => 'media-123', 'upload_url' => $s3UploadUrl, 'upload_parameters' => []], 201);
        }

        if ($request->url() === $s3UploadUrl) {
            return Http::response('', 204);
        }

        if (Str::startsWith($request->url(), "{$mediaUrl}/")) {
            return $status($request);
        }

        if (Str::contains($request->url(), '/v5/pins')) {
            return filled($pin) ? $pin($request) : Http::response(['id' => 'pin-123'], 201);
        }

        return Http::response('fake-video-content', 200);
    });
}

function scheduledLinkedInVideoTarget(Platform $platform = Platform::LinkedIn): Post
{
    $target = scheduledPipelineTarget($platform);
    $target->socialAccount->update(['token_expires_at' => now()->addDays(30), 'meta' => ['organization_id' => '123456']]);
    $video = Media::factory()->ownedByPost($target)->stored()->video()->create(['meta' => ['width' => 1080, 'height' => 1920, 'duration' => 60]]);
    $target->update(['media' => [$video->toArray()]]);

    return $target->fresh();
}

/**
 * @return array{key: string, urn: string}
 */
function linkedInPipelineUpload(Post $target): array
{
    $media = $target->mediaItems->first();

    return ['key' => PublishCheckpoint::uploadedMediaKey($media->id, $media->url), 'urn' => 'urn:li:video:1'];
}

function fakeLinkedInVideoPipeline(Closure $status, ?ResponseSequence $comment = null): void
{
    $uploadUrl = 'https://www.linkedin.com/dms/upload/video/1';

    Http::fake(function (Request $request) use ($status, $comment, $uploadUrl) {
        if (Str::endsWith($request->url(), '/rest/videos?action=initializeUpload')) {
            return Http::response(['value' => [
                'video' => 'urn:li:video:1',
                'uploadToken' => '',
                'uploadInstructions' => [['uploadUrl' => $uploadUrl, 'firstByte' => 0, 'lastByte' => 9]],
            ]]);
        }

        if (Str::contains($request->url(), '/rest/videos/')) {
            return $status($request);
        }

        if (Str::endsWith($request->url(), '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:1']);
        }

        if (filled($comment) && Str::endsWith($request->url(), '/comments')) {
            return $comment($request);
        }

        return Http::response('fake-video-content', 200, ['etag' => 'etag-1']);
    });
}

function linkedInPipelineRequests(string $path): Collection
{
    return Http::recorded(fn (Request $request): bool => Str::endsWith($request->url(), $path));
}
