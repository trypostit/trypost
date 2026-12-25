<?php

declare(strict_types=1);

namespace App\Exceptions\Inbox;

use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\SocialPublishException;
use App\Exceptions\Social\XPublishException;
use App\Exceptions\TokenExpiredException;
use Illuminate\Http\Client\Response;

class XInboxReadFailed extends SocialPublishException
{
    /**
     * @throws TokenExpiredException
     */
    public static function fromApiResponse(mixed $response): static
    {
        /** @var Response $response */
        if (XPublishException::isConfirmedDeadToken($response)) {
            throw new TokenExpiredException('The X token was revoked or has expired.', platformErrorCode: (string) $response->status());
        }

        return (new static(
            userMessage: "X refused the inbox read ({$response->status()}).",
            category: self::categoryOf($response),
            platformErrorCode: (string) $response->status(),
            rawResponse: $response->body(),
        ))->withNetworkReset($response);
    }

    public function isTransient(): bool
    {
        return collect([ErrorCategory::RateLimit, ErrorCategory::ServerError])->contains($this->category);
    }

    public function platform(): string
    {
        return 'x';
    }

    private static function categoryOf(Response $response): ErrorCategory
    {
        if ($response->tooManyRequests()) {
            return ErrorCategory::RateLimit;
        }

        if ($response->serverError()) {
            return ErrorCategory::ServerError;
        }

        return ErrorCategory::Refused;
    }
}
