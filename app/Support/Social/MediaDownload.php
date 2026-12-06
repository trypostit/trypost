<?php

declare(strict_types=1);

namespace App\Support\Social;

use App\Exceptions\PlatformUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class MediaDownload
{
    public const int SMALL_FILE_TIMEOUT_SECONDS = 120;

    /**
     * @var list<int>
     */
    public const array RETRY_LADDER_SECONDS = [60, 120, 300, 600];

    private const int TIMEOUT_SECONDS = 600;

    /**
     * The path of a temporary file holding the media (the caller deletes it),
     * or null when the server refused it or sent nothing. A download that
     * drops midway, or a server that is down or busy (5xx, 429), throws
     * PlatformUnavailableException, so the publish retries.
     */
    public static function toTempFile(string $url, string $prefix, int $timeoutSeconds = self::TIMEOUT_SECONDS): ?string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix);

        if ($path === false) {
            Log::error('Media download could not create a temporary file', ['url' => $url]);

            return null;
        }

        try {
            $response = Http::sink($path)->timeout($timeoutSeconds)->get($url);
        } catch (ConnectionException $exception) {
            File::delete($path);

            throw new PlatformUnavailableException(
                message: "Media download dropped: {$exception->getMessage()}",
                retryLadderSeconds: self::RETRY_LADDER_SECONDS,
            );
        }

        if ($response->serverError() || $response->tooManyRequests()) {
            File::delete($path);

            throw new PlatformUnavailableException(
                message: "Media download answered HTTP {$response->status()}",
                httpStatus: $response->status(),
                retryLadderSeconds: self::RETRY_LADDER_SECONDS,
            );
        }

        $bytes = File::size($path);

        if ($response->failed() || $bytes === 0) {
            Log::error('Media download failed', ['url' => $url, 'status' => $response->status(), 'bytes' => $bytes]);
            File::delete($path);

            return null;
        }

        return $path;
    }
}
