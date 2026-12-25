<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxTab;
use App\Enums\SocialAccount\Platform;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\InboxDrivers;

test('every network is off while the inbox is off', function (Platform $platform) {
    expect($platform->inboxEnabled())->toBeFalse()
        ->and($platform->inboxConnectScopes())->toBe([])
        ->and(collect(ConversationKind::cases())->contains(fn (ConversationKind $kind): bool => $platform->inboxKindEnabled($kind)))->toBeFalse();
})->with(Platform::cases());

test('every network with an inbox driver has one switch per tab its driver reads, and no other does', function () {
    $expected = collect(Platform::cases())
        ->filter(fn (Platform $platform): bool => app(InboxDrivers::class)->supports($platform))
        ->mapWithKeys(fn (Platform $platform): array => [$platform->value => collect(app(InboxDrivers::class)->for($platform)->kinds())
            ->map(fn (ConversationKind $kind): string => InboxTab::forKind($kind)->value)
            ->unique()
            ->sort()
            ->values()
            ->all()])
        ->sortKeys()
        ->all();

    $configured = collect(config()->array('trypost.inbox.networks'))
        ->filter(fn (array $tabs, string $network): bool => app(InboxDrivers::class)->supports(Platform::from($network)))
        ->map(fn (array $tabs): array => collect(array_keys($tabs))->sort()->values()->all())
        ->sortKeys()
        ->all();

    expect($configured)->toBe($expected);
});

test('a tab switch turns on only the kinds of its tab', function () {
    switchInboxOnlyOn(Platform::Instagram, InboxTab::Comments);

    expect(Platform::Instagram->inboxKindEnabled(ConversationKind::Comment))->toBeTrue()
        ->and(Platform::Instagram->inboxKindEnabled(ConversationKind::Mention))->toBeFalse()
        ->and(Platform::Instagram->inboxKindEnabled(ConversationKind::DirectMessage))->toBeFalse()
        ->and(Platform::Instagram->inboxConnectScopes())->toBe(['instagram_business_manage_comments']);
});

test('google reviews follow the comments switch', function () {
    switchInboxOnlyOn(Platform::GoogleBusiness, InboxTab::Comments);

    expect(Platform::GoogleBusiness->inboxKindEnabled(ConversationKind::Review))->toBeTrue();
});

test('the messages switch alone asks for the comment and message scopes, never the mention ones', function () {
    switchInboxOnlyOn(Platform::Threads, InboxTab::Comments);
    expect(Platform::Threads->inboxConnectScopes())->not->toContain('threads_manage_mentions');

    switchInboxOnlyOn(Platform::Facebook, InboxTab::Messages);
    expect(Platform::Facebook->inboxConnectScopes())->toBe(['pages_read_user_content', 'pages_manage_engagement', 'pages_manage_metadata', 'pages_messaging']);
});

test('a network is turned on by its own switch, alone', function (Platform $platform) {
    switchInboxOnlyOn($platform);

    expect(Platform::inboxValues())->toBe([$platform->value])
        ->and(Platform::inboxModuleEnabled())->toBeTrue();
})->with([
    Platform::Bluesky, Platform::Facebook, Platform::GoogleBusiness, Platform::Instagram,
    Platform::InstagramFacebook, Platform::Mastodon, Platform::Threads, Platform::YouTube,
]);

test('with every switch off the inbox does not exist', function () {
    switchInbox(false);

    expect(Platform::inboxValues())->toBe([])
        ->and(Platform::inboxModuleEnabled())->toBeFalse();
});

test('the inbox switches turn on every network with an inbox driver', function () {
    switchInbox(true);

    expect(Platform::inboxValues())->toBe(['youtube', 'facebook', 'instagram', 'instagram-facebook', 'threads', 'bluesky', 'mastodon', 'google_business']);
});

test('networks without an inbox never turn on', function (Platform $platform) {
    switchInbox(true);

    expect($platform->inboxEnabled())->toBeFalse()
        ->and($platform->inboxConnectScopes())->toBe([]);
})->with([Platform::X, Platform::TikTok, Platform::LinkedIn, Platform::LinkedInPage, Platform::Pinterest, Platform::Telegram, Platform::Discord]);

