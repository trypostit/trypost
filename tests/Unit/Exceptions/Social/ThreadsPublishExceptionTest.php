<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\ThreadsPublishException;
use App\Exceptions\TokenExpiredException;
use Illuminate\Support\Facades\Http;

test('code 190 throws TokenExpiredException', function (): void {
    $response = Http::response([
        'error' => [
            'message' => 'Invalid OAuth access token.',
            'type' => 'OAuthException',
            'code' => 190,
        ],
    ], 400);

    $fakeResponse = Http::fake(['*' => $response])->post('https://graph.threads.net/test');

    ThreadsPublishException::fromApiResponse($fakeResponse);
})->throws(TokenExpiredException::class);

test('error code 190 throws TokenExpiredException', function (): void {
    $response = Http::response([
        'error' => [
            'message' => 'Access token expired.',
            'type' => 'ThreadsException',
            'code' => 190,
        ],
    ], 400);

    $fakeResponse = Http::fake(['*' => $response])->post('https://graph.threads.net/test');

    ThreadsPublishException::fromApiResponse($fakeResponse);
})->throws(TokenExpiredException::class);

test('HTTP 429 maps to RateLimit category', function (): void {
    $response = Http::response([
        'error' => [
            'message' => 'Application request limit reached.',
            'type' => 'ThreadsException',
            'code' => 4,
        ],
    ], 429);

    $fakeResponse = Http::fake(['*' => $response])->post('https://graph.threads.net/test');

    $exception = ThreadsPublishException::fromApiResponse($fakeResponse);

    expect($exception)
        ->toBeInstanceOf(ThreadsPublishException::class)
        ->and($exception->category)->toBe(ErrorCategory::RateLimit)
        ->and($exception->userMessage)->toBe('Rate limit exceeded. Please try again later.');
});

test('body containing "text can\'t be blank" maps to ContentPolicy category', function (): void {
    $response = Http::response([
        'error' => [
            'message' => "text can't be blank",
            'type' => 'ThreadsException',
            'code' => 100,
        ],
    ], 400);

    $fakeResponse = Http::fake(['*' => $response])->post('https://graph.threads.net/test');

    $exception = ThreadsPublishException::fromApiResponse($fakeResponse);

    expect($exception->category)->toBe(ErrorCategory::ContentPolicy)
        ->and($exception->userMessage)->toBe('Post text is required.');
});

test('"text can\'t be blank" check is case insensitive', function (): void {
    $response = Http::response([
        'error' => [
            'message' => "Text Can't Be Blank",
            'type' => 'ThreadsException',
            'code' => 100,
        ],
    ], 400);

    $fakeResponse = Http::fake(['*' => $response])->post('https://graph.threads.net/test');

    $exception = ThreadsPublishException::fromApiResponse($fakeResponse);

    expect($exception->category)->toBe(ErrorCategory::ContentPolicy);
});

test('unknown error maps to Unknown category with error message', function (): void {
    $response = Http::response([
        'error' => [
            'message' => 'An unexpected error occurred.',
            'type' => 'ThreadsException',
            'code' => 9999,
        ],
    ], 400);

    $fakeResponse = Http::fake(['*' => $response])->post('https://graph.threads.net/test');

    $exception = ThreadsPublishException::fromApiResponse($fakeResponse);

    expect($exception->category)->toBe(ErrorCategory::Unknown)
        ->and($exception->userMessage)->toBe('An unexpected error occurred.');
});

test('HTTP 500 maps to ServerError category', function (): void {
    $response = Http::response([
        'error' => [
            'message' => 'Internal server error.',
            'type' => 'ThreadsException',
            'code' => 1,
        ],
    ], 500);

    $fakeResponse = Http::fake(['*' => $response])->post('https://graph.threads.net/test');

    $exception = ThreadsPublishException::fromApiResponse($fakeResponse);

    expect($exception->category)->toBe(ErrorCategory::ServerError)
        ->and($exception->userMessage)->toBe('Threads server error. Please try again.');
});

test('platform returns threads', function (): void {
    $response = Http::response([
        'error' => [
            'message' => 'Some error.',
            'type' => 'ThreadsException',
            'code' => 9999,
        ],
    ], 400);

    $fakeResponse = Http::fake(['*' => $response])->post('https://graph.threads.net/test');

    $exception = ThreadsPublishException::fromApiResponse($fakeResponse);

    expect($exception->platform())->toBe(Platform::Threads);
});

test('only an account rate limit from Threads is marked as a network rejection', function (int $status, ?int $code, bool $marked): void {
    $fakeResponse = Http::fake(['*' => Http::response([
        'error' => array_filter(['code' => $code, 'message' => 'Rejected']),
    ], $status)])->post(config('trypost.platforms.threads.graph_api').'/me/threads');

    expect(ThreadsPublishException::fromApiResponse($fakeResponse)->isNetworkRejection())->toBe($marked);
})->with([
    'user request limit' => [400, 17, true],
    'app request limit' => [400, 4, false],
    'bare 429' => [429, null, false],
]);
