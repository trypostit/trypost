<?php

declare(strict_types=1);

use App\Enums\Post\Origin;
use App\Enums\Post\PublishStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Status as AccountStatus;
use App\Exceptions\TokenExpiredException;
use App\Http\Resources\App\PostCardResource;
use App\Jobs\SetYouTubeSubtitles;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Services\Social\ConnectionVerifier;
use App\Support\Social\CoverRetry;
use App\Support\Social\YouTubeSubtitles;
use Google\Client;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const YOUTUBE_CAPTIONS_URL = 'https://youtube.googleapis.com/upload/youtube/v3/captions*';
const SUBTITLE_TEXT = "1\n00:00:00,300 --> 00:00:01,500\nصباح الخير\n\n2\n00:00:02,000 --> 00:00:03,500\nHello again\n";

beforeEach(function () {
    $this->account = SocialAccount::factory()->youtube()->create(['token_expires_at' => now()->addDay()]);
    $this->post = Post::factory()->forAccount($this->account, ContentType::YouTubeShort)->published()->create([
        'platform_post_id' => 'short-id',
        'meta' => ['subtitles' => ['language' => 'ar', 'content' => SUBTITLE_TEXT, 'file_name' => 'morning.srt']],
    ]);
});

function runSetYouTubeSubtitles(Post $post, int $attempt = 1): SetYouTubeSubtitles
{
    $client = new Client;
    $client->setHttpClient(Http::buildClient());
    app()->instance(Client::class, $client);

    $job = (new SetYouTubeSubtitles($post))->withFakeQueueInteractions();
    $job->job->attempts = $attempt;
    app()->call([$job, 'handle']);

    return $job;
}

function youTubeCaptionsAnswer(int $status, string $reason): array
{
    return [YOUTUBE_CAPTIONS_URL => Http::response(['error' => ['code' => $status, 'message' => 'refused', 'errors' => [['reason' => $reason]]]], $status)];
}

test('the subtitle file reaches the video in its language, byte for byte', function () {
    Http::fake([YOUTUBE_CAPTIONS_URL => Http::response(['kind' => 'youtube#caption', 'id' => 'caption-1'])]);

    runSetYouTubeSubtitles($this->post)->assertNotReleased();

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request): bool {
        preg_match('/\{.*\}/', $request->body(), $resource);
        preg_match('/base64\r\n\r\n([A-Za-z0-9+\/=]+)/', $request->body(), $file);

        return str_contains($request->url(), 'part=snippet')
            && json_decode($resource[0], true) === ['snippet' => ['language' => 'ar', 'name' => '', 'videoId' => 'short-id']]
            && base64_decode($file[1]) === SUBTITLE_TEXT;
    });
    expect(YouTubeSubtitles::hasWarning($this->post->fresh()->error_context))->toBeFalse();
});

test('subtitles youtube refuses leave a warning with the reason and the post published', function (int $status, string $reason) {
    Http::fake(youTubeCaptionsAnswer($status, $reason));

    runSetYouTubeSubtitles($this->post)->assertNotReleased();

    $post = $this->post->fresh();
    expect(YouTubeSubtitles::hasWarning($post->error_context))->toBeTrue()
        ->and(data_get($post->error_context, YouTubeSubtitles::FAILURE))->toEqual(['status' => $status, 'reason' => $reason])
        ->and($post->publish_status)->toBe(PublishStatus::Published);
})->with([
    'permission not granted' => [403, 'forbidden'],
    'quota spent' => [403, 'quotaExceeded'],
    'file not read' => [400, 'invalidMetadata'],
]);

test('subtitles youtube already has from an earlier try count as added', function () {
    Http::fake(youTubeCaptionsAnswer(409, 'captionExists'));

    runSetYouTubeSubtitles($this->post, 2)->assertNotReleased();

    expect(YouTubeSubtitles::hasWarning($this->post->fresh()->error_context))->toBeFalse();
});

test('subtitles youtube says it already has on the first try leave a warning, since ours did not go in', function () {
    Http::fake(youTubeCaptionsAnswer(409, 'captionExists'));

    runSetYouTubeSubtitles($this->post)->assertNotReleased();

    expect(data_get($this->post->fresh()->error_context, YouTubeSubtitles::FAILURE))->toEqual(['status' => 409, 'reason' => 'captionExists']);
});

