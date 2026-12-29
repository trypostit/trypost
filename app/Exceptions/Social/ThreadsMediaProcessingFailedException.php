<?php

declare(strict_types=1);

namespace App\Exceptions\Social;

final class ThreadsMediaProcessingFailedException extends ThreadsPublishException implements PublishedNothing
{
    public static function create(): self
    {
        return new self(
            userMessage: 'Threads media processing failed. Please try a different file.',
            category: ErrorCategory::ServerError,
        );
    }
}
