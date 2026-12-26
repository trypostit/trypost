<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxTab;
use App\Enums\SocialAccount\Platform;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\InboxDrivers;
use App\Support\Analytics\YouTubeScopes;
use App\Support\ChannelPermissions;

test('every network is off while the inbox is disabled', function (Platform $platform): void {
    expect(app(InboxDrivers::class)->isEnabled($platform))->toBeFalse()
        ->and(ChannelPermissions::inboxConnectScopes($platform))->toBe([])
        ->and(collect(ConversationKind::cases())->contains(fn (ConversationKind $kind): bool => app(InboxDrivers::class)->readsKind($platform, $kind)))->toBeFalse();
})->with(Platform::cases());

test('every network with an inbox driver has one switch per tab its driver reads, and no other does', function (): void {
    $expected = collect(Platform::cases())
        ->filter(fn (Platform $platform): bool => app(InboxDrivers::class)->supportsPlatform($platform))
        ->mapWithKeys(fn (Platform $platform): array => [$platform->value => collect(app(InboxDrivers::class)->forPlatform($platform)->conversationKinds())
            ->map(fn (ConversationKind $kind): string => InboxTab::forKind($kind)->value)
            ->unique()
            ->sort()
            ->values()
            ->all()])
        ->sortKeys()
        ->all();

    $configured = collect(config()->array('trypost.inbox.networks'))
        ->map(fn (array $tabs): array => collect(array_keys($tabs))->sort()->values()->all())
        ->sortKeys()
        ->all();

    expect($configured)->toBe($expected);
});

test('a tab switch turns on only the kinds of its tab', function (): void {
    enableInboxOnlyFor(Platform::Instagram, InboxTab::Comments);

    expect(app(InboxDrivers::class)->readsKind(Platform::Instagram, ConversationKind::Comment))->toBeTrue()
        ->and(app(InboxDrivers::class)->readsKind(Platform::Instagram, ConversationKind::Mention))->toBeFalse()
        ->and(app(InboxDrivers::class)->readsKind(Platform::Instagram, ConversationKind::DirectMessage))->toBeFalse()
        ->and(ChannelPermissions::inboxConnectScopes(Platform::Instagram))->toBe(['instagram_business_manage_comments']);
});

test('google reviews follow the comments switch', function (): void {
    enableInboxOnlyFor(Platform::GoogleBusiness, InboxTab::Comments);

    expect(app(InboxDrivers::class)->readsKind(Platform::GoogleBusiness, ConversationKind::Review))->toBeTrue();
});

test('the messages switch alone asks for the comment and message scopes, never the mention ones', function (): void {
    enableInboxOnlyFor(Platform::Threads, InboxTab::Comments);
    expect(ChannelPermissions::inboxConnectScopes(Platform::Threads))->not->toContain('threads_manage_mentions');

    enableInboxOnlyFor(Platform::Facebook, InboxTab::Messages);
    expect(ChannelPermissions::inboxConnectScopes(Platform::Facebook))->toBe(['pages_read_user_content', 'pages_manage_engagement', 'pages_manage_metadata', 'pages_messaging']);
});

test('a network is turned on by its own switch, alone', function (Platform $platform): void {
    enableInboxOnlyFor($platform);

    expect(app(InboxDrivers::class)->networkValues())->toBe([$platform->value])
        ->and(app(InboxDrivers::class)->hasNetworks())->toBeTrue();
})->with([
    Platform::Bluesky, Platform::Facebook, Platform::GoogleBusiness, Platform::Instagram,
    Platform::InstagramFacebook, Platform::Mastodon, Platform::Threads, Platform::YouTube, Platform::X,
]);

test('with every switch off the inbox does not exist', function (): void {
    setInboxNetworksEnabled(false);

    expect(app(InboxDrivers::class)->networkValues())->toBe([])
        ->and(app(InboxDrivers::class)->hasNetworks())->toBeFalse();
});

test('the inbox switches turn on every network with an inbox driver', function (): void {
    setInboxNetworksEnabled(true);

    expect(app(InboxDrivers::class)->networkValues())->toBe(['x', 'youtube', 'facebook', 'instagram', 'instagram-facebook', 'threads', 'bluesky', 'mastodon', 'google_business']);
});

