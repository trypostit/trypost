<?php

declare(strict_types=1);

namespace App\Support\Inbox;

use App\Enums\Inbox\ConversationKind;
use App\Models\AnalyticsPublication;
use App\Models\SocialAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A network post the channel owns, known without asking the network: posted
 * or imported in TryPost, read by its analytics, or holding comments the
 * inbox stored for it.
 */
final class ChannelOwnPosts
{
    public static function owns(SocialAccount $account, string $remoteId): bool
    {
        return collect(self::sources($account, [$remoteId]))->contains(fn (Builder $source): bool => $source->exists());
    }

    /**
     * @param  list<string>  $remoteIds
     * @return Collection<int, string>
     */
    public static function among(SocialAccount $account, array $remoteIds): Collection
    {
        [$posts, $publications, $conversations] = self::sources($account, $remoteIds);

        return $posts->pluck('platform_post_id')
            ->concat($publications->pluck('remote_id'))
            ->concat($conversations->pluck('platform_conversation_id'))
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->values();
    }

    /**
     * @param  list<string>  $remoteIds
     * @return array{0: Builder, 1: Builder, 2: Builder}
     */
    private static function sources(SocialAccount $account, array $remoteIds): array
    {
        return [
            $account->posts()->whereIn('platform_post_id', $remoteIds)->getQuery(),
            AnalyticsPublication::query()->ofChannelPosts($account, $remoteIds),
            $account->inboxConversations()->where('kind', ConversationKind::Comment)->wherePlatformIds($remoteIds)->getQuery(),
        ];
    }
}
