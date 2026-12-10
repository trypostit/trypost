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

    public static function fromDollarText(string $dollars): int
    {
        if (! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $dollars, $parts)) {
            throw new InvalidArgumentException("{$dollars} is not an amount in dollars and cents.");
        }

        return self::fromCents(((int) $parts[1]) * 100 + (int) str_pad(data_get($parts, 2, ''), 2, '0'));
    }

    public static function format(int $micros): string
    {
        $text = self::formatAbsolute(abs($micros));

        if ($micros >= 0 || $text === '$0.00') {
            return $text;
        }

        return "-{$text}";
    }

    private static function formatAbsolute(int $absolute): string
    {
        $mills = intdiv($absolute + self::PER_MILL / 2, self::PER_MILL);
        $dollars = number_format(intdiv($mills, 1000));

        if ($mills % 10 !== 0) {
            $fraction = str_pad((string) ($mills % 1000), 3, '0', STR_PAD_LEFT);

            return "\${$dollars}.{$fraction}";
        }

        $cents = str_pad((string) intdiv($mills % 1000, 10), 2, '0', STR_PAD_LEFT);

        return "\${$dollars}.{$cents}";
    }
}
