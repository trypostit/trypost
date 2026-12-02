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

    public static function to(string $url, string $path, int $timeoutSeconds = self::TIMEOUT_SECONDS): Response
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
