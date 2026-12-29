<?php

declare(strict_types=1);

use App\Support\Social\BlueskyTokenScope;
use Illuminate\Support\Str;

function blueskyTestJwt(string $payload): string
{
    return 'header.'.Str::rtrim(strtr(base64_encode($payload), '+/', '-_'), '=').'.signature';
}

test('a session token allows direct messages only with an account or privileged app password scope', function (string $scope, bool $allowed) {
    $token = blueskyTestJwt(json_encode(['scope' => $scope]));

    expect(BlueskyTokenScope::fromToken($token))->toBe($scope)
        ->and(BlueskyTokenScope::allowsDirectMessages($token))->toBe($allowed);
})->with([
    'account password' => ['com.atproto.access', true],
    'privileged app password' => ['com.atproto.appPassPrivileged', true],
    'app password' => ['com.atproto.appPass', false],
]);

test('a token that is not a readable session token has no scope and allows no direct messages', function (?string $token) {
    expect(BlueskyTokenScope::fromToken($token))->toBeNull()
        ->and(BlueskyTokenScope::allowsDirectMessages($token))->toBeFalse();
})->with([
    'none' => [null],
    'not a JWT' => ['abc'],
    'too many parts' => ['a.b.c.d'],
    'a payload that is not base64' => ['header.!!!.signature'],
    'a payload that is not JSON' => [fn () => blueskyTestJwt('not json')],
    'a payload without a scope' => [fn () => blueskyTestJwt(json_encode(['sub' => 'did:plc:me']))],
    'a scope that is not text' => [fn () => blueskyTestJwt(json_encode(['scope' => ['com.atproto.access']]))],
]);
