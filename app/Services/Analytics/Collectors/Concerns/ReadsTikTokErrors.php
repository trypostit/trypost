<?php

declare(strict_types=1);

namespace App\Services\Analytics\Collectors\Concerns;

use App\Enums\TikTok\ApiError;
use Illuminate\Http\Client\Response;

trait ReadsTikTokErrors
{
    /** @var list<string> */
    private const array TIKTOK_NO_ERROR_CODES = ['', 'ok'];

    /**
     * Null when TikTok answered without an error; a code TikTok does not
     * document reads as unknown.
     */
    private function tikTokError(Response $response): ?ApiError
    {
        $code = $response->json('error.code');

        if (! is_string($code)) {
            return null;
        }

        if (collect(self::TIKTOK_NO_ERROR_CODES)->containsStrict($code)) {
            return null;
        }

        return ApiError::tryFrom($code) ?? ApiError::Unknown;
    }
}
