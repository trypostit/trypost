<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Models\SocialAccount;
use App\Support\Social\DailyPostingLimit;

test('every platform has its default daily posting limit', function (Platform $platform, int $limit): void {
    $account = SocialAccount::factory()->make(['platform' => $platform]);

    expect(DailyPostingLimit::forChannel($account))->toBe($limit);
})->with([
    [Platform::Instagram, 50],
    [Platform::InstagramFacebook, 50],
    [Platform::Facebook, 35],
    [Platform::X, 50],
    [Platform::LinkedIn, 50],
    [Platform::LinkedInPage, 50],
    [Platform::Threads, 250],
    [Platform::TikTok, 15],
    [Platform::YouTube, 15],
    [Platform::Pinterest, 25],
    [Platform::Bluesky, 100],
    [Platform::Mastodon, 100],
    [Platform::GoogleBusiness, 50],
    [Platform::Telegram, 100],
    [Platform::Discord, 100],
]);

test('the default table covers every platform', function (): void {
    foreach (Platform::cases() as $platform) {
        expect(config("trypost.platforms.{$platform->value}"))->toHaveKey('daily_post_limit');
    }
});

test('only a verified X account gets the verified limit', function (SocialAccount $account, int $limit): void {
    expect(DailyPostingLimit::forChannel($account))->toBe($limit);
})->with([
    'a verified X account' => fn () => [SocialAccount::factory()->x()->make(['meta' => ['x_verified_type' => 'blue']]), 100],
    'an X business account' => fn () => [SocialAccount::factory()->x()->make(['meta' => ['x_verified_type' => 'business']]), 100],
    'an X government account' => fn () => [SocialAccount::factory()->x()->make(['meta' => ['x_verified_type' => 'government']]), 100],
    'an X account without a badge' => fn () => [SocialAccount::factory()->x()->make(['meta' => ['x_verified_type' => 'none']]), 50],
    'a plain X account' => fn () => [SocialAccount::factory()->x()->make(), 50],
    'an Instagram account with a verified badge in its meta' => fn () => [SocialAccount::factory()->instagram()->make(['meta' => ['x_verified_type' => 'blue']]), 50],
]);

test('the limit follows config', function (): void {
    $account = SocialAccount::factory()->tiktok()->make();

    config(['trypost.platforms.tiktok.daily_post_limit' => 3]);
    expect(DailyPostingLimit::forChannel($account))->toBe(3);
});
