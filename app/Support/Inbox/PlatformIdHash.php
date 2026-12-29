<?php

declare(strict_types=1);

namespace App\Support\Inbox;

/**
 * Network ids are unbounded text (an AT URI, a Google resource name), so the
 * unique indexes and lookups use their SHA-256 instead.
 */
class PlatformIdHash
{
    public static function hash(string $platformId): string
    {
        return hash('sha256', $platformId);
    }

    /**
     * @param  list<string>  $platformIds
     * @return list<string>
     */
    public static function hashAll(array $platformIds): array
    {
        return collect($platformIds)->unique()->map(fn (string $platformId): string => self::hash($platformId))->values()->all();
    }
}
