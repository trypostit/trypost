<?php

declare(strict_types=1);

namespace App\Exceptions\Inbox;

use App\Enums\SocialAccount\Platform;
use App\Enums\X\ProblemType;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\SocialPublishException;
use App\Exceptions\Social\XPublishException;
use App\Exceptions\TokenExpiredException;
use Illuminate\Http\Client\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class XInboxReadFailedException extends SocialPublishException
{
    private const array RESOURCE_PROBLEMS = [ProblemType::ResourceNotFound, ProblemType::NotAuthorizedForResource];

    private bool $refusesResource = false;

    /**
     * SocialPublishException declares the response as mixed; X reads always hand an HTTP client response.
     *
     * @param  Response  $response
     *
     * @throws TokenExpiredException
     */
    public static function fromApiResponse(mixed $response): static
    {
        if (XPublishException::isConfirmedDeadToken($response)) {
            throw new TokenExpiredException('The X token was revoked or has expired.', platformErrorCode: (string) $response->status());
        }

        $exception = (new static(
            userMessage: "X refused the inbox read ({$response->status()}).",
            category: self::categoryOf($response),
            platformErrorCode: (string) $response->status(),
            rawResponse: $response->body(),
        ))->withNetworkReset($response);

        $exception->refusesResource = self::namesRefusedResource($response);

        return $exception;
    }

    /**
     * X refused the one resource asked for (gone or not visible to the
     * channel), not the channel itself: a 402 or 403 without such a
     * problem type is about the account or the app and may pass.
     */
    public function refusesResource(): bool
    {
        return $this->refusesResource;
    }

    public function isForbidden(): bool
    {
        return $this->platformErrorCode === (string) SymfonyResponse::HTTP_FORBIDDEN;
    }

    public function platform(): Platform
    {
        return Platform::X;
    }

    private static function namesRefusedResource(Response $response): bool
    {
        if ($response->notFound()) {
            return true;
        }

        return collect([$response->json(), ...(array) $response->json('errors', [])])
            ->contains(fn (mixed $problem): bool => collect(self::RESOURCE_PROBLEMS)->containsStrict(ProblemType::of($problem)));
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