test('networks without an inbox never turn on', function (Platform $platform): void {
    setInboxNetworksEnabled(true);

    expect(app(InboxDrivers::class)->isEnabled($platform))->toBeFalse()
        ->and(ChannelPermissions::inboxConnectScopes($platform))->toBe([]);
})->with([Platform::TikTok, Platform::LinkedIn, Platform::LinkedInPage, Platform::Pinterest, Platform::Telegram, Platform::Discord]);

test('a network without an inbox driver stays off', function (): void {
    setInboxNetworksEnabled(true);
    app()->instance(InboxDrivers::class, new class extends InboxDrivers
    {
        public function forPlatform(Platform $platform): ?InboxDriver
        {
            return $platform === Platform::Bluesky ? parent::forPlatform($platform) : null;
        }
    });

    expect(app(InboxDrivers::class)->isEnabled(Platform::Threads))->toBeFalse()
        ->and(app(InboxDrivers::class)->isEnabled(Platform::Instagram))->toBeFalse()
        ->and(app(InboxDrivers::class)->networkValues())->toBe(['bluesky']);
});

test('the inbox switch turns on mentions and direct messages on every network that reads them', function (Platform $platform, bool $mentions, bool $directMessages): void {
    setInboxNetworksEnabled(true);

    expect(app(InboxDrivers::class)->readsKind($platform, ConversationKind::Mention))->toBe($mentions)
        ->and(app(InboxDrivers::class)->readsKind($platform, ConversationKind::DirectMessage))->toBe($directMessages);
})->with([
    'instagram' => [Platform::Instagram, true, true],
    'instagram via facebook' => [Platform::InstagramFacebook, true, true],
    'facebook' => [Platform::Facebook, true, true],
    'threads' => [Platform::Threads, true, false],
    'bluesky' => [Platform::Bluesky, true, true],
    'mastodon' => [Platform::Mastodon, true, true],
    'youtube' => [Platform::YouTube, false, false],
    'google business' => [Platform::GoogleBusiness, false, false],
    'x' => [Platform::X, true, true],
]);

test('connect asks for the comment, mention and message scopes together', function (Platform $platform, array $scopes): void {
    setInboxNetworksEnabled(true);

    expect(ChannelPermissions::inboxConnectScopes($platform))->toBe($scopes);
})->with([
    'instagram' => [Platform::Instagram, ['instagram_business_manage_comments', 'instagram_business_manage_messages']],
    'instagram via facebook' => [Platform::InstagramFacebook, ['instagram_manage_comments', 'pages_manage_metadata', 'pages_read_engagement', 'instagram_manage_messages']],
    'facebook' => [Platform::Facebook, ['pages_read_user_content', 'pages_manage_engagement', 'pages_manage_metadata', 'pages_messaging']],
    'threads' => [Platform::Threads, ['threads_read_replies', 'threads_manage_replies', 'threads_manage_mentions', 'threads_delete']],
    'mastodon' => [Platform::Mastodon, ['read:notifications', 'read:statuses']],
    'youtube' => [Platform::YouTube, YouTubeScopes::COMMENTS],
    'google business' => [Platform::GoogleBusiness, ['https://www.googleapis.com/auth/business.manage']],
    'bluesky' => [Platform::Bluesky, []],
]);

test('x asks for the message scopes only when messages are on', function (): void {
    enableInboxOnlyFor(Platform::X, InboxTab::Comments, InboxTab::Mentions);
    expect(ChannelPermissions::inboxConnectScopes(Platform::X))->toBe(['tweet.read', 'users.read']);

    enableInboxOnlyFor(Platform::X, InboxTab::Messages);
    expect(ChannelPermissions::inboxConnectScopes(Platform::X))->toBe(['tweet.read', 'users.read', 'dm.read', 'dm.write']);
});

test('x connect leaves the message scopes to the inbox messages switch', function (): void {
    expect(data_get(configWith('trypost', ['X_SCOPES' => '']), 'platforms.x.scopes'))->not->toContain('dm.read')->not->toContain('dm.write');
});

test('the x inbox is polled every five minutes unless the env says otherwise', function (string $env, string $key): void {
    expect(config("trypost.{$key}"))->toBe(5)
        ->and(data_get(configWith('trypost', [$env => '12']), $key))->toBe(12);
})->with([
    'comments and mentions' => ['INBOX_X_POLL_MINUTES', 'inbox.poll_minutes.x'],
    'direct messages' => ['INBOX_X_MESSAGES_POLL_MINUTES', 'inbox.poll_minutes.messages.x'],
]);
