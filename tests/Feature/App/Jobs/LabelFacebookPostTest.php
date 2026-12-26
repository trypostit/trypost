<?php

declare(strict_types=1);

use App\Enums\Facebook\AiLabelFailure;
use App\Enums\Post\PublishStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Status as AccountStatus;
use App\Jobs\LabelFacebookPost;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Social\CoverRetry;
use App\Support\Social\FacebookAiLabel;
use App\Support\Social\FacebookCover;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->account = SocialAccount::factory()->facebook()->create(['platform_user_id' => 'page_123']);
});

function livePostToLabel(SocialAccount $account, array $attributes = []): Post
{
    return Post::factory()->forAccount($account, ContentType::FacebookPost)->published()->create([
        'platform_post_id' => 'page_123_1',
        'meta' => ['is_ai_generated' => true],
        'media' => [],
        ...$attributes,
    ]);
}

function liveVideoToLabel(SocialAccount $account): Post
{
    return livePostToLabel($account, [
        'platform_post_id' => 'video_123',
        'media' => [[
            'id' => 'video-1',
            'path' => 'medias/video.mp4',
            'url' => 'https://cdn.test/medias/video.mp4',
            'type' => 'video',
            'mime_type' => 'video/mp4',
        ]],
    ]);
}

function labelGraphUrl(string $path): string
{
    return config('trypost.platforms.facebook.graph_api')."/{$path}";
}

function runLabelFacebookPost(Post $post, int $attempt = 1): LabelFacebookPost
{
    $job = (new LabelFacebookPost($post))->withFakeQueueInteractions();
    $job->job->attempts = $attempt;
    app()->call([$job, 'handle']);

    return $job;
}

function facebookLabelFailure(Post $post): ?array
{
    return data_get($post->fresh()->error_context, FacebookAiLabel::FAILURE);
}

function expectLabelWarning(Post $post, AiLabelFailure $reason): void
{
    expect(FacebookAiLabel::hasWarning($post->fresh()->error_context))->toBeTrue()
        ->and(facebookLabelFailure($post))->toMatchArray(['reason' => $reason->value])
        ->and($post->fresh()->publish_status)->toBe(PublishStatus::Published);
}

test('a live post is labeled by editing it, with nothing but the label', function (array $media): void {
    Http::fake([labelGraphUrl('page_123_1') => Http::response(['success' => true])]);
    $post = livePostToLabel($this->account, ['media' => $media]);

    runLabelFacebookPost($post)->assertNotReleased();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === labelGraphUrl('page_123_1')
        && $request->data() === ['access_token' => $this->account->access_token, 'is_ai_generated' => true]);
    expect($post->fresh()->error_context)->toBeNull();
})->with([
    'text' => [[]],
    'photo' => [[[
        'id' => 'photo-1',
        'path' => 'medias/photo.jpg',
        'url' => 'https://cdn.test/medias/photo.jpg',
        'type' => 'image',
        'mime_type' => 'image/jpeg',
    ]]],
]);

test('a feed video is labeled on its page post once facebook has processed it', function (): void {
    Http::fake([
        labelGraphUrl('video_123?*') => Http::response(['status' => ['video_status' => 'ready'], 'post_id' => '987']),
        labelGraphUrl('page_123_987') => Http::response(['success' => true]),
    ]);
    $post = liveVideoToLabel($this->account);

    runLabelFacebookPost($post)->assertNotReleased();

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === labelGraphUrl('page_123_987')
        && data_get($request->data(), 'is_ai_generated') === true);
    expect($post->fresh())
        ->error_context->toBeNull()
        ->platform_post_id->toBe('video_123');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && data_get($request->data(), 'fields') === 'status,post_id');
});

test('a feed video that cannot take the label yet is checked again a minute later', function (array $video): void {
    Http::fake([labelGraphUrl('video_123?*') => Http::response($video)]);
    $post = liveVideoToLabel($this->account);

    runLabelFacebookPost($post)->assertReleased(LabelFacebookPost::CHECK_EVERY_SECONDS);

    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');
    expect($post->fresh()->error_context)->toBeNull();
})->with([
    'still processing' => [['status' => ['video_status' => 'processing'], 'post_id' => '987']],
    'ready without its post yet' => [['status' => ['video_status' => 'ready']]],
]);

test('a feed video facebook could not process keeps a warning', function (): void {
    Http::fake([labelGraphUrl('video_123?*') => Http::response(['status' => ['video_status' => 'error'], 'post_id' => '987'])]);
    $post = liveVideoToLabel($this->account);

    runLabelFacebookPost($post)->assertNotReleased();

    expectLabelWarning($post, AiLabelFailure::ProcessingFailed);
});

test('a video still processing after 29 minutes is checked once more', function (): void {
    Http::fake([labelGraphUrl('video_123?*') => Http::response(['status' => ['video_status' => 'processing'], 'post_id' => '987'])]);

    runLabelFacebookPost(liveVideoToLabel($this->account), 29)->assertReleased(LabelFacebookPost::CHECK_EVERY_SECONDS);
});

test('a try has time for its slowest requests and ends before redis hands the job to another worker', function (): void {
    $timeout = (new LabelFacebookPost(livePostToLabel($this->account)))->timeout;

    expect($timeout)->toBeGreaterThan(2 * 3 * 120)
        ->and($timeout)->toBeLessThan(config('queue.connections.redis.retry_after'));
});

