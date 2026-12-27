<?php

declare(strict_types=1);

namespace App\Support\Http;

use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;

final class NeverSentRequest
{
    /** cURL stops on these before a byte of the request leaves, so the server cannot have received it. */
    private const array CURL_ERRORS = [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT];

    public static function matches(ConnectionException $exception): bool
    {
        $previous = $exception->getPrevious();

        if (! $previous instanceof ConnectException) {
            return false;
        }

        return self::matchesConnect($previous);
    }

    public static function matchesConnect(ConnectException $exception): bool
    {
        return collect(self::CURL_ERRORS)->containsStrict(data_get($exception->getHandlerContext(), 'errno'));
    }
}
