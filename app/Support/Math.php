<?php

declare(strict_types=1);

namespace App\Support;

final class Math
{
    public static function percentage(float $part, float $total): float
    {
        if ($total === 0.0) {
            return 0.0;
        }

        return ($part / $total) * 100;
    }
}
