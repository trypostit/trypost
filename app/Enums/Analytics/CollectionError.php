<?php

declare(strict_types=1);

namespace App\Enums\Analytics;

enum CollectionError: string
{
    case Unsupported = 'unsupported';
    case Malformed = 'malformed';
    case Skipped = 'skipped';
    case Permission = 'permission';
    case Authentication = 'authentication';
    case RateLimited = 'rate_limited';
    case Transient = 'transient';
    case Delayed = 'delayed';
    case InvalidCursor = 'invalid_cursor';

    public function isTransient(): bool
    {
        return match ($this) {
            self::RateLimited, self::Transient => true,
            self::Unsupported, self::Malformed, self::Skipped, self::Permission, self::Authentication, self::Delayed, self::InvalidCursor => false,
        };
    }
}
