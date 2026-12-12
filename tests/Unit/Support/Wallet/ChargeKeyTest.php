<?php

declare(strict_types=1);

use App\Support\Wallet\ChargeKey;

test('an attempt of a key reads back its number', function (string $storedKey, ?int $attempt) {
    expect(ChargeKey::attemptOf($storedKey, 'x-post:1:0:abc'))->toBe($attempt);
})->with([
    ['x-post:1:0:abc', 1],
    ['x-post:1:0:abc#2', 2],
    ['x-post:1:0:abc#13', 13],
    ['x-post:1:0:abc#x', null],
    ['x-post:1:0:abcd', null],
    ['x-post:1:0:abc:parent#2', null],
    ['other:x-post:1:0:abc#2', null],
]);

test('the attempts of a key start at the attempt asked, the first attempt being the bare key', function () {
    expect(ChargeKey::attempts('k', 1, 3))->toBe(['k', 'k#2', 'k#3'])
        ->and(ChargeKey::attempts('k', 11, 2))->toBe(['k#11', 'k#12']);
});
