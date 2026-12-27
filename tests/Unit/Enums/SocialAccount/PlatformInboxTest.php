<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxTab;
use App\Enums\SocialAccount\Platform;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\InboxDrivers;
use App\Support\Analytics\YouTubeScopes;
use App\Support\ChannelPermissions;

test('every network is off while the inbox is disabled', function (Platform $platform) {
    expect($platform->isInboxEnabled())->toBeFalse()
        ->and(ChannelPermissions::inboxConnectScopes($platform))->toBe([])
        ->and(collect(ConversationKind::cases())->contains(fn (ConversationKind $kind): bool => $platform->isInboxKindEnabled($kind)))->toBeFalse();
})->with(Platform::cases());

test('every network with an inbox driver has one switch per tab its driver reads, and no other does', function () {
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

test('a tab switch turns on only the kinds of its tab', function () {
    enableInboxOnlyFor(Platform::Instagram, InboxTab::Comments);

    expect(Platform::Instagram->isInboxKindEnabled(ConversationKind::Comment))->toBeTrue()
        ->and(Platform::Instagram->isInboxKindEnabled(ConversationKind::Mention))->toBeFalse()
        ->and(Platform::Instagram->isInboxKindEnabled(ConversationKind::DirectMessage))->toBeFalse()
        ->and(ChannelPermissions::inboxConnectScopes(Platform::Instagram))->toBe(['instagram_business_manage_comments']);
});

test('google reviews follow the comments switch', function () {
    enableInboxOnlyFor(Platform::GoogleBusiness, InboxTab::Comments);

    expect(Platform::GoogleBusiness->isInboxKindEnabled(ConversationKind::Review))->toBeTrue();
});

test('the messages switch alone asks for the comment and message scopes, never the mention ones', function () {
    enableInboxOnlyFor(Platform::Threads, InboxTab::Comments);
    expect(ChannelPermissions::inboxConnectScopes(Platform::Threads))->not->toContain('threads_manage_mentions');

    enableInboxOnlyFor(Platform::Facebook, InboxTab::Messages);
    expect(ChannelPermissions::inboxConnectScopes(Platform::Facebook))->toBe(['pages_read_user_content', 'pages_manage_engagement', 'pages_manage_metadata', 'pages_messaging']);
});

test('a network is turned on by its own switch, alone', function (Platform $platform) {
    enableInboxOnlyFor($platform);

    expect(Platform::inboxNetworkValues())->toBe([$platform->value])
        ->and(Platform::hasInboxNetworks())->toBeTrue();
})->with([
    Platform::Bluesky, Platform::Facebook, Platform::GoogleBusiness, Platform::Instagram,
    Platform::InstagramFacebook, Platform::Mastodon, Platform::Threads, Platform::YouTube, Platform::X,
]);

test('with every switch off the inbox does not exist', function () {
    setInboxNetworksEnabled(false);

    expect(Platform::inboxNetworkValues())->toBe([])
        ->and(Platform::hasInboxNetworks())->toBeFalse();
});

test('the inbox switches turn on every network with an inbox driver', function () {
    setInboxNetworksEnabled(true);

    expect(Platform::inboxNetworkValues())->toBe(['x', 'youtube', 'facebook', 'instagram', 'instagram-facebook', 'threads', 'bluesky', 'mastodon', 'google_business']);
});

test('networks without an inbox never turn on', function (Platform $platform) {
    setInboxNetworksEnabled(true);

    expect($platform->isInboxEnabled())->toBeFalse()
        ->and(ChannelPermissions::inboxConnectScopes($platform))->toBe([]);
})->with([Platform::TikTok, Platform::LinkedIn, Platform::LinkedInPage, Platform::Pinterest, Platform::Telegram, Platform::Discord]);

test('a network without an inbox driver stays off', function () {
    setInboxNetworksEnabled(true);
    app()->instance(InboxDrivers::class, new class extends InboxDrivers
    {
        public function forPlatform(Platform $platform): ?InboxDriver
        {
            return $platform === Platform::Bluesky ? parent::forPlatform($platform) : null;
        }
    });

    expect(Platform::Threads->isInboxEnabled())->toBeFalse()
        ->and(Platform::Instagram->isInboxEnabled())->toBeFalse()
        ->and(Platform::inboxNetworkValues())->toBe(['bluesky']);
});

test('the inbox switch turns on mentions and direct messages on every network that reads them', function (Platform $platform, bool $mentions, bool $directMessages) {
    setInboxNetworksEnabled(true);

    expect($platform->isInboxKindEnabled(ConversationKind::Mention))->toBe($mentions)
        ->and($platform->isInboxKindEnabled(ConversationKind::DirectMessage))->toBe($directMessages);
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

test('connect asks for the comment, mention and message scopes together', function (Platform $platform, array $scopes) {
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

test('x asks for the message scopes only when messages are on', function () {
    enableInboxOnlyFor(Platform::X, InboxTab::Comments, InboxTab::Mentions);
    expect(ChannelPermissions::inboxConnectScopes(Platform::X))->toBe(['tweet.read', 'users.read']);

    enableInboxOnlyFor(Platform::X, InboxTab::Messages);
    expect(ChannelPermissions::inboxConnectScopes(Platform::X))->toBe(['tweet.read', 'users.read', 'dm.read', 'dm.write']);
});

test('x connect leaves the message scopes to the inbox messages switch', function () {
    expect(data_get(configWith('trypost', ['X_SCOPES' => '']), 'platforms.x.scopes'))->not->toContain('dm.read')->not->toContain('dm.write');
});

test('the x inbox is polled every five minutes unless the env says otherwise', function (string $env, string $key) {
    expect(config("trypost.{$key}"))->toBe(5)
        ->and(data_get(configWith('trypost', [$env => '12']), $key))->toBe(12);
})->with([
    'comments and mentions' => ['INBOX_X_POLL_MINUTES', 'inbox.poll_minutes.x'],
    'direct messages' => ['INBOX_X_MESSAGES_POLL_MINUTES', 'inbox.poll_minutes.messages.x'],
]);
