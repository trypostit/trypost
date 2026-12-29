<?php

declare(strict_types=1);

namespace App\Support\Social;

use DomainException;
use Firebase\JWT\JWT;
use Illuminate\Support\Str;

/**
 * Reads the documented `scope` claim of a Bluesky session's access token:
 * `com.atproto.access` (account password), `com.atproto.appPassPrivileged`
 * (app password with direct message access) or `com.atproto.appPass` (no direct message access).
 *
 * @see https://github.com/bluesky-social/atproto/blob/main/packages/pds/src/auth-scope.ts
 */
class BlueskyTokenScope
{
    private const int JWT_PARTS = 3;

    private const array DIRECT_MESSAGE_SCOPES = ['com.atproto.access', 'com.atproto.appPassPrivileged'];

    public static function allowsDirectMessages(?string $accessJwt): bool
    {
        return collect(self::DIRECT_MESSAGE_SCOPES)->containsStrict(self::fromToken($accessJwt));
    }

    public static function fromToken(?string $accessJwt): ?string
    {
        $parts = Str::of((string) $accessJwt)->explode('.');

        if ($parts->count() !== self::JWT_PARTS) {
            return null;
        }

        try {
            $claims = JWT::jsonDecode(JWT::urlsafeB64Decode((string) $parts->get(1)));
        } catch (DomainException) {
            return null;
        }

        $scope = data_get($claims, 'scope');

        if (! is_string($scope)) {
            return null;
        }

        return $scope;
    }
}
