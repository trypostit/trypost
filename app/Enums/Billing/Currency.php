<?php

declare(strict_types=1);

namespace App\Enums\Billing;

enum Currency: string
{
    case Usd = 'usd';
    case Brl = 'brl';

    /**
     * Guards against a quote read the wrong way round (reais per dollar
     * against dollars per real) or a broken one; a new currency sets its range.
     */
    public function isPlausibleRateFromDollars(float $rate): bool
    {
        [$lowest, $highest] = match ($this) {
            self::Usd => [1.0, 1.0],
            self::Brl => [1.0, 20.0],
        };

        return $rate >= $lowest && $rate <= $highest;
    }
}
