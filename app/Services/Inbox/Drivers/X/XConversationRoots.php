<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers\X;

use App\Models\SocialAccount;
use App\Support\Inbox\ChannelOwnPosts;
use App\Support\Inbox\PlatformIdHash;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

class XConversationRoots
{
    private const int REMEMBER_DAYS = 30;

    /**
     * @param  list<string>  $conversationIds
     * @return array<string, bool>
     */
    public function known(SocialAccount $account, array $conversationIds): array
    {
        $ids = collect($conversationIds)->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $channelRoots = ChannelOwnPosts::among($account, $ids->all())->mapWithKeys(fn (string $id): array => [$id => true])->all();

        return $ids
            ->reject(fn (string $id): bool => Arr::exists($channelRoots, $id))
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
        $hash = PlatformIdHash::hash($conversationId);

        return "inbox:x:root:{$account->id}:{$hash}";
    }
}
