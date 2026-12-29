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

        $arguments = [
            'userMessage' => "X refused the inbox read ({$response->status()}).",
            'category' => self::categoryOf($response),
            'platformErrorCode' => (string) $response->status(),
            'rawResponse' => $response->body(),
        ];

        if (self::namesRefusedResource($response)) {
            return (new XInboxResourceRefusedException(...$arguments))->withNetworkReset($response);
        }

        return (new static(...$arguments))->withNetworkReset($response);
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
            ->contains(fn (mixed $problem): bool => collect(self::RESOURCE_PROBLEMS)->containsStrict(ProblemType::fromProblem($problem)));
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
