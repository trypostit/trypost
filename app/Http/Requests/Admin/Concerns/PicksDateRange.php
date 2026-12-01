<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Concerns;

use App\Dto\Analytics\DateRange;
use App\Enums\Analytics\DateRangePreset;

/** The request using it declares `MAX_DAYS_BACK`. */
trait PicksDateRange
{
    public function rangePreset(): DateRangePreset
    {
        return $this->enum('range', DateRangePreset::class) ?? DateRangePreset::DEFAULT;
    }

    public function picksCustomRange(): bool
    {
        return $this->rangePreset() === DateRangePreset::Custom;
    }

    /**
     * @return array{start: string, end: string}
     */
    public function rangeDates(): array
    {
        return $this->rangePreset()->dates($this->timezone(), $this->validated('start'), $this->validated('end'));
    }

    public function dateRange(): DateRange
    {
        $dates = $this->rangeDates();

        return DateRange::fromDates(data_get($dates, 'start'), data_get($dates, 'end'), $this->timezone());
    }

    public function timezone(): string
    {
        return $this->user()->timezone;
    }

    public function today(): string
    {
        return now($this->timezone())->toDateString();
    }

    public function earliestDay(): string
    {
        return now($this->timezone())->startOfDay()->subDays(static::MAX_DAYS_BACK)->toDateString();
    }

    /**
     * @return array{range: array{start: string, end: string}, bounds: array{min: string, max: string}}
     */
    public function rangeProps(): array
    {
        return [
            'range' => $this->rangeDates(),
            'bounds' => [
                'min' => $this->earliestDay(),
                'max' => $this->today(),
            ],
        ];
    }

    /**
     * @return array{range: string, start: string, end: string}
     */
    public function rangeFilters(): array
    {
        $dates = $this->rangeDates();

        return [
            'range' => $this->rangePreset()->value,
            'start' => data_get($dates, 'start'),
            'end' => data_get($dates, 'end'),
        ];
    }
}
