<?php

declare(strict_types=1);

namespace App\Support\Inbox;

use App\Support\Http\NeverSentRequest;
use Closure;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Http\Client\ConnectionException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Follows the writes a reply makes on a network whose driver does not
 * report them itself (every network but X), through a global HTTP
 * middleware: the first write marks the reply as attempted, and the outcome
 * of the last one tells whether a failure may have published it. Drivers
 * replace connection errors to redact their URL, so the outcome is read
 * here, before they do.
 */
#[Scoped]
final class DeliveryAttempt
{
    private const array READ_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    private ?Closure $onFirstWrite = null;

    private bool $wrote = false;

    private bool $lastWriteNeverSent = false;

    private ?int $lastWriteStatus = null;

    private ?string $messageId = null;

    public function watch(Closure $onFirstWrite, string $messageId): void
    {
        $this->onFirstWrite = $onFirstWrite;
        $this->messageId = $messageId;
        $this->wrote = false;
        $this->lastWriteNeverSent = false;
        $this->lastWriteStatus = null;
    }

    public function stop(): void
    {
        $this->onFirstWrite = null;
        $this->messageId = null;
    }

    /**
     * Requests made on the reply's way out that are not the reply itself (a
     * token refresh), so their outcome never decides whether it went out.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $requests
     * @return TResult
     */
    public function unwatched(Closure $requests): mixed
    {
        $onFirstWrite = $this->onFirstWrite;
        $this->onFirstWrite = null;

        try {
            return $requests();
        } finally {
            $this->onFirstWrite = $onFirstWrite;
        }
    }

    /** The outbound message being sent, so a network that dedupes requests keys them by it. */
    public function messageId(): ?string
    {
        return $this->messageId;
    }

    /** @return Closure(callable): Closure */
    public static function middleware(): Closure
    {
        return fn (callable $handler): Closure => fn (RequestInterface $request, array $options) => app(self::class)->send($handler, $request, $options);
    }

    public function mayHaveDelivered(): bool
    {
        if (! $this->wrote || $this->lastWriteNeverSent) {
            return false;
        }

        if (blank($this->lastWriteStatus)) {
            return true;
        }

        return $this->lastWriteStatus < Response::HTTP_BAD_REQUEST
            || $this->lastWriteStatus === Response::HTTP_REQUEST_TIMEOUT
            || $this->lastWriteStatus >= Response::HTTP_INTERNAL_SERVER_ERROR;
    }

    /** @param array<string, mixed> $options */
    private function send(callable $handler, RequestInterface $request, array $options): mixed
    {
        if (blank($this->onFirstWrite) || collect(self::READ_METHODS)->containsStrict($request->getMethod())) {
            return $handler($request, $options);
        }

        $this->startWrite();

        try {
            $promise = $handler($request, $options);
        } catch (Throwable $exception) {
            $this->lastWriteNeverSent = self::neverSent($exception);

            throw $exception;
        }

        return $promise->then(
            function (ResponseInterface $response): ResponseInterface {
                $this->lastWriteStatus = $response->getStatusCode();

                return $response;
            },
            function (mixed $reason): never {
                $this->lastWriteNeverSent = $reason instanceof Throwable && self::neverSent($reason);

                throw $reason;
            },
        );
    }

    private function startWrite(): void
    {
        if (! $this->wrote) {
            ($this->onFirstWrite)();
        }

        $this->wrote = true;
        $this->lastWriteNeverSent = false;
        $this->lastWriteStatus = null;
    }

    private static function neverSent(Throwable $exception): bool
    {
        if ($exception instanceof ConnectException) {
            return NeverSentRequest::matchesConnect($exception);
        }

        if ($exception instanceof ConnectionException) {
            return NeverSentRequest::matches($exception);
        }

        return false;
    }
}
