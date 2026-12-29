<?php

declare(strict_types=1);

namespace App\Enums\Analytics;

use App\Dto\Analytics\DateRange;

enum PublicationPeriod: string
{
    case Current = 'current';
    case Previous = 'previous';

    public function rangeFrom(DateRange $current): DateRange
    {
        return match ($this) {
            self::Current => $current,
            self::Previous => $current->previous(),
        };
    }
}
