<?php

declare(strict_types=1);

namespace App\Support\Mail;

use Illuminate\Contracts\Queue\Job;
use Illuminate\Mail\SendQueuedMailable;
use SendKit\Exceptions\SendKitException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

final class SendKitRateLimit
{
    public const int RETRY_WINDOW_SECONDS = 86400;

    private const int DEFAULT_RETRY_AFTER_SECONDS = 60;

    public static function retryAfterSeconds(Throwable $exception): ?int
    {
        if (! self::isRateLimited($exception)) {
            return null;
        }

        if (preg_match('/retry after (\d+) seconds/i', self::messages($exception), $matches) === 1) {
            return self::clamp((int) $matches[1]);
        }

        return self::DEFAULT_RETRY_AFTER_SECONDS;
    }

    public static function handleTransportFailure(Throwable $exception): void
    {
        $job = CurrentQueueJob::get();

        if ($job === null || ! self::isQueuedMail($job)) {
            return;
        }

        $retryAfter = self::retryAfterSeconds($exception);

        if ($retryAfter !== null) {
            if (self::retryWindowOpen($job)) {
                $job->release($retryAfter);
            }

            return;
        }

        if ($job->retryUntil() !== null) {
            $job->fail($exception);
        }
    }

    /**
     * @return array{retryUntil: int}
     */
    public static function queuedMailPayload(): array
    {
        return [
            'retryUntil' => now()->addSeconds(self::RETRY_WINDOW_SECONDS)->getTimestamp(),
        ];
    }

    public static function shouldRetryQueuedMail(mixed $command): bool
    {
        if (config('mail.default') !== 'sendkit') {
            return false;
        }

        return $command instanceof SendQueuedMailable;
    }

    private static function isRateLimited(Throwable $exception): bool
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof SendKitException && $current->status === Response::HTTP_TOO_MANY_REQUESTS) {
                return true;
            }

            if ($current instanceof TransportExceptionInterface && $current->getCode() === Response::HTTP_TOO_MANY_REQUESTS) {
                return true;
            }
        }

        return false;
    }

    private static function messages(Throwable $exception): string
    {
        $messages = [];

        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            $messages[] = $current->getMessage();
        }

        return implode(' ', $messages);
    }

    private static function clamp(int $seconds): int
    {
        if ($seconds < 1) {
            return 1;
        }

        if ($seconds > self::RETRY_WINDOW_SECONDS) {
            return self::RETRY_WINDOW_SECONDS;
        }

        return $seconds;
    }

    private static function isQueuedMail(Job $job): bool
    {
        $payload = json_decode($job->getRawBody(), true);

        return data_get($payload, 'data.commandName') === SendQueuedMailable::class;
    }

    private static function retryWindowOpen(Job $job): bool
    {
        $retryUntil = $job->retryUntil();

        if ($retryUntil === null) {
            return false;
        }

        return $retryUntil > now()->getTimestamp();
    }
}
