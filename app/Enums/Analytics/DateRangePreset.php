<?php

declare(strict_types=1);

namespace App\Enums\Analytics;

use Carbon\CarbonInterface;

enum DateRangePreset: string
{
    case SevenDays = '7d';
    case ThirtyDays = '30d';
    case SixtyDays = '60d';
    case NinetyDays = '90d';
    case MonthToDate = 'mtd';
    case Custom = 'custom';

    public const self DEFAULT = self::ThirtyDays;

    /** @return list<self> */
    public static function app(): array
    {
        return [self::SevenDays, self::ThirtyDays, self::MonthToDate, self::Custom];
    }

    /** @return list<self> */
    public static function admin(): array
    {
        return [self::SevenDays, self::ThirtyDays, self::SixtyDays, self::NinetyDays];
    }

    /** @return array{start: string, end: string} */
    public function dates(string $timezone, ?string $start = null, ?string $end = null): array
    {
        $today = now($timezone)->startOfDay();

        return match ($this) {
            self::SevenDays => self::between($today->subDays(6), $today),
            self::ThirtyDays => self::between($today->subDays(29), $today),
            self::SixtyDays => self::between($today->subDays(59), $today),
            self::NinetyDays => self::between($today->subDays(89), $today),
            self::MonthToDate => self::between($today->startOfMonth(), $today),
            self::Custom => ['start' => (string) $start, 'end' => (string) $end],
        };
    }

    /**
     * @return array{start: string, end: string}
     */
    private static function between(CarbonInterface $start, CarbonInterface $end): array
    {
        return ['start' => $start->toDateString(), 'end' => $end->toDateString()];
    }
}
