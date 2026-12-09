<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use InvalidArgumentException;

final class Micros
{
    public const PER_DOLLAR = 1_000_000;

    private const PER_CENT = 10_000;

    private const PER_MILL = 1_000;

    public static function fromCents(int $cents): int
    {
        return $cents * self::PER_CENT;
    }

    public static function toCents(int $micros): int
    {
        if ($micros % self::PER_CENT !== 0) {
            throw new InvalidArgumentException("{$micros} micros is not a whole number of cents.");
        }

        return intdiv($micros, self::PER_CENT);
    }

    public static function fromDollars(int $dollars): int
    {
        return $dollars * self::PER_DOLLAR;
    }

    public static function format(int $micros): string
    {
        $absolute = abs($micros);
        $text = self::formatAbsolute($absolute);
        $isZero = $text === '$0.00';

        return $micros < 0 && ! $isZero ? "-{$text}" : $text;
    }

    private static function formatAbsolute(int $absolute): string
    {
        $isSubDollarFraction = $absolute < self::PER_DOLLAR && $absolute % self::PER_CENT !== 0;

        if ($isSubDollarFraction) {
            $mills = intdiv($absolute + self::PER_MILL / 2, self::PER_MILL);

            if ($mills % 10 !== 0) {
                return '$0.'.str_pad((string) $mills, 3, '0', STR_PAD_LEFT);
            }
        }

        $cents = intdiv($absolute + self::PER_CENT / 2, self::PER_CENT);
        $dollars = number_format(intdiv($cents, 100));
        $remainder = str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);

        return "\${$dollars}.{$remainder}";
    }
}
