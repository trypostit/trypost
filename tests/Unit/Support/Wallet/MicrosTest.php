<?php

declare(strict_types=1);

use App\Support\Wallet\Micros;

test('converts cents to micros and back', function () {
    expect(Micros::fromCents(1000))->toBe(10_000_000)
        ->and(Micros::toCents(10_000_000))->toBe(1000)
        ->and(Micros::fromDollars(150))->toBe(150_000_000);
});

test('refuses to turn a fraction of a cent into cents', function () {
    Micros::toCents(5000);
})->throws(InvalidArgumentException::class);

test('formats micros as dollars', function () {
    foreach (microsCorpus() as $row) {
        expect(Micros::format($row['micros']))->toBe($row['text']);
    }
});

test('turns micros into the whole dollars they hold', function (int $micros, int $dollars) {
    expect(Micros::toWholeDollars($micros))->toBe($dollars);
})->with([
    'whole' => [150_000_000, 150],
    'with cents' => [10_990_000, 10],
    'nothing' => [0, 0],
]);
