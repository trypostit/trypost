<?php

declare(strict_types=1);

namespace App\Support\Admin;

final class Percent
{
    public static function of(float $part, float $whole, int $precision = 1): float
    {
        if ($whole == 0) {
            return 0.0;
        }

        return round($part / $whole * 100, $precision);
    }
}
