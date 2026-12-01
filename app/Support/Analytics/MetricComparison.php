<?php

declare(strict_types=1);

namespace App\Support\Analytics;

class MetricComparison
{
    /** @return array{value: int|float|null, previous: int|float|null, change: ?float} */
    public static function between(int|float|null $current, int|float|null $previous): array
    {
        return [
            'value' => $current,
            'previous' => $previous,
            'change' => self::change($current, $previous),
        ];
    }

    /** The change in percent, or null when either side is missing or the past is zero. */
    public static function change(?float $current, ?float $previous): ?float
    {
        if (blank($current)) {
            return null;
        }

        if (blank($previous)) {
            return null;
        }

        if ($previous === 0.0) {
            return null;
        }

        return round(($current - $previous) / $previous * 100, 2);
    }
}
