<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Services\Inbox\Drivers\BlueskyInboxDriver;
use App\Services\Inbox\InboxDrivers;

test('bluesky has a driver and tiktok does not', function () {
    $drivers = app(InboxDrivers::class);

    expect($drivers->forPlatform(Platform::Bluesky))->toBeInstanceOf(BlueskyInboxDriver::class)
        ->and($drivers->supportsPlatform(Platform::Bluesky))->toBeTrue()
        ->and($drivers->supportsPlatform(Platform::TikTok))->toBeFalse()
        ->and($drivers->forPlatform(Platform::TikTok))->toBeNull();
});
