<?php

declare(strict_types=1);

namespace App\Support\Inbox;

use Carbon\CarbonImmutable;

class NetworkTime
{
    /**
     * A time read from a decoded network payload, whose node may be missing.
     */
    public static function parse(mixed $value): ?CarbonImmutable
    {
        if (blank($value)) {
            return null;
        }

        return CarbonImmutable::parse((string) $value);
    }

    /** Mixed: a node of a decoded network payload, like parse(). */
    public static function parseOrNow(mixed $value): CarbonImmutable
    {
        return self::parse($value) ?? CarbonImmutable::now();
    }

    public static function later(?CarbonImmutable $current, ?CarbonImmutable $candidate): ?CarbonImmutable
    {
        if (blank($candidate)) {
            return $current;
        }

        if (blank($current) || $candidate->gt($current)) {
            return $candidate;
        }

        return $current;
    }
}
