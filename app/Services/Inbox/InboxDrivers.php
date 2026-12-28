<?php

declare(strict_types=1);

namespace App\Services\Inbox;

use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxTab;
use App\Enums\SocialAccount\Platform;
use App\Models\SocialAccount;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\Drivers\BlueskyInboxDriver;
use App\Services\Inbox\Drivers\FacebookInboxDriver;
use App\Services\Inbox\Drivers\GoogleBusinessInboxDriver;
use App\Services\Inbox\Drivers\InstagramFacebookInboxDriver;
use App\Services\Inbox\Drivers\InstagramLoginInboxDriver;
use App\Services\Inbox\Drivers\MastodonInboxDriver;
use App\Services\Inbox\Drivers\ThreadsInboxDriver;
use App\Services\Inbox\Drivers\XInboxDriver;
use App\Services\Inbox\Drivers\YouTubeInboxDriver;

class InboxDrivers
{
    public function forPlatform(Platform $platform): ?InboxDriver
    {
        return match ($platform) {
            Platform::Bluesky => app(BlueskyInboxDriver::class),
            Platform::Instagram => app(InstagramLoginInboxDriver::class),
            Platform::InstagramFacebook => app(InstagramFacebookInboxDriver::class),
            Platform::Facebook => app(FacebookInboxDriver::class),
            Platform::Threads => app(ThreadsInboxDriver::class),
            Platform::YouTube => app(YouTubeInboxDriver::class),
            Platform::Mastodon => app(MastodonInboxDriver::class),
            Platform::GoogleBusiness => app(GoogleBusinessInboxDriver::class),
            Platform::X => app(XInboxDriver::class),
            Platform::LinkedIn, Platform::LinkedInPage, Platform::TikTok, Platform::Pinterest, Platform::Telegram, Platform::Discord => null,
        };
    }

    public function forAccount(SocialAccount $account): ?InboxDriver
    {
        return $this->forPlatform($account->platform);
    }

    /** @return list<ConversationKind> */
    public function supportedKinds(Platform $platform): array
    {
        $driver = $this->forPlatform($platform);

        if (blank($driver)) {
            return [];
        }

        return $driver->conversationKinds();
    }

    public function readsKind(Platform $platform, ConversationKind $kind): bool
    {
        $tab = InboxTab::forKind($kind);

        if (! config()->boolean("trypost.inbox.networks.{$platform->value}.{$tab->value}", false)) {
            return false;
        }

        return collect($this->supportedKinds($platform))->containsStrict($kind);
    }

    public function isEnabled(Platform $platform): bool
    {
        if (! collect(config()->array("trypost.inbox.networks.{$platform->value}", []))->containsStrict(true)) {
            return false;
        }

        return $this->supportsPlatform($platform);
    }

    public function hasNetworks(): bool
    {
        return filled($this->networks());
    }

    /** @return list<Platform> */
    public function networks(): array
    {
        return collect(Platform::cases())->filter(fn (Platform $platform): bool => $this->isEnabled($platform))->values()->all();
    }

    /** @return list<Platform> */
    public function networksReadingTab(InboxTab $tab): array
    {
        return collect($this->networks())->filter(fn (Platform $platform): bool => $this->readsTab($platform, $tab))->values()->all();
    }

    /** @return list<string> */
    public function networkValues(): array
    {
        return collect($this->networks())->map(fn (Platform $platform): string => $platform->value)->all();
    }

    /** @return list<string> */
    public function networkValuesFor(ConversationKind $kind): array
    {
        return collect($this->networks())
            ->filter(fn (Platform $platform): bool => $this->readsKind($platform, $kind))
            ->map(fn (Platform $platform): string => $platform->value)
            ->values()
            ->all();
    }

    /** @return list<ConversationKind> */
    public function enabledKinds(SocialAccount $account): array
    {
        if (! $account->isInboxEnabled()) {
            return [];
        }

        return collect($this->supportedKinds($account->platform))
            ->filter(fn (ConversationKind $kind): bool => $this->readsKind($account->platform, $kind) && $account->hasInboxAccessFor($kind))
            ->values()
            ->all();
    }

    public function supportsPlatform(Platform $platform): bool
    {
        return filled($this->forPlatform($platform));
    }

    private function readsTab(Platform $platform, InboxTab $tab): bool
    {
        return collect($tab->conversationKinds())->contains(fn (ConversationKind $kind): bool => $this->readsKind($platform, $kind));
    }
}
