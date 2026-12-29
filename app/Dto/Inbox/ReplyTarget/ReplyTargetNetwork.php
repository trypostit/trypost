<?php

declare(strict_types=1);

namespace App\Dto\Inbox\ReplyTarget;

enum ReplyTargetNetwork: string
{
    case Bluesky = 'bluesky';
    case Facebook = 'facebook';
    case Instagram = 'instagram';
    case Mastodon = 'mastodon';

    /**
     * A stored or queued reply target, as toArray() wrote it.
     *
     * @param  array<string, mixed>  $data
     */
    public static function targetFrom(array $data): ?ReplyTarget
    {
        $network = self::tryFrom((string) data_get($data, 'network'));

        if (! $network) {
            return null;
        }

        return match ($network) {
            self::Bluesky => BlueskyReplyTarget::fromArray($data),
            self::Facebook => FacebookReplyTarget::fromArray($data),
            self::Instagram => InstagramReplyTarget::fromArray($data),
            self::Mastodon => MastodonReplyTarget::fromArray($data),
        };
    }
}
