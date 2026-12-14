<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use Illuminate\Support\Str;
use InvalidArgumentException;
use NumberFormatter;

final class Micros
{
    private const int PER_DOLLAR = 1_000_000;

    private const int PER_CENT = 10_000;

    private const int MIN_FRACTION_DIGITS = 2;

    private const int MAX_FRACTION_DIGITS = 3;

    private const string CURRENCY = 'USD';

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
        $dollars = round(self::toDollars($micros), self::MAX_FRACTION_DIGITS);

        if ($dollars === 0.0) {
            return self::formatter()->formatCurrency(0, self::CURRENCY);
        }

        return self::formatter()->formatCurrency($dollars, self::CURRENCY);
    }

    public static function formatDollars(int $dollars): string
    {
        return self::format(self::fromDollars($dollars));
    }

    private static function formatter(): NumberFormatter
    {
        $formatter = new NumberFormatter('en_US', NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, self::MIN_FRACTION_DIGITS);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, self::MAX_FRACTION_DIGITS);
        $formatter->setAttribute(NumberFormatter::ROUNDING_MODE, NumberFormatter::ROUND_HALFUP);

        return $formatter;
    }
}