test('a network without an inbox driver stays off', function () {
    switchInbox(true);
    app()->instance(InboxDrivers::class, new class extends InboxDrivers
    {
        public function for(Platform $platform): ?InboxDriver
        {
            return $platform === Platform::Bluesky ? parent::for($platform) : null;
        }
    });

    expect(Platform::Threads->inboxEnabled())->toBeFalse()
        ->and(Platform::Instagram->inboxEnabled())->toBeFalse()
        ->and(Platform::inboxValues())->toBe(['bluesky']);
});

test('the inbox switch turns on mentions and direct messages on every network that reads them', function (Platform $platform, bool $mentions, bool $directMessages) {
    switchInbox(true);

    expect($platform->inboxKindEnabled(ConversationKind::Mention))->toBe($mentions)
        ->and($platform->inboxKindEnabled(ConversationKind::DirectMessage))->toBe($directMessages);
})->with([
    'instagram' => [Platform::Instagram, true, true],
    'instagram via facebook' => [Platform::InstagramFacebook, true, true],
    'facebook' => [Platform::Facebook, true, true],
    'threads' => [Platform::Threads, true, false],
    'bluesky' => [Platform::Bluesky, true, true],
    'mastodon' => [Platform::Mastodon, true, true],
    'youtube' => [Platform::YouTube, false, false],
    'google business' => [Platform::GoogleBusiness, false, false],
]);

test('connect asks for the comment, mention and message scopes together', function (Platform $platform, array $scopes) {
    switchInbox(true);

    expect($platform->inboxConnectScopes())->toBe($scopes);
})->with([
    'instagram' => [Platform::Instagram, ['instagram_business_manage_comments', 'instagram_business_manage_messages']],
    'instagram via facebook' => [Platform::InstagramFacebook, ['instagram_manage_comments', 'pages_manage_metadata', 'pages_read_engagement', 'instagram_manage_messages']],
    'facebook' => [Platform::Facebook, ['pages_read_user_content', 'pages_manage_engagement', 'pages_manage_metadata', 'pages_messaging']],
    'threads' => [Platform::Threads, ['threads_read_replies', 'threads_manage_replies', 'threads_manage_mentions', 'threads_delete']],
    'mastodon' => [Platform::Mastodon, ['read:notifications', 'read:statuses']],
    'youtube' => [Platform::YouTube, ['https://www.googleapis.com/auth/youtube.force-ssl']],
    'google business' => [Platform::GoogleBusiness, ['https://www.googleapis.com/auth/business.manage']],
    'bluesky' => [Platform::Bluesky, []],
]);

test('x asks for the message scopes only when messages are on', function () {
    $driver = Mockery::mock(InboxDriver::class);
    $driver->shouldReceive('kinds')->andReturn([ConversationKind::Comment, ConversationKind::Mention, ConversationKind::DirectMessage]);
    app()->instance(InboxDrivers::class, new class($driver) extends InboxDrivers
    {
        public function __construct(private InboxDriver $driver) {}

        public function for(Platform $platform): ?InboxDriver
        {
            return $platform === Platform::X ? $this->driver : null;
        }
    });

    switchInboxOnlyOn(Platform::X, InboxTab::Comments, InboxTab::Mentions);
    expect(Platform::X->inboxConnectScopes())->toBe(['tweet.read', 'users.read']);

    switchInboxOnlyOn(Platform::X, InboxTab::Messages);
    expect(Platform::X->inboxConnectScopes())->toBe(['tweet.read', 'users.read', 'dm.read', 'dm.write']);
});

test('x connect asks for the message scopes by default', function () {
    expect(data_get(configWith('trypost', ['X_SCOPES' => '']), 'platforms.x.scopes'))->toContain('dm.read', 'dm.write');
});

test('the x inbox is polled every five minutes unless the env says otherwise', function (string $env, string $key) {
    expect(config("trypost.{$key}"))->toBe(5)
        ->and(data_get(configWith('trypost', [$env => '12']), $key))->toBe(12);
})->with([
    'comments and mentions' => ['INBOX_X_POLL_MINUTES', 'inbox.poll_minutes.x'],
    'direct messages' => ['INBOX_X_DM_POLL_MINUTES', 'inbox.poll_minutes.direct_message.x'],
]);
