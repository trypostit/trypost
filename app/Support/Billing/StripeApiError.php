<?php

declare(strict_types=1);

namespace App\Support\Billing;

use Stripe\ErrorObject;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;
use Stripe\Exception\RateLimitException;

final class StripeApiError
{
    private const array LOST_CARD_PARAMS = ['payment_method', 'customer'];

    /** A rate limit is not a missing object, though Stripe sends it as an invalid request. */
    public static function isGone(ApiErrorException $exception): bool
    {
        if ($exception instanceof RateLimitException) {
            return false;
        }

        return $exception->getStripeCode() === ErrorObject::CODE_RESOURCE_MISSING;
    }

    /**
     * Only a card or customer Stripe no longer has is final; any other refusal,
     * a rate limit above all, is retried and then left to the stale check.
     */
    public static function isLostCard(InvalidRequestException $exception): bool
    {
        if (! self::isGone($exception)) {
            return false;
        }

        return collect(self::LOST_CARD_PARAMS)->contains($exception->getStripeParam());
    }
}
