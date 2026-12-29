<?php

declare(strict_types=1);

namespace App\Support\Analytics;

use App\Enums\Analytics\CollectionError;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use Illuminate\Http\Client\Response;

class MetaAnalyticsResponse
{
    private const array RATE_LIMIT_CODES = [4, 17, 32, 80001, 80002];

    private const int EXPIRED_TOKEN_CODE = 190;

    private const array PERMISSION_CODES = [10, 200];

    private const array TRANSIENT_CODES = [1, 2];

    private const int INVALID_PARAMETER_CODE = 100;

    private const int MISSING_OBJECT_SUBCODE = 33;

    public static function successful(Response $response, string $context): Response
    {
        if ($response->successful()) {
            return $response;
        }

        $code = (int) data_get($response->json(), 'error.code', 0);
        $subcode = (int) data_get($response->json(), 'error.error_subcode', 0);
        $category = match (true) {
            $response->tooManyRequests(), collect(self::RATE_LIMIT_CODES)->containsStrict($code) => CollectionError::RateLimited,
            $response->unauthorized(), $code === self::EXPIRED_TOKEN_CODE => CollectionError::Authentication,
            $response->forbidden(), collect(self::PERMISSION_CODES)->containsStrict($code) => CollectionError::Permission,
            $response->serverError(), collect(self::TRANSIENT_CODES)->containsStrict($code) => CollectionError::Transient,
            default => CollectionError::Malformed,
        };

        throw new AnalyticsCollectionException(
            $category,
            "{$context} failed with HTTP {$response->status()} (Graph code {$code})",
            RetryAfter::from($response),
            missingObject: self::isMissingObject($code, $subcode),
        );
    }

    /**
     * Graph answers code 100, subcode 33 ("Object with ID ... does not exist, cannot be
     * loaded due to missing permissions, or does not support this operation") both when
     * the object was deleted and when the token can no longer read it.
     */
    private static function isMissingObject(int $code, int $subcode): bool
    {
        return $code === self::INVALID_PARAMETER_CODE && $subcode === self::MISSING_OBJECT_SUBCODE;
    }
}
