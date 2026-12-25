<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers\X;

use App\Enums\Inbox\ConversationKind;
use App\Models\AnalyticsPublication;
use App\Models\InboxConversation;
use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Cache;

/**
 * Whether an X conversation (the thread under its root post) starts with a
 * post of the channel: its stored posts, its publications, the comment
 * conversations already filed, and the roots read once before.
 */
class XConversationRoots
{
    private const int REMEMBER_DAYS = 30;

    /**
     * @param  list<string>  $conversationIds
     * @return array<string, bool> the ids whose root is known: true when it is the channel's
     */
    public function known(SocialAccount $account, array $conversationIds): array
    {
        $ids = collect($conversationIds)->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $channelRoots = Post::query()
            ->where('social_account_id', $account->id)
            ->whereIn('platform_post_id', $ids->all())
            ->pluck('platform_post_id')
            ->concat(AnalyticsPublication::query()
                ->where('social_account_id', $account->id)
                ->whereIn('remote_id', $ids->all())
                ->pluck('remote_id'))
            ->concat(InboxConversation::query()
                ->where('social_account_id', $account->id)
                ->where('kind', ConversationKind::Comment)
                ->whereIn('platform_conversation_hash', $ids->map(fn (string $id): string => InboxConversation::hashOf($id))->all())
                ->pluck('platform_conversation_id'))
            ->map(fn (mixed $id): string => (string) $id)
            ->flip()
            ->map(fn (): bool => true)
            ->all();

        return $ids
            ->reject(fn (string $id): bool => isset($channelRoots[$id]))
            ->mapWithKeys(fn (string $id): array => [$id => Cache::get($this->key($account, $id))])
            ->filter(fn (mixed $isChannelRoot): bool => is_bool($isChannelRoot))
            ->union($channelRoots)
            ->all();
    }

    public function remember(SocialAccount $account, string $conversationId, bool $isChannelRoot): void
    {
        Cache::put($this->key($account, $conversationId), $isChannelRoot, now()->addDays(self::REMEMBER_DAYS));
    }

    private function key(SocialAccount $account, string $conversationId): string
    {
        return "inbox:x:root:{$account->id}:".InboxConversation::hashOf($conversationId);
    }
}
