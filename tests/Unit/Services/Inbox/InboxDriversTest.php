<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Enums\SocialAccount\Platform;
use App\Services\Inbox\Contracts\DirectMessageDriver;
use App\Services\Inbox\Contracts\PaysPerRequest;
use App\Services\Inbox\Contracts\SendsDirectMessages;
use App\Services\Inbox\Contracts\SendsReplies;
use App\Services\Inbox\Drivers\BlueskyInboxDriver;
use App\Services\Inbox\InboxDrivers;

test('bluesky has a driver and tiktok does not', function (): void {
    $drivers = app(InboxDrivers::class);

    expect($drivers->forPlatform(Platform::Bluesky))->toBeInstanceOf(BlueskyInboxDriver::class)
        ->and($drivers->supportsPlatform(Platform::Bluesky))->toBeTrue()
        ->and($drivers->supportsPlatform(Platform::TikTok))->toBeFalse()
        ->and($drivers->forPlatform(Platform::TikTok))->toBeNull();
});

test('every inbox driver sends its replies and direct messages either free or paid, never both', function (Platform $platform): void {
    $driver = app(InboxDrivers::class)->forPlatform($platform);
    $readsDirectMessages = collect($driver->conversationKinds())->containsStrict(ConversationKind::DirectMessage);

    if ($driver instanceof PaysPerRequest) {
        expect($driver)->not->toBeInstanceOf(SendsReplies::class)
            ->and($driver)->not->toBeInstanceOf(SendsDirectMessages::class)
            ->and($driver instanceof DirectMessageDriver)->toBe($readsDirectMessages);

        return;
    }

    expect($driver)->toBeInstanceOf(SendsReplies::class)
        ->and($driver instanceof SendsDirectMessages)->toBe($readsDirectMessages);
})->with(fn (): array => collect(Platform::cases())->filter(fn (Platform $platform): bool => app(InboxDrivers::class)->supportsPlatform($platform))->values()->all());
