<?php

declare(strict_types=1);

namespace App\Services\Inbox;

use App\Enums\Inbox\ConversationKind;
use App\Enums\SocialAccount\Platform;
use App\Models\SocialAccount;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\Drivers\BlueskyInboxDriver;
use App\Services\Inbox\Drivers\FacebookInboxDriver;
use App\Services\Inbox\Drivers\GoogleBusinessInboxDriver;
use App\Services\Inbox\Drivers\InstagramInboxDriver;
use App\Services\Inbox\Drivers\MastodonInboxDriver;
use App\Services\Inbox\Drivers\ThreadsInboxDriver;
use App\Services\Inbox\Drivers\XInboxDriver;
use App\Services\Inbox\Drivers\YouTubeInboxDriver;

class InboxDrivers
{
    public function for(Platform $platform): ?InboxDriver
    {
        return match ($platform) {
            Platform::Bluesky => app(BlueskyInboxDriver::class),
            Platform::Instagram, Platform::InstagramFacebook => app(InstagramInboxDriver::class),
            Platform::Facebook => app(FacebookInboxDriver::class),
            Platform::Threads => app(ThreadsInboxDriver::class),
            Platform::YouTube => app(YouTubeInboxDriver::class),
            Platform::Mastodon => app(MastodonInboxDriver::class),
            Platform::GoogleBusiness => app(GoogleBusinessInboxDriver::class),
            Platform::X => app(XInboxDriver::class),
            Platform::LinkedIn, Platform::LinkedInPage, Platform::TikTok, Platform::Pinterest, Platform::Telegram, Platform::Discord => null,
        };
    }

    public function forAccount(?SocialAccount $account): ?InboxDriver
    {
        if (blank($account)) {
            return null;
        }

        return $this->for($account->platform);
    }

    /** @return list<ConversationKind> */
    public function kindsOf(Platform $platform): array
    {
        $driver = $this->for($platform);

        if (blank($driver)) {
            return [];
        }

        return $driver->kinds();
    }

    public function reads(Platform $platform, ConversationKind $kind): bool
    {
        return collect($this->kindsOf($platform))->containsStrict($kind);
    }

    /** @return list<ConversationKind> */
    public function kindsFor(SocialAccount $account): array
    {
        if (! $account->isInboxEnabled()) {
            return [];
        }

        return collect($this->kindsOf($account->platform))
            ->filter(fn (ConversationKind $kind): bool => $account->platform->inboxKindEnabled($kind) && $account->hasInboxAccessFor($kind))
            ->values()
            ->all();
    }

    public function supports(Platform $platform): bool
    {
        return filled($this->for($platform));
    }
}
