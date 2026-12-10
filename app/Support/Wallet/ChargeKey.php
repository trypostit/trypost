<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * A key is unique across the whole ledger: the charge made after its earlier
 * charge was fully refunded, or after another wallet used it, stores the key
 * with `#2`, `#3`, ... Each attempt takes the number after the last one, so
 * the attempts of a key are contiguous and found by their exact keys.
 */
final class ChargeKey
{
    public static function forAttempt(string $key, int $attempt): string
    {
        if ($attempt === 1) {
            return $key;
        }

        return "{$key}#{$attempt}";
    }

    public static function attemptOf(string $storedKey, string $key): ?int
    {
        if ($storedKey === $key) {
            return 1;
        }

        if (! Str::startsWith($storedKey, "{$key}#")) {
            return null;
        }

        $suffix = Str::after($storedKey, "{$key}#");

        if (! Str::isMatch('/^\d+$/', $suffix)) {
            return null;
        }

        return (int) $suffix;
    }

    /**
     * @return list<string>
     */
    public static function attempts(string $key, int $from, int $count): array
    {
        return Collection::range($from, $from + $count - 1)
            ->map(fn (int $attempt): string => self::forAttempt($key, $attempt))
            ->all();
    }
}
