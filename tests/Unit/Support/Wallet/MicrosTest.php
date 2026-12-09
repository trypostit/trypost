<?php

declare(strict_types=1);

use App\Support\Wallet\Micros;

it('converts cents to micros and back', function () {
    expect(Micros::fromCents(1000))->toBe(10_000_000)
        ->and(Micros::toCents(10_000_000))->toBe(1000)
        ->and(Micros::fromDollars(150))->toBe(150_000_000);
});

it('refuses to turn a fraction of a cent into cents', function () {
    Micros::toCents(5000);
})->throws(InvalidArgumentException::class);

it('formats micros as dollars', function (int $micros, string $text) {
    expect(Micros::format($micros))->toBe($text);
})->with('micros formats');
