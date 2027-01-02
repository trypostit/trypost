<?php

declare(strict_types=1);

use App\Exceptions\PlatformUnavailableException;
use App\Support\Social\MediaDownload;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

test('a downloaded file is kept in a temporary file for the caller', function (): void {
    Http::fake(['https://example.com/*' => Http::response('media-bytes', 200)]);

    $path = MediaDownload::toTempFile('https://example.com/video.mp4', 'test_');

    expect(File::get($path))->toBe('media-bytes');

    File::delete($path);
});

test('a refused or empty download returns null and removes its temporary file', function (int $status, string $body): void {
    $sink = null;

    Http::fake(['https://example.com/*' => function (Request $request, array $options) use (&$sink, $body, $status) {
        $sink = data_get($options, 'sink');

        return Http::response($body, $status);
    }]);

    expect(MediaDownload::toTempFile('https://example.com/video.mp4', 'test_'))->toBeNull();

    $this->assertFileDoesNotExist($sink);
})->with([
    'refused' => [404, 'missing'],
    'empty' => [200, ''],
]);

test('a dropped download removes its temporary file and retries the publish on the ladder', function (): void {
    $sink = null;

    Http::fake(['https://example.com/*' => function (Request $request, array $options) use (&$sink) {
        $sink = data_get($options, 'sink');

        return Http::failedConnection('cURL error 18: transfer closed with 33104435 bytes remaining to read');
    }]);

    try {
        MediaDownload::toTempFile('https://example.com/video.mp4', 'test_');
        $this->fail('The dropped download did not throw.');
    } catch (PlatformUnavailableException $exception) {
        expect($exception->getMessage())->toContain('Media download dropped')
            ->and($exception->retryLadderSeconds)->toBe([60, 120, 300, 600]);
    }

    $this->assertFileDoesNotExist($sink);
});

test('a server that is down or busy retries the publish on the ladder', function (int $status): void {
    $sink = null;

    Http::fake(['https://example.com/*' => function (Request $request, array $options) use (&$sink, $status) {
        $sink = data_get($options, 'sink');

        return Http::response('unavailable', $status);
    }]);

    try {
        MediaDownload::toTempFile('https://example.com/video.mp4', 'test_');
        $this->fail('The unavailable server did not throw.');
    } catch (PlatformUnavailableException $exception) {
        expect($exception->httpStatus)->toBe($status)
            ->and($exception->retryLadderSeconds)->toBe([60, 120, 300, 600]);
    }

    $this->assertFileDoesNotExist($sink);
})->with([
    'server error' => [503],
    'too many requests' => [429],
]);

test('the download waits the timeout it is given', function (): void {
    $timeout = null;

    Http::fake(['https://example.com/*' => function (Request $request, array $options) use (&$timeout) {
        $timeout = data_get($options, 'timeout');

        return Http::response('image-bytes', 200);
    }]);

    File::delete(MediaDownload::toTempFile('https://example.com/image.jpg', 'test_', MediaDownload::SMALL_FILE_TIMEOUT_SECONDS));

    expect($timeout)->toBe(MediaDownload::SMALL_FILE_TIMEOUT_SECONDS);
});
