<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;

test('the ticks include the first and last bucket and spread evenly between them', function (int $count, int $ticks, array $indexes): void {
    expect(callTypeScript('lib/chartTicks', 'evenTickIndexes', [[$count, $ticks]]))->toBe([$indexes]);
})->with([
    'no buckets' => [0, 0, []],
    'one bucket' => [1, 1, [0]],
    'two buckets' => [2, 2, [0, 1]],
    'every bucket' => [7, 7, [0, 1, 2, 3, 4, 5, 6]],
    'a month in five' => [30, 5, [0, 7, 15, 22, 29]],
    'a year of months in six' => [12, 6, [0, 2, 4, 7, 9, 11]],
]);

test('as many labels as fit are shown, always with the first and last', function (array $widths, int $bucketWidth, array $indexes): void {
    expect(callTypeScript('lib/chartTicks', 'fittingTickIndexes', [[$widths, $bucketWidth]]))->toBe([$indexes]);
})->with([
    'no buckets' => [[], 10, []],
    'one bucket' => [[30], 0, [0]],
    'room for all' => [array_fill(0, 7, 30), 38, [0, 1, 2, 3, 4, 5, 6]],
    'one pixel short' => [array_fill(0, 7, 30), 37, [0, 2, 4, 6]],
    'one wide label' => [[30, 30, 30, 90, 30, 30, 30], 38, [0, 2, 4, 6]],
    'never more than eight' => [array_fill(0, 15, 10), 100, [0, 2, 4, 6, 8, 10, 12, 14]],
    'no room at all' => [array_fill(0, 30, 30), 0, [0, 29]],
]);

test('an axis tells months from days and weeks by its dates', function (Closure $dates, string $resolution): void {
    $buckets = array_map(fn (CarbonImmutable $date): array => ['start' => $date->toDateString()], $dates(CarbonImmutable::now('UTC')->startOfMonth()));

    expect(callTypeScript('lib/chartTicks', 'bucketResolution', [[$buckets]]))->toBe([$resolution]);
})->with([
    'no dates' => [fn (CarbonImmutable $month): array => [], 'daily'],
    'one day' => [fn (CarbonImmutable $month): array => [$month], 'daily'],
    'the last day of a month and the first of the next' => [fn (CarbonImmutable $month): array => [$month->subDay(), $month], 'daily'],
    'days across a month' => [fn (CarbonImmutable $month): array => [$month->subDay(), $month, $month->addDay()], 'daily'],
    'days with a gap' => [fn (CarbonImmutable $month): array => [$month, $month->addDays(14), $month->addDays(16)], 'daily'],
    'weeks' => [fn (CarbonImmutable $month): array => [$month, $month->addDays(7), $month->addDays(14)], 'daily'],
    'months' => [fn (CarbonImmutable $month): array => [$month, $month->addMonth(), $month->addMonths(2)], 'monthly'],
    'months from the middle of the first' => [fn (CarbonImmutable $month): array => [$month->addDays(20), $month->addMonth(), $month->addMonths(2)], 'monthly'],
]);
