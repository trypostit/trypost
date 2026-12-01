<?php

declare(strict_types=1);

namespace App\Services\Social\Concerns;

use App\Exceptions\PlatformUnavailableException;
use App\Services\Social\TokenRedactor;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

trait HasSocialHttpClient
{
    private const int MEDIA_DOWNLOAD_TRIES = 3;

    private const int MEDIA_DOWNLOAD_RETRY_DELAY_MILLISECONDS = 2000;

    private const int MEDIA_DOWNLOAD_TIMEOUT_SECONDS = 600;

    private bool $interactiveHttp = false;

    /**
     * A copy for reads a person is waiting on (the composer): each call gives
     * up after a few seconds and a 429 is not retried, so one slow or
     * rate-limited network cannot hold the page.
     */
    public function interactive(): static
    {
        $copy = clone $this;
        $copy->interactiveHttp = true;

        return $copy;
    }

    protected function socialHttp(): PendingRequest
    {
        if ($this->interactiveHttp) {
            return Http::connectTimeout(3)->timeout(5);
        }

        return Http::retry(
            times: 3,
            sleepMilliseconds: 5000,
            when: fn (Throwable $exception): bool => $exception instanceof RequestException && $exception->response->tooManyRequests(),
            throw: false,
        )->timeout(120);
    }

    /**
     * Each retry reopens the sink with `w+`, so a dropped transfer never leaves
     * half a file behind the next attempt. A connection that keeps dropping is
     * an outage of our storage, not a refusal of the post: the job retries it.
     */
    protected function downloadMediaTo(string $url, string $path, int $timeoutSeconds = self::MEDIA_DOWNLOAD_TIMEOUT_SECONDS): Response
    {
        try {
            return Http::retry(
                times: self::MEDIA_DOWNLOAD_TRIES,
                sleepMilliseconds: self::MEDIA_DOWNLOAD_RETRY_DELAY_MILLISECONDS,
                when: fn (Throwable $exception): bool => $exception instanceof ConnectionException,
                throw: false,
            )
                ->withOptions(['sink' => $path])
                ->timeout($timeoutSeconds)
                ->get($url);
        } catch (ConnectionException $exception) {
            throw new PlatformUnavailableException("Media download failed to connect: {$exception->getMessage()}");
        }
    }

    protected function redactResponseBody(string $body): string
    {
        return TokenRedactor::redact($body);
    }

    /**
     * Reclaim memory between chunks of a streaming upload. Each request's body
     * and the HTTP client's request/response objects are held alive by reference
     * cycles the PHP runtime only frees when the cycle collector runs, so a
     * long chunked upload accumulates the whole file in memory without this.
     * Callers must `unset()` the chunk and response first.
     */
    protected function freeChunkMemory(): void
    {
        gc_collect_cycles();
    }
}
