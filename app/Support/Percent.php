<?php

declare(strict_types=1);

namespace App\Support;

final class Percent
{
    public static function of(float $part, float $whole, int $precision = 1): float
    {
        if ($whole == 0) {
            return 0.0;
        }

        return round($part / $whole * 100, $precision);
    }

    public static function change(float $current, float $past, int $precision = 1): ?float
    {
        if ($past == 0) {
            return null;
        }

        return round(($current - $past) / $past * 100, $precision);
    }
}
