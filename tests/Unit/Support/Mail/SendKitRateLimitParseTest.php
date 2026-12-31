<?php

declare(strict_types=1);

use App\Support\Mail\SendKitRateLimit;
use SendKit\Exceptions\SendKitException;
use Symfony\Component\Mailer\Exception\TransportException;

test('retry seconds come from the sendkit rate limit message', function () {
    $exception = new TransportException(
        'Request to SendKit API failed. Reason: Rate limit exceeded. Please retry after 42 seconds.',
        429,
        new SendKitException('Rate limit exceeded. Please retry after 42 seconds.', 429),
    );

    expect(SendKitRateLimit::retryAfterSeconds($exception))->toBe(42);
});

test('a sendkit rate limit without a wait uses one minute', function () {
    $exception = new TransportException(
        'Request to SendKit API failed. Reason: Rate limit exceeded.',
        429,
        new SendKitException('Rate limit exceeded.', 429),
    );

    expect(SendKitRateLimit::retryAfterSeconds($exception))->toBe(60);
});

test('a sendkit refusal that is not a rate limit has no retry wait', function () {
    $exception = new TransportException(
        'Request to SendKit API failed. Reason: Validation failed.',
        422,
        new SendKitException('Validation failed.', 422),
    );

    expect(SendKitRateLimit::retryAfterSeconds($exception))->toBeNull();
});
