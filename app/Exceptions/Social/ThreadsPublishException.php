<?php

declare(strict_types=1);

namespace App\Exceptions\Social;

use App\Exceptions\TokenExpiredException;
use App\Services\Social\Meta\GraphError;
use Illuminate\Http\Client\Response;

class ThreadsPublishException extends SocialPublishException
{
    public static function fromApiResponse(mixed $response): static
    {
        /** @var Response $response */
        $body = $response->json();
        $rawResponse = $response->body();
        $statusCode = $response->status();

        $errorCode = data_get($body, 'error.code');
        $errorMessage = data_get($body, 'error.message', 'An unknown Threads error occurred.');

        if ($errorCode === 190) {
            throw new TokenExpiredException(
                message: $errorMessage,
                platformErrorCode: $errorCode !== null ? (string) $errorCode : null,
            );
        }

        if (stripos((string) $rawResponse, "text can't be blank") !== false) {
            return new static(
                userMessage: 'Post text is required.',
                category: ErrorCategory::ContentPolicy,
                platformErrorCode: $errorCode !== null ? (string) $errorCode : null,
                rawResponse: $rawResponse,
            );
        }

        if (GraphError::isRateLimit($response)) {
            return (new static(
                userMessage: 'Rate limit exceeded. Please try again later.',
                category: ErrorCategory::RateLimit,
                platformErrorCode: (string) $statusCode,
                rawResponse: $rawResponse,
            ))->withNetworkReset($response)->asNetworkRejectionIf(in_array($errorCode, GraphError::ACCOUNT_RATE_LIMIT_CODES, true));
        }

        if ($statusCode >= 500) {
            return new static(
                userMessage: 'Threads server error. Please try again.',
                category: ErrorCategory::ServerError,
                platformErrorCode: (string) $statusCode,
                rawResponse: $rawResponse,
            );
        }

        return new static(
            userMessage: $errorMessage,
            category: ErrorCategory::Unknown,
            platformErrorCode: $errorCode !== null ? (string) $errorCode : null,
            rawResponse: $rawResponse,
        );
    }

    public static function linkNotLoaded(Response $response): static
    {
        return new static(
            userMessage: 'Threads could not load the link in this post. Check that the page is public, then duplicate the post to try again.',
            category: ErrorCategory::Refused,
            platformErrorCode: (string) $response->json('error.code'),
            rawResponse: $response->body(),
        );
    }

    public function platform(): string
    {
        return 'threads';
    }
}
