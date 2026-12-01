<?php

declare(strict_types=1);

use App\Support\Admin\Percent;

test('a part of a whole is its share in percent, rounded to one decimal by default', function () {
    expect(Percent::of(127, 780))->toBe(16.3)
        ->and(Percent::of(1, 3, 2))->toBe(33.33)
        ->and(Percent::of(5, 5))->toBe(100.0);
});

test('an empty whole gives 0, never a division by zero', function () {
    expect(Percent::of(0, 0))->toBe(0.0)
        ->and(Percent::of(3, 0))->toBe(0.0);
});
