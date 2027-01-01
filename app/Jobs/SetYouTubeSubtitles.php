<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Exceptions\TokenExpiredException;
use App\Models\Post;
use App\Services\Social\ConnectionVerifier;
use App\Services\Social\YouTubePublisher;
use App\Support\Social\CoverRetry;
use App\Support\Social\YouTubeSubtitles;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Adds the subtitle file of a video TryPost published on YouTube. The video is
 * already live: a failure a later try may fix is tried again (`CoverRetry`),
 * and subtitles YouTube refuses, or the last try failing, leave a warning on
 * the post, never a failure.
 */
class SetYouTubeSubtitles implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const int FIRST_TRY_AFTER_SECONDS = 60;

    private const string RATE_LIMITED = 'rateLimitExceeded';

    public int $tries = CoverRetry::TRIES;

    /**
     * @var list<int>
     */
    public array $backoff = CoverRetry::BACKOFF_SECONDS;

    public bool $deleteWhenMissingModels = true;

    /**
     * A try makes up to two requests of up to 120s each (HasSocialHttpClient):
     * the token refresh and the upload. It stays under the Redis queue's 960s
     * retry_after.
     */
    public int $timeout = 300;

    public int $uniqueFor = 3600;

    public function __construct(public Post $post)
    {
        $this->onQueue($post->platform->queue());
    }

    public function uniqueId(): string
    {
        return $this->post->id;
    }

    public function handle(YouTubePublisher $publisher): void
    {
        $this->post->refresh();

        if (! YouTubeSubtitles::isAwaitedBy($this->post)) {
            return;
        }

        $account = $this->post->socialAccount()->connected()->first();

        if (blank($account)) {
            YouTubeSubtitles::recordWarning($this->post, ['reason' => 'not_connected']);

            return;
        }

        try {
            if ($account->needsProactiveTokenRefresh()) {
                app(ConnectionVerifier::class)->refreshToken($account);
            }

            $publisher->addSubtitles($this->post);
        } catch (TokenExpiredException) {
            YouTubeSubtitles::recordWarning($this->post, ['reason' => 'token_expired']);
        } catch (GoogleServiceException $exception) {
            $this->settle($exception);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $post = Post::find($this->post->id);

        if (filled($post) && YouTubeSubtitles::isAwaitedBy($post)) {
            YouTubeSubtitles::recordWarning($post, ['reason' => 'gave_up']);
        }
    }

    /**
     * A video removed meanwhile (404) leaves nothing to warn about, nor does a
     * 409 (`captionExists`) after the first try: an earlier one got through
     * without its answer reaching us.
     *
     * @see https://developers.google.com/youtube/v3/docs/captions/insert#errors
     */
    private function settle(GoogleServiceException $exception): void
    {
        $status = $exception->getCode();
        $failure = ['status' => $status, 'reason' => data_get($exception->getErrors(), '0.reason')];

        if ($status === Response::HTTP_NOT_FOUND) {
            return;
        }

        if ($status === Response::HTTP_CONFLICT && $this->attempts() > 1) {
            return;
        }

        if ($this->mayPass($failure) && $this->attempts() < $this->tries) {
            $this->release(CoverRetry::delayAfter($this->attempts()));

            return;
        }

        YouTubeSubtitles::recordWarning($this->post, $failure);
    }

    /**
     * @param  array{status: int, reason: string|null}  $failure
     */
    private function mayPass(array $failure): bool
    {
        return $failure['status'] >= Response::HTTP_INTERNAL_SERVER_ERROR
            || $failure['status'] === Response::HTTP_TOO_MANY_REQUESTS
            || $failure['reason'] === self::RATE_LIMITED;
    }
}
