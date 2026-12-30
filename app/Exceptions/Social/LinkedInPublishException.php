<?php

declare(strict_types=1);

namespace App\Exceptions\Social;

use App\Enums\SocialAccount\Platform;
use App\Exceptions\TokenExpiredException;
use Illuminate\Http\Client\Response;

class LinkedInPublishException extends SocialPublishException
{
    /**
     * Statuses LinkedIn documents as caused by the member: 403 ACCESS_DENIED
     * is the scope the member granted or their company page role. 422
     * (semantic errors in the fields we send) and 429 (member or
     * application limits) stay reported.
     *
     * @var list<int>
     */
    private const array USER_REJECTION_STATUSES = [403];

    public static function fromApiResponse(mixed $response): static
    {
        /** @var Response $response */
        $body = $response->json();
        $rawResponse = $response->body();
        $statusCode = $response->status();

        $errorMessage = data_get($body, 'message', $rawResponse);

        if (self::isConfirmedDeadToken($response)) {
            throw new TokenExpiredException(
                message: $errorMessage ?? 'Access token has expired or been revoked',
                platformErrorCode: (string) $statusCode,
            );
        }

        if ($statusCode === 429) {
            return (new static(
                userMessage: 'LinkedIn rate limit reached. Please try again later.',
                category: ErrorCategory::RateLimit,
                platformErrorCode: (string) $statusCode,
                rawResponse: $rawResponse,
            ))->withNetworkReset($response);
        }

        if ($response->serverError()) {
            return new static(
                userMessage: __('posts.errors.linkedin.server_error'),
                category: ErrorCategory::ServerError,
                platformErrorCode: (string) $statusCode,
                rawResponse: $rawResponse,
            );
        }

        [$message, $category] = match ($statusCode) {
            403 => ['Not authorized to post to this account.', ErrorCategory::Permission],
            422 => ['Invalid post data. Please check your content.', ErrorCategory::ContentPolicy],
            default => [self::providerMessage($response, 'message') ?? __('posts.errors.unrecognized_error', ['platform' => Platform::LinkedIn->label()]), ErrorCategory::Unknown],
        };

        return (new static(
            userMessage: $message,
            category: $category,
            platformErrorCode: (string) $statusCode,
            rawResponse: $rawResponse,
        ))->asNetworkRejectionIf(in_array($statusCode, self::USER_REJECTION_STATUSES, true));
    }

    /**
     * LinkedIn may refuse or fail the request that creates a post after the
     * post went live.
     */
    public static function mayHaveCreatedPost(Response $response): bool
    {
        return self::isUnconfirmed($response) || $response->unprocessableEntity();
    }

    public static function isUnconfirmed(Response $response): bool
    {
        return $response->serverError() || $response->requestTimeout();
    }

    public static function fromUnconfirmedCreation(Response $response): static
    {
        if ($response->unprocessableEntity()) {
            return new static(
                userMessage: __('posts.errors.linkedin.post_refused'),
                category: ErrorCategory::ContentPolicy,
                platformErrorCode: (string) $response->status(),
                rawResponse: $response->body(),
            );
        }

        return self::unconfirmedPost($response);
    }

    public static function unconfirmedPost(?Response $response = null): static
    {
        return self::unconfirmed(__('posts.errors.linkedin.post_unconfirmed'), $response);
    }

    public static function unconfirmedComment(?Response $response = null): static
    {
        return self::unconfirmed(__('posts.errors.linkedin.comment_unconfirmed'), $response);
    }

    private static function unconfirmed(string $userMessage, ?Response $response): static
    {
        return new static(
            userMessage: $userMessage,
            category: ErrorCategory::ServerError,
            platformErrorCode: transform($response?->status(), fn (int $status): string => (string) $status),
            rawResponse: $response?->body(),
        );
    }

    public function platform(): Platform
    {
        return Platform::LinkedIn;
    }

    /**
     * Whether this response confirms the account's own access_token is dead
     * (not merely a transient or content-specific failure). Shared with
     * ConnectionVerifier so both the publish and verify paths agree on what
     * a dead LinkedIn/LinkedIn Page token looks like.
     */
    public static function isConfirmedDeadToken(Response $response): bool
    {
        return $response->status() === 401;
    }
}