test('a video removed before its subtitles were added leaves no warning', function () {
    Http::fake(youTubeCaptionsAnswer(404, 'videoNotFound'));

    runSetYouTubeSubtitles($this->post)->assertNotReleased();

    expect(YouTubeSubtitles::hasWarning($this->post->fresh()->error_context))->toBeFalse();
});

test('a failure youtube may get over is tried again later without a warning', function (int $status, string $reason, int $attempt, int $delaySeconds) {
    Http::fake(youTubeCaptionsAnswer($status, $reason));

    runSetYouTubeSubtitles($this->post, $attempt)->assertReleased($delaySeconds);

    expect(YouTubeSubtitles::hasWarning($this->post->fresh()->error_context))->toBeFalse();
})->with([
    'a server error' => [503, 'backendError', 1, 60],
    'a server error again' => [503, 'backendError', 4, 600],
    'too many requests' => [403, 'rateLimitExceeded', 1, 60],
]);

test('the last try that fails for now leaves the warning at once', function () {
    Http::fake(youTubeCaptionsAnswer(503, 'backendError'));

    runSetYouTubeSubtitles($this->post, CoverRetry::TRIES)->assertNotReleased();

    expect(YouTubeSubtitles::hasWarning($this->post->fresh()->error_context))->toBeTrue();
});

test('a job that gives up leaves the warning and keeps what the post already recorded', function () {
    $this->post->writePublication(['error_context' => ['youtube_thumbnail_warning' => 'failed']]);

    (new SetYouTubeSubtitles($this->post))->failed(null);

    expect($this->post->fresh()->error_context)->toMatchArray([
        'youtube_thumbnail_warning' => 'failed',
        YouTubeSubtitles::WARNING => true,
    ]);
});

test('a post deleted meanwhile lets the job fail quietly', function () {
    Post::query()->whereKey($this->post->id)->delete();

    (new SetYouTubeSubtitles($this->post))->failed(null);

    expect(Post::find($this->post->id))->toBeNull();
});

test('a post that waits for no subtitles asks youtube nothing', function (array $attributes) {
    $this->post->forceFill($attributes)->save();
    Http::fake();

    runSetYouTubeSubtitles($this->post)->assertNotReleased();

    Http::assertNothingSent();
    expect(YouTubeSubtitles::hasWarning($this->post->fresh()->error_context))->toBeFalse();
})->with([
    'no subtitles' => [['meta' => []]],
    'subtitles cleared' => [['meta' => ['subtitles' => null]]],
    'not published' => [['publish_status' => PublishStatus::Failed]],
    'imported from youtube' => [['origin' => Origin::Network]],
]);

test('a channel no longer connected leaves the warning without asking youtube', function () {
    $this->account->update(['status' => AccountStatus::TokenExpired]);
    Http::fake();

    runSetYouTubeSubtitles($this->post)->assertNotReleased();

    Http::assertNothingSent();
    expect(YouTubeSubtitles::hasWarning($this->post->fresh()->error_context))->toBeTrue();
});

test('a revoked token leaves the warning at once instead of trying again', function () {
    $this->account->update(['token_expires_at' => now()->subMinute()]);
    $verifier = Mockery::mock(ConnectionVerifier::class);
    $verifier->shouldReceive('refreshToken')->once()->andThrow(new TokenExpiredException('revoked'));
    $this->app->instance(ConnectionVerifier::class, $verifier);
    Http::fake();

    runSetYouTubeSubtitles($this->post)->assertNotReleased();

    expect(YouTubeSubtitles::hasWarning($this->post->fresh()->error_context))->toBeTrue();
});

test('a try outlasts its two slow requests and stays under the queue retry window', function () {
    $timeout = (new SetYouTubeSubtitles($this->post))->timeout;

    expect($timeout)->toBeGreaterThan(2 * 120)
        ->and($timeout)->toBeLessThan(config('queue.connections.redis.retry_after'));
});

test('the post card shows the subtitles warning without a failure', function () {
    YouTubeSubtitles::recordWarning($this->post, ['reason' => 'forbidden']);

    $card = PostCardResource::make($this->post->fresh())->resolve();

    expect($card['youtube_subtitles_warning'])->toBeTrue()
        ->and($card['failure'])->toBeNull();
});
