<?php

declare(strict_types=1);

namespace App\Support\Billing;

use Stripe\ErrorObject;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\RateLimitException;

final class StripeApiError
{
    /** A rate limit is not a missing object, though Stripe sends it as an invalid request. */
    public static function isGone(ApiErrorException $exception): bool
    {
        if ($exception instanceof RateLimitException) {
            return false;
        }

        return $exception->getStripeCode() === ErrorObject::CODE_RESOURCE_MISSING;
    }
}
