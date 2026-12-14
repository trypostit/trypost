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

test('formats micros as dollars', function (int $micros, string $text) {
    expect(Micros::format($micros))->toBe($text);
})->with(fn (): array => microsCorpus()->mapWithKeys(fn (array $row): array => [(string) $row['micros'] => [$row['micros'], $row['text']]])->all());

test('turns micros into the whole dollars they hold', function (int $micros, int $dollars) {
    expect(Micros::toWholeDollars($micros))->toBe($dollars);
})->with([
    'whole' => [150_000_000, 150],
    'with cents' => [10_990_000, 10],
    'nothing' => [0, 0],
]);

test('a decimal dollar amount becomes micros without a float', function (string $amount, int $micros) {
    expect(Micros::fromDecimalDollars($amount))->toBe($micros);
})->with([
    'whole dollars' => ['5', 5_000_000],
    'one decimal' => ['0.5', 500_000],
    'two decimals' => ['0.29', 290_000],
    'the largest amount' => ['9999999.99', 9_999_999_990_000],
]);
