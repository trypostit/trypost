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
    $corpus = json_decode(file_get_contents(base_path('tests/fixtures/micros-corpus.json')), true, flags: JSON_THROW_ON_ERROR);

    foreach ($corpus as $row) {
        expect(Micros::format($row['micros']))->toBe($row['text']);
    }
});

test('reads dollars and cents typed as text', function (string $text, int $micros) {
    expect(Micros::fromDollarText($text))->toBe($micros);
})->with([
    'whole dollars' => ['5', 5_000_000],
    'cents' => ['5.25', 5_250_000],
    'one decimal' => ['0.5', 500_000],
]);

test('refuses text that is not dollars and cents', function (string $text) {
    Micros::fromDollarText($text);
})->with(['1.005', '-1', 'abc', ''])->throws(InvalidArgumentException::class);

test('turns micros into the whole dollars they hold', function (int $micros, int $dollars) {
    expect(Micros::toWholeDollars($micros))->toBe($dollars);
})->with([
    'whole' => [150_000_000, 150],
    'with cents' => [10_990_000, 10],
    'nothing' => [0, 0],
]);
