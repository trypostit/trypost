<?php

declare(strict_types=1);

namespace App\Exceptions\Analytics;

use App\Enums\Analytics\CollectionError;
use App\Enums\SocialAccount\GatedFeature;
use App\Models\SocialAccount;
use App\Support\Analytics\RetryAfter;
use App\Support\ChannelPermissions;
use Carbon\CarbonImmutable;
use Exception;
use Illuminate\Http\Client\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class AnalyticsCollectionException extends Exception
{
    private const array RATE_LIMIT_REASONS = ['quotaExceeded', 'rateLimitExceeded', 'userRateLimitExceeded'];

    private const array GONE_STATUSES = [SymfonyResponse::HTTP_NOT_FOUND, SymfonyResponse::HTTP_GONE];

    public function __construct(
        public readonly CollectionError $category,
        string $message,
        public readonly ?CarbonImmutable $retryAt = null,
        public readonly bool $gone = false,
        public readonly bool $missingObject = false,
        public readonly bool $deletedOnNetwork = false,
        public readonly bool $skipped = false,
    ) {
        parent::__construct($message);
    }

    public static function unsupported(string $message): self
    {
        return new self(CollectionError::Unsupported, $message);
    }

    public static function malformed(string $message): self
    {
        return new self(CollectionError::Malformed, $message);
    }

    /** A paid read TryPost did not make: the job ends without a retry, a failure or a log. */
    public static function skipped(string $message): self
    {
        return new self(CollectionError::Skipped, $message, skipped: true);
    }

    /**
     * The collector confirmed the network deleted the post, so the post itself is
     * marked deleted, not only its publication (a bare 404 or 410 is only `gone`).
     */
    public static function deletedOnNetwork(string $message): self
    {
        return new self(CollectionError::Malformed, $message, gone: true, deletedOnNetwork: true);
    }

    /**
     * Refuses a read before any request when the account's stored grant lacks
     * a scope the feature needs on its network (`ChannelPermissions`),
     * recorded as the permission refusal the network would answer.
     *
     * @throws self
     */
    public static function unlessPermitted(SocialAccount $account, GatedFeature $feature): void
    {
        if (! ChannelPermissions::enabled($account->platform, $feature)) {
            throw new self(CollectionError::Permission, "TryPost does not ask for the scopes {$feature->value} needs");
        }

        $missing = ChannelPermissions::missingScope($account, $feature);

        if (filled($missing)) {
            throw new self(CollectionError::Permission, "account grant lacks the {$missing} scope");
        }
    }

    /**
     * `$missingObject` is set by a collector that recognises the network's documented
     * "this post does not exist" answer, to confirm a deletion before reporting it.
     */
    public static function fromResponse(Response $response, string $operation, bool $missingObject = false): self
    {
        $reason = (string) data_get($response->json(), 'error.errors.0.reason', '');
        $category = match (true) {
            $response->tooManyRequests(),
            collect(self::RATE_LIMIT_REASONS)->containsStrict($reason) => CollectionError::RateLimited,
            $response->unauthorized() => CollectionError::Authentication,
            $response->forbidden() => CollectionError::Permission,
            $response->serverError() => CollectionError::Transient,
            default => CollectionError::Malformed,
        };

        return new self(
            $category,
            "{$operation} failed with HTTP {$response->status()}",
            RetryAfter::from($response),
            collect(self::GONE_STATUSES)->containsStrict($response->status()),
            $missingObject,
        );
    }
}
