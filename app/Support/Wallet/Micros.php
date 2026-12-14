<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use Illuminate\Support\Number;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class Micros
{
    private const int PER_DOLLAR = 1_000_000;

    private const int PER_CENT = 10_000;

    private const int PER_MILL = 1_000;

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
        if (! Str::isMatch('/^\d+(?:\.\d{1,2})?$/', $dollars)) {
            throw new InvalidArgumentException("{$dollars} is not an amount in dollars and cents.");
        }

        $cents = Str::padRight(Str::match('/\.(\d{1,2})$/', $dollars), 2, '0');

        return self::fromCents(((int) Str::before($dollars, '.')) * 100 + (int) $cents);
    }

    public static function toWholeDollars(int $micros): int
    {
        return intdiv($micros, self::PER_DOLLAR);
    }

    public static function toWholeDollarsOrNull(?int $micros): ?int
    {
        return transform($micros, self::toWholeDollars(...));
    }

    public static function toDollars(int $micros): float
    {
        return $micros / self::PER_DOLLAR;
    }

    public static function formatOrNull(?int $micros): ?string
    {
        return transform($micros, self::format(...));
    }

    public static function format(int $micros): string
    {
        $mills = self::roundToMills($micros);
        $text = self::formatMills($mills);

        if ($micros >= 0 || $mills === 0) {
            return $text;
        }

        return "-{$text}";
    }

    public static function formatDollars(int $dollars): string
    {
        return self::format(self::fromDollars($dollars));
    }

    private static function roundToMills(int $micros): int
    {
        return intdiv(abs($micros) + self::PER_MILL / 2, self::PER_MILL);
    }

    private static function formatMills(int $mills): string
    {
        $dollars = Number::format(intdiv($mills, 1000));

        if ($mills % 10 !== 0) {
            $fraction = Str::padLeft((string) ($mills % 1000), 3, '0');

            return "\${$dollars}.{$fraction}";
        }

        $cents = Str::padLeft((string) intdiv($mills % 1000, 10), 2, '0');

        return "\${$dollars}.{$cents}";
    }
}
