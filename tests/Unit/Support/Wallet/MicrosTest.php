<?php

declare(strict_types=1);

use App\Support\Wallet\Micros;

test('converts cents to micros and back', function (): void {
    expect(Micros::fromCents(1000))->toBe(10_000_000)
        ->and(Micros::toCents(10_000_000))->toBe(1000)
        ->and(Micros::fromDollars(150))->toBe(150_000_000);
});

test('refuses to turn a fraction of a cent into cents', function (): void {
    Micros::toCents(5000);
})->throws(InvalidArgumentException::class);

test('formats micros as dollars', function (int $micros, string $text): void {
    expect(Micros::format($micros))->toBe($text);
})->with(fn (): array => microsCorpus()->mapWithKeys(fn (array $row): array => [(string) $row['micros'] => [$row['micros'], $row['text']]])->all());

test('formats a balance in whole cents, never more than it holds', function (int $micros, string $text): void {
    expect(Micros::formatBalance($micros))->toBe($text);
})->with([
    'half a cent over' => [14_995_000, '$14.99'],
    'just under a dollar' => [9_999_999, '$9.99'],
    'whole cents' => [14_990_000, '$14.99'],
    'whole dollars' => [25_000_000, '$25.00'],
    'thousands' => [14_995_000_000, '$14,995.00'],
    'less than a cent' => [5_000, '$0.00'],
    'empty' => [0, '$0.00'],
    'overdrawn' => [-5_000, '-$0.01'],
]);

test('turns micros into the whole dollars they hold', function (int $micros, int $dollars): void {
    expect(Micros::toWholeDollars($micros))->toBe($dollars);
})->with([
    'whole' => [150_000_000, 150],
    'with cents' => [10_990_000, 10],
    'nothing' => [0, 0],
]);

test('a decimal dollar amount becomes its exact micros', function (string $amount, int $micros): void {
    expect(Micros::fromDecimalDollars($amount))->toBe($micros);
})->with([
    'whole dollars' => ['5', 5_000_000],
    'one decimal' => ['0.5', 500_000],
    'two decimals' => ['0.29', 290_000],
    'the largest amount' => ['9999999.99', 9_999_999_990_000],
]);
