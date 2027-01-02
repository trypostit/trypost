<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\PinterestPublishException;
use App\Exceptions\TokenExpiredException;
use Illuminate\Support\Facades\Http;

test('HTTP 401 throws TokenExpiredException', function (): void {
    $response = Http::response(['message' => 'Access token expired.'], 401);
    $fakeResponse = Http::fake(['*' => $response])->post('https://api.pinterest.com/test');

    PinterestPublishException::fromApiResponse($fakeResponse);
})->throws(TokenExpiredException::class);

test('HTTP 429 maps to RateLimit category', function (): void {
    $response = Http::response(['message' => 'Too many requests.'], 429);
    $fakeResponse = Http::fake(['*' => $response])->post('https://api.pinterest.com/test');

    $exception = PinterestPublishException::fromApiResponse($fakeResponse);

    expect($exception->category)->toBe(ErrorCategory::RateLimit)
        ->and($exception->userMessage)->toBe('Rate limit exceeded. Please try again later.');
});

test('HTTP 403 maps to Permission category', function (): void {
    $response = Http::response(['message' => 'Forbidden.'], 403);
    $fakeResponse = Http::fake(['*' => $response])->post('https://api.pinterest.com/test');

    $exception = PinterestPublishException::fromApiResponse($fakeResponse);

    expect($exception->category)->toBe(ErrorCategory::Permission)
        ->and($exception->userMessage)->toBe('Not authorized to create pins on this board.');
});

test('HTTP 404 maps to ContentPolicy category', function (): void {
    $response = Http::response(['code' => 2, 'message' => 'Board not found.'], 404);
    $fakeResponse = Http::fake(['*' => $response])->post('https://api.pinterest.com/test');

    $exception = PinterestPublishException::fromApiResponse($fakeResponse);

    expect($exception->category)->toBe(ErrorCategory::ContentPolicy)
        ->and($exception->userMessage)->toBe('Pinterest could not find the selected board. It may have been deleted or you no longer have access to it.');
});

test('HTTP 400 with board in body maps to ContentPolicy category', function (): void {
    $response = Http::response(['message' => 'Invalid board_id provided.'], 400);
    $fakeResponse = Http::fake(['*' => $response])->post('https://api.pinterest.com/test');

    $exception = PinterestPublishException::fromApiResponse($fakeResponse);

    expect($exception->category)->toBe(ErrorCategory::ContentPolicy)
        ->and($exception->userMessage)->toBe('Invalid board. Please select a valid board.');
});

test('processing status failed maps to MediaFormat category', function (): void {
    $exception = PinterestPublishException::fromProcessingStatus('failed');

    expect($exception->category)->toBe(ErrorCategory::MediaFormat)
        ->and($exception->userMessage)->toBe('Media processing failed. Please try a different file.')
        ->and($exception->isNetworkRejection())->toBeTrue();
});

test('processing status unknown maps to Unknown category', function (): void {
    $exception = PinterestPublishException::fromProcessingStatus('pending', 'raw response');

    expect($exception->category)->toBe(ErrorCategory::Unknown)
        ->and($exception->isNetworkRejection())->toBeFalse();
});

test('HTTP 500 maps to ServerError category', function (): void {
    $response = Http::response(['message' => 'Internal server error.'], 500);
    $fakeResponse = Http::fake(['*' => $response])->post('https://api.pinterest.com/test');

    $exception = PinterestPublishException::fromApiResponse($fakeResponse);

    expect($exception->category)->toBe(ErrorCategory::ServerError)
        ->and($exception->userMessage)->toBe('Pinterest server error. Please try again.');
});

test('platform returns pinterest', function (): void {
    $exception = PinterestPublishException::fromProcessingStatus('unknown');

    expect($exception->platform())->toBe(Platform::Pinterest);
});

test('only a Pinterest rejection caused by the user is marked as a network rejection', function (int $status, array $body, bool $marked): void {
    $fakeResponse = Http::fake(['*' => Http::response($body, $status)])
        ->post(config('trypost.platforms.pinterest.api').'/pins');

    expect(PinterestPublishException::fromApiResponse($fakeResponse)->isNetworkRejection())->toBe($marked);
})->with([
    'user lacks permission' => [403, ['code' => 403, 'message' => 'Forbidden'], true],
    'undocumented code 1' => [400, ['code' => 1, 'message' => "Sorry! This site doesn't allow you to save Pins."], false],
    'a board we sent that does not exist' => [404, ['code' => 404, 'message' => 'Not found'], false],
    'rate limit' => [429, ['code' => 429, 'message' => 'Too many requests'], false],
]);

test('a refused pin fails with Pinterest\'s own message', function (): void {
    $fakeResponse = Http::fake(['*' => Http::response(['code' => 1, 'message' => "Sorry! This site doesn't allow you to save Pins."], 400)])
        ->post(config('trypost.platforms.pinterest.api').'/pins');

    $exception = PinterestPublishException::refused($fakeResponse);

    expect($exception->category)->toBe(ErrorCategory::Refused)
        ->and($exception->userMessage)->toBe("Sorry! This site doesn't allow you to save Pins.")
        ->and($exception->platformErrorCode)->toBe('400')
        ->and($exception->isNetworkRejection())->toBeFalse();
});

test('a refused pin without a message fails with Pinterest\'s whole answer', function (array $body, string $userMessage): void {
    $fakeResponse = Http::fake(['*' => Http::response($body, 400)])
        ->post(config('trypost.platforms.pinterest.api').'/pins');

    expect(PinterestPublishException::refused($fakeResponse)->userMessage)->toBe($userMessage);
})->with([
    'no message' => [['code' => 1], '{"code":1}'],
    'a null message' => [['code' => 1, 'message' => null], '{"code":1,"message":null}'],
    'an empty message' => [['code' => 1, 'message' => ''], '{"code":1,"message":""}'],
]);
