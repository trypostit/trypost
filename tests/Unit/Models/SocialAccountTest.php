<?php

declare(strict_types=1);

use App\Models\SocialAccount;

test('a channel server is read from the account, else from the config when it is missing or null', function (string $factoryState, string $metaKey, string $attribute, string $configKey): void {
    $account = SocialAccount::factory()->{$factoryState}()->make();

    $account->meta = [...$account->meta, $metaKey => 'https://server.example.test'];
    expect($account->{$attribute})->toBe('https://server.example.test');

    $account->meta = collect($account->meta)->except($metaKey)->all();
    expect($account->{$attribute})->toBe(config($configKey));

    $account->meta = [...$account->meta, $metaKey => null];
    expect($account->{$attribute})->toBe(config($configKey));
})->with([
    'bluesky' => ['bluesky', 'service', 'bluesky_service', 'trypost.platforms.bluesky.default_service'],
    'mastodon' => ['mastodon', 'instance', 'mastodon_instance', 'trypost.platforms.mastodon.default_instance'],
]);

test('a channel is the author of a message only when the author id is its own', function (string $authorId, bool $isAuthor): void {
    $account = SocialAccount::factory()->make(['platform_user_id' => '12345']);

    expect($account->isAuthor($authorId))->toBe($isAuthor);
})->with([
    'its own id' => ['12345', true],
    'someone else' => ['67890', false],
    'no author' => ['', false],
]);
