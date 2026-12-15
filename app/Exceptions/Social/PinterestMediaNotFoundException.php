<?php

declare(strict_types=1);

namespace App\Exceptions\Social;

use Illuminate\Http\Client\Response;

final class PinterestMediaNotFoundException extends PinterestPublishException
{
    public static function fromApiResponse(mixed $response): static
    {
        /** @var Response $response */
        return new self(
            userMessage: 'Pinterest no longer has the uploaded video. Try again.',
            category: ErrorCategory::ServerError,
            platformErrorCode: (string) $response->status(),
            rawResponse: $response->body(),
        );
    }
}
