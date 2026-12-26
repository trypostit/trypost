<?php

declare(strict_types=1);

use App\Services\Social\TokenRedactor;

test('redact strips access_token in URL form', function (): void {
    $input = 'POST https://api.example.com?access_token=abc123xyz&page=1';

    expect(TokenRedactor::redact($input))->toBe('POST https://api.example.com?access_token=[REDACTED]&page=1');
});

test('redact strips access_token in JSON form', function (): void {
    $input = '{"data":{"access_token":"abc123xyz","expires_in":3600}}';

    expect(TokenRedactor::redact($input))->toBe('{"data":{"access_token":"[REDACTED]","expires_in":3600}}');
});

test('redact strips Bearer authorization header', function (): void {
    $input = "Authorization: Bearer eyJhbGciOiJIUzI1NiJ9.payload.sig\n";

    expect(TokenRedactor::redact($input))->toBe("Authorization: Bearer [REDACTED]\n");
});

test('redact strips "token" JSON field', function (): void {
    $input = '{"token":"shhh-secret","other":"keep"}';

    expect(TokenRedactor::redact($input))->toBe('{"token":"[REDACTED]","other":"keep"}');
});

test('redact handles multiple secrets in the same body', function (): void {
    $input = 'access_token=one&refresh_token=two with Bearer xyz';
    $output = TokenRedactor::redact($input);

    expect($output)->toContain('access_token=[REDACTED]')
        ->toContain('Bearer [REDACTED]');
});

test('redact returns null when input is null', function (): void {
    expect(TokenRedactor::redact(null))->toBeNull();
});

test('redact returns the input unchanged when nothing matches', function (): void {
    $input = 'plain log line with no secrets';

    expect(TokenRedactor::redact($input))->toBe($input);
});
