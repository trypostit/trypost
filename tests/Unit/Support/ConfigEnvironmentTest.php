<?php

declare(strict_types=1);

use App\Support\ConfigEnvironment;

afterEach(function () {
    putenv('TRYPOST_TEST_LIMIT');
    unset($_ENV['TRYPOST_TEST_LIMIT'], $_SERVER['TRYPOST_TEST_LIMIT']);
});

test('optionalInt returns the default when unset, null when empty, the integer when set', function () {
    expect(ConfigEnvironment::optionalInt('TRYPOST_TEST_LIMIT', 7))->toBe(7);

    putenv('TRYPOST_TEST_LIMIT=');
    $_ENV['TRYPOST_TEST_LIMIT'] = '';
    expect(ConfigEnvironment::optionalInt('TRYPOST_TEST_LIMIT', 7))->toBeNull();

    putenv('TRYPOST_TEST_LIMIT=12');
    $_ENV['TRYPOST_TEST_LIMIT'] = '12';
    expect(ConfigEnvironment::optionalInt('TRYPOST_TEST_LIMIT', 7))->toBe(12);
});

test('optionalInt turns the limit off for zero or a value that is not a positive number', function (string $value) {
    putenv("TRYPOST_TEST_LIMIT={$value}");
    $_ENV['TRYPOST_TEST_LIMIT'] = $value;

    expect(ConfigEnvironment::optionalInt('TRYPOST_TEST_LIMIT', 7))->toBeNull();
})->with([
    'false' => 'false',
    'a word' => 'off',
    'negative' => '-5',
    'zero' => '0',
]);
