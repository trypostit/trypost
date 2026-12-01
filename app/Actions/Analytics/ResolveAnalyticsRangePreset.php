<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Enums\Analytics\DateRangePreset;
use Illuminate\Support\Arr;

class ResolveAnalyticsRangePreset
{
    public const array PRESETS = [
        DateRangePreset::SevenDays->value,
        DateRangePreset::ThirtyDays->value,
        DateRangePreset::MonthToDate->value,
        DateRangePreset::Custom->value,
    ];

    /** Reads the raw request input, before validation, so it may be anything. */
    public static function ignoresDates(mixed $range): bool
    {
        if (! is_string($range) || blank($range)) {
            return false;
        }

        return $range !== DateRangePreset::Custom->value;
    }

    /**
     * @param  array{range?: ?string, start?: ?string, end?: ?string}  $validated
     * @return array{range: string, selection: array{start?: string, end?: string, observed_through?: string, timezone: string}, clamped: bool}
     */
    public function selection(array $validated, string $timezone): array
    {
        $selection = Arr::whereNotNull(Arr::only($validated, ['start', 'end']));
        $preset = self::preset(data_get($validated, 'range'), $selection);

        if ($preset !== DateRangePreset::Custom) {
            $selection = $preset->dates($timezone);
        }

        if ($preset !== DateRangePreset::Custom && data_get($selection, 'end') === now($timezone)->toDateString()) {
            data_set($selection, 'observed_through', now('UTC')->toDateString());
        }

        data_set($selection, 'timezone', $timezone);

        return ['range' => $preset->value, 'selection' => $selection, 'clamped' => $preset === DateRangePreset::Custom];
    }

    /**
     * @param  array<string, string>  $selection
     */
    private static function preset(?string $range, array $selection): DateRangePreset
    {
        if (filled($range)) {
            return DateRangePreset::from($range);
        }

        if (filled($selection)) {
            return DateRangePreset::Custom;
        }

        return DateRangePreset::DEFAULT;
    }
}
