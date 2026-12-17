<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Models\SocialAccount;

test('every platform has its default daily post limit', function (Platform $platform, int $limit) {
    $account = SocialAccount::factory()->make(['platform' => $platform]);

    expect($account->dailyPostLimit())->toBe($limit);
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

test('the default table covers every platform', function () {
    foreach (Platform::cases() as $platform) {
        expect(config("trypost.platforms.{$platform->value}"))->toHaveKey('daily_post_limit');
    }
});

test('a verified X account gets the verified limit', function () {
    $verified = SocialAccount::factory()->x()->make(['meta' => ['x_verified_type' => 'blue']]);
    $plain = SocialAccount::factory()->x()->make();

    expect($verified->dailyPostLimit())->toBe(100)
        ->and($plain->dailyPostLimit())->toBe(50);
});

test('the limit follows config, and null turns it off', function () {
    $account = SocialAccount::factory()->tiktok()->make();

    config(['trypost.platforms.tiktok.daily_post_limit' => 3]);
    expect($account->dailyPostLimit())->toBe(3);

    config(['trypost.platforms.tiktok.daily_post_limit' => null]);
    expect($account->dailyPostLimit())->toBeNull();
});

test('only Facebook has a reel limit', function () {
    expect(SocialAccount::factory()->facebook()->make()->dailyReelLimit())->toBe(30)
        ->and(SocialAccount::factory()->instagram()->make()->dailyReelLimit())->toBeNull();
});
