<?php

declare(strict_types=1);

use App\Support\Math;

test('a percentage retains its precision near a threshold', function (): void {
    expect(Math::percentage(1996, 10000))->toBe(19.96)
        ->and(Math::percentage(1, 8))->toBe(12.5)
        ->and(Math::percentage(5, 5))->toBe(100.0);
});

test('an empty whole gives 0, never a division by zero', function (): void {
    expect(Math::percentage(0, 0))->toBe(0.0)
        ->and(Math::percentage(3, 0))->toBe(0.0);
});
