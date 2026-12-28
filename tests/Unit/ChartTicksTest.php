<?php

declare(strict_types=1);

test('the ticks include the first and last bucket and spread evenly between them', function (int $count, int $ticks, array $indexes) {
    expect(callTypeScript('lib/app/chartTicks', 'evenTickIndexes', [[$count, $ticks]]))->toBe([$indexes]);
})->with([
    'no buckets' => [0, 0, []],
    'one bucket' => [1, 1, [0]],
    'two buckets' => [2, 2, [0, 1]],
    'every bucket' => [7, 7, [0, 1, 2, 3, 4, 5, 6]],
    'a month in five' => [30, 5, [0, 7, 15, 22, 29]],
    'a year of months in six' => [12, 6, [0, 2, 4, 7, 9, 11]],
]);
