<?php

declare(strict_types=1);

namespace App\Support\Social;

use App\Exceptions\PlatformUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

final class MediaDownload
{
    /**
     * @var list<int>
     */
    private const array RETRY_DELAYS_SECONDS = [60, 120, 300, 600];

    private const int TIMEOUT_SECONDS = 600;

    /**
     * The path of a temporary file holding the media (the caller deletes it),
     * or null when the server refused it or sent nothing. A download that
     * drops midway throws PlatformUnavailableException, so the publish retries.
     */
    public static function toTempFile(string $url, string $prefix, int $timeoutSeconds = self::TIMEOUT_SECONDS): ?string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix);
        $response = self::to($url, $path, $timeoutSeconds);

        if ($response->failed() || File::size($path) === 0) {
            File::delete($path);

            return null;
        }

        return $path;
    }

    private static function to(string $url, string $path, int $timeoutSeconds): Response
    {
        try {
            return Http::sink($path)->timeout($timeoutSeconds)->get($url);
        } catch (ConnectionException $exception) {
            File::delete($path);

            throw new PlatformUnavailableException(
                message: "Media download dropped: {$exception->getMessage()}",
                retryDelaysSeconds: self::RETRY_DELAYS_SECONDS,
            );
        }
    }
}
