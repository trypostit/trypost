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
    private const array MEDIA_DOWNLOAD_RETRY_DELAYS_SECONDS = [60, 120, 300, 600];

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
     * A connection that drops or times out is an outage of our storage, not a
     * refusal of the post: the publish job tries again on the ladder.
     */
    protected function downloadMediaTo(string $url, string $path, int $timeoutSeconds = self::MEDIA_DOWNLOAD_TIMEOUT_SECONDS): Response
    {
        try {
            return Http::withOptions(['sink' => $path])
                ->timeout($timeoutSeconds)
                ->get($url);
        } catch (ConnectionException $exception) {
            throw new PlatformUnavailableException(
                message: "Media download failed to connect: {$exception->getMessage()}",
                retryDelaysSeconds: self::MEDIA_DOWNLOAD_RETRY_DELAYS_SECONDS,
            );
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
