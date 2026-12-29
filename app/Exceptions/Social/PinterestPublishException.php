<?php

declare(strict_types=1);

namespace App\Exceptions\Social;

use App\Enums\SocialAccount\Platform;
use App\Exceptions\TokenExpiredException;
use Illuminate\Http\Client\Response;

class PinterestPublishException extends SocialPublishException
{
    public static function fromApiResponse(mixed $response): static
    {
        /** @var Response $response */
        $status = $response->status();
        $body = $response->json();
        $rawResponse = $response->body();

        if (self::isConfirmedDeadToken($response)) {
            throw new TokenExpiredException(
                message: data_get($body, 'message', 'Access token has expired or been revoked'),
                platformErrorCode: (string) $status,
            );
        }

        if ($status === 403) {
            return (new static(
                userMessage: 'Not authorized to create pins on this board.',
                category: ErrorCategory::Permission,
                platformErrorCode: (string) $status,
                rawResponse: $rawResponse,
            ))->asNetworkRejection();
        }

        if ($status === 429) {
            return (new static(
                userMessage: 'Rate limit exceeded. Please try again later.',
                category: ErrorCategory::RateLimit,
                platformErrorCode: (string) $status,
                rawResponse: $rawResponse,
            ))->withNetworkReset($response);
        }

        // Documented for /pins, /media, and /boards alike (Pinterest's public
        // OpenAPI spec: github.com/pinterest/api-description). In our flows
        // this means the board (or, when polling media status, the media
        // upload) referenced by the request no longer exists or isn't
        // accessible to this account.
        if ($status === 404) {
            return new static(
                userMessage: 'Pinterest could not find the selected board. It may have been deleted or you no longer have access to it.',
                category: ErrorCategory::ContentPolicy,
                platformErrorCode: (string) $status,
                rawResponse: $rawResponse,
            );
        }

        if ($status === 400 && str_contains(strtolower($rawResponse), 'board')) {
            return new static(
                userMessage: 'Invalid board. Please select a valid board.',
                category: ErrorCategory::ContentPolicy,
                platformErrorCode: (string) $status,
                rawResponse: $rawResponse,
            );
        }

        if ($status >= 500) {
            return new static(
                userMessage: 'Pinterest server error. Please try again.',
                category: ErrorCategory::ServerError,
                platformErrorCode: (string) $status,
                rawResponse: $rawResponse,
            );
        }

        return new static(
            userMessage: $rawResponse,
            category: ErrorCategory::Unknown,
            platformErrorCode: (string) $status,
            rawResponse: $rawResponse,
        );
    }

    /**
     * A pin Pinterest kept refusing with code 1 once the retries are spent.
     * The user sees Pinterest's own message, or its whole answer without one.
     */
    public static function refused(Response $response): static
    {
        return new static(
            userMessage: transform($response->json('message'), fn (mixed $message): string => (string) $message, $response->body()),
            category: ErrorCategory::Refused,
            platformErrorCode: (string) $response->status(),
            rawResponse: $response->body(),
        );
    }

    /**
     * Pinterest takes no idempotency key on Pin create and returns no media id
     * on a Pin, so a Pin whose answer was lost may exist: it is never sent
     * again on its own.
     */
    public static function unconfirmedPin(?string $rawResponse = null): static
    {
        return new static(
            userMessage: __('posts.errors.pinterest.pin_unconfirmed'),
            category: ErrorCategory::ServerError,
            rawResponse: $rawResponse,
        );
    }

    public static function mediaStatusRefused(Response $response): static
    {
        return new static(
            userMessage: 'Pinterest refused to check the uploaded video. Try again.',
            category: ErrorCategory::Refused,
            platformErrorCode: (string) $response->status(),
            rawResponse: $response->body(),
        );
    }

    public static function fromProcessingStatus(string $status, ?string $rawResponse = null): static
    {
        if ($status === 'failed') {
            return (new static(
                userMessage: 'Media processing failed. Please try a different file.',
                category: ErrorCategory::MediaFormat,
                platformErrorCode: null,
                rawResponse: $rawResponse,
            ))->asNetworkRejection();
        }

        return new static(
            userMessage: $rawResponse ?? 'An unknown Pinterest error occurred.',
            category: ErrorCategory::Unknown,
            platformErrorCode: null,
            rawResponse: $rawResponse,
        );
    }

    public function platform(): Platform
    {
        return Platform::Pinterest;
    }

    /**
     * Whether this response confirms the account's own access_token is dead
     * (not merely a transient or content-specific failure). Shared with
     * ConnectionVerifier so both the publish and verify paths agree on what
     * a dead Pinterest token looks like.
     */
    public static function isConfirmedDeadToken(Response $response): bool
    {
        return $response->status() === 401;
    }
}