test('a video status that fails for now is read again', function (): void {
    Http::fake([labelGraphUrl('video_123?*') => Http::response('', 503)]);
    $post = liveVideoToLabel($this->account);

    runLabelFacebookPost($post)->assertReleased(CoverRetry::delayAfter(1));

    expect($post->fresh()->error_context)->toBeNull();
});

test('an expired token on the video status leaves a warning', function (): void {
    Http::fake([labelGraphUrl('video_123?*') => Http::response(['error' => ['message' => 'Session expired', 'code' => 190]], 400)]);
    $post = liveVideoToLabel($this->account);

    runLabelFacebookPost($post)->assertNotReleased();

    expectLabelWarning($post, AiLabelFailure::TokenExpired);
});

test('a video still processing on the last try leaves a warning instead of another check', function (): void {
    Http::fake([labelGraphUrl('video_123?*') => Http::response(['status' => ['video_status' => 'processing'], 'post_id' => '987'])]);
    $post = liveVideoToLabel($this->account);

    runLabelFacebookPost($post, (new LabelFacebookPost($post))->tries)->assertNotReleased();

    expectLabelWarning($post, AiLabelFailure::GaveUp);
});

test('a label facebook refuses leaves a warning with its answer, and is not tried again', function (): void {
    Http::fake([labelGraphUrl('page_123_1') => Http::response(['error' => ['message' => 'Content editing is not supported', 'code' => 100]], 400)]);
    $post = livePostToLabel($this->account);

    runLabelFacebookPost($post)->assertNotReleased();

    expectLabelWarning($post, AiLabelFailure::Refused);
    expect(facebookLabelFailure($post))->toMatchArray(['platform_error_code' => '100']);
});

test('a label that fails for now is tried again without a warning', function (Closure $response): void {
    Http::fake([labelGraphUrl('page_123_1') => $response()]);
    $post = livePostToLabel($this->account);

    runLabelFacebookPost($post)->assertReleased(CoverRetry::delayAfter(1));

    expect($post->fresh()->error_context)->toBeNull();
})->with([
    'a server error' => [fn () => Http::response('', 503)],
    'a rate limit' => [fn () => Http::response(['error' => ['message' => 'Too many calls', 'code' => 32]], 400)],
    'facebook unreachable' => [fn () => Http::failedConnection()],
]);

test('each later try waits longer, up to ten minutes', function (int $attempt, int $seconds): void {
    Http::fake([labelGraphUrl('page_123_1') => Http::response('', 503)]);

    runLabelFacebookPost(livePostToLabel($this->account), $attempt)->assertReleased($seconds);
})->with(['second' => [2, 120], 'twelfth' => [12, 600]]);

test('a rate limit waits until facebook says the page regains access', function (int $code): void {
    $this->freezeTime();
    Http::fake([labelGraphUrl('page_123_1') => Http::response(
        ['error' => ['message' => 'Limit', 'code' => $code]],
        400,
        ['X-Business-Use-Case-Usage' => json_encode(['page_123' => [['type' => 'pages', 'estimated_time_to_regain_access' => 20]]])],
    )]);
    $post = livePostToLabel($this->account);

    runLabelFacebookPost($post)->assertReleased(20 * 60);

    expect($post->fresh()->error_context)->toBeNull();
})->with(['341' => 341, '613' => 613, '1349125' => 1349125, '80001' => 80001]);

test('a label that keeps failing for now leaves a warning after the last try', function (): void {
    Http::fake([labelGraphUrl('page_123_1') => Http::response('', 503)]);
    $post = livePostToLabel($this->account);

    runLabelFacebookPost($post, (new LabelFacebookPost($post))->tries)->assertNotReleased();

    expectLabelWarning($post, AiLabelFailure::GaveUp);
    expect(facebookLabelFailure($post))->toMatchArray(['http_status' => 503]);
});

test('an expired token leaves a warning', function (): void {
    Http::fake([labelGraphUrl('page_123_1') => Http::response(['error' => ['message' => 'Session expired', 'code' => 190]], 400)]);
    $post = livePostToLabel($this->account);

    runLabelFacebookPost($post)->assertNotReleased();

    expectLabelWarning($post, AiLabelFailure::TokenExpired);
});

test('a channel disconnected before the label leaves a warning and asks facebook nothing', function (): void {
    Http::fake();
    $post = livePostToLabel($this->account);
    $this->account->update(['status' => AccountStatus::Disconnected]);

    runLabelFacebookPost($post)->assertNotReleased();

    Http::assertNothingSent();
    expectLabelWarning($post, AiLabelFailure::NotConnected);
});

test('a post that does not await the label asks facebook nothing', function (array $attributes): void {
    Http::fake();
    $post = livePostToLabel($this->account, $attributes);

    runLabelFacebookPost($post)->assertNotReleased();

    Http::assertNothingSent();
    expect($post->fresh()->error_context)->toBeNull();
})->with([
    'switched off' => [['meta' => ['is_ai_generated' => false]]],
    'a reel' => [['content_type' => ContentType::FacebookReel]],
    'deleted on facebook' => [['publish_status' => PublishStatus::Deleted]],
]);

test('a job that dies leaves a warning and keeps what the post already recorded', function (): void {
    $post = livePostToLabel($this->account, ['error_context' => [FacebookCover::WARNING => true]]);

    (new LabelFacebookPost($post))->failed(null);

    expectLabelWarning($post, AiLabelFailure::GaveUp);
    expect(data_get($post->fresh()->error_context, FacebookCover::WARNING))->toBeTrue();
});
