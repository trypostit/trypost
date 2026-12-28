<?php

declare(strict_types=1);

namespace App\Enums\TikTok;

use App\Enums\Analytics\CollectionError;
use Illuminate\Http\Client\Response;

/**
 * TikTok API v2 `error.code` values.
 *
 * @see https://developers.tiktok.com/doc/tiktok-api-v2-error-handling
 */
enum ApiError: string
{
    case AccessTokenInvalid = 'access_token_invalid';
    case InternalError = 'internal_error';
    case InvalidFileUpload = 'invalid_file_upload';
    case InvalidParams = 'invalid_params';
    case RateLimitExceeded = 'rate_limit_exceeded';
    case ScopeNotAuthorized = 'scope_not_authorized';
    case ScopePermissionMissed = 'scope_permission_missed';
    case Unknown = 'unknown';

    private const NO_ERROR_CODES = ['', 'ok'];

    /**
     * Null when TikTok answered without an error; a code TikTok does not
     * document reads as unknown.
     */
    public static function fromResponse(Response $response): ?self
    {
        $code = $response->json('error.code');

        if (! is_string($code)) {
            return null;
        }

        if (collect(self::NO_ERROR_CODES)->containsStrict($code)) {
            return null;
        }

        return self::tryFrom($code) ?? self::Unknown;
    }

    public function collectionError(): CollectionError
    {
        return match ($this) {
            self::RateLimitExceeded => CollectionError::RateLimited,
            self::AccessTokenInvalid => CollectionError::Authentication,
            self::InternalError => CollectionError::Transient,
            self::ScopeNotAuthorized, self::ScopePermissionMissed => CollectionError::Permission,
            self::InvalidParams, self::InvalidFileUpload, self::Unknown => CollectionError::Malformed,
        };
    }
}
