<?php

declare(strict_types=1);

use App\Services\Social\Telegram\TelegramApi;

beforeEach(function (): void {
    config([
        'trypost.platforms.telegram.bot_token' => 'TESTTOKEN',
        'trypost.platforms.telegram.api' => 'https://api.telegram.org',
    ]);
});

it('builds a method endpoint from the token and host', function (): void {
    expect(TelegramApi::endpoint('sendMessage'))
        ->toBe('https://api.telegram.org/botTESTTOKEN/sendMessage');
});

it('builds a file download url', function (): void {
    expect(TelegramApi::fileUrl('photos/file_1.jpg'))
        ->toBe('https://api.telegram.org/file/botTESTTOKEN/photos/file_1.jpg');
});

it('builds the endpoint from a host configured with a trailing slash', function (): void {
    config(['trypost.platforms.telegram.api' => data_get(configWith('trypost', ['TELEGRAM_API' => 'https://api.telegram.org/']), 'platforms.telegram.api')]);

    expect(TelegramApi::endpoint('getChat'))
        ->toBe('https://api.telegram.org/botTESTTOKEN/getChat');
});

it('links to the bot from the deep link host and the bot username', function (): void {
    config(['trypost.platforms.telegram.bot_username' => 'TryPostBot']);

    expect(TelegramApi::botUrl())->toBe(config('trypost.platforms.telegram.deep_link').'/TryPostBot');
});

it('has no bot link while no bot username is configured', function (): void {
    config(['trypost.platforms.telegram.bot_username' => null]);

    expect(TelegramApi::botUrl())->toBeNull();
});
