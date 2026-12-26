<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers\X;

use Carbon\CarbonImmutable;

final class XReadFloor
{
    /** @param array<string, mixed> $item */
    public static function isOlderThan(array $item, CarbonImmutable $floor): bool
    {
        return CarbonImmutable::parse((string) data_get($item, 'created_at'))->lt($floor);
    }
}
