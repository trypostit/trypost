<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Dto\Inbox\InboxReaction;
use App\Events\InboxUpdated;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReactToInboxMessages
{
    /**
     * Records each person's reaction on the stored message it is about
     * (`reactions`), one per person: a new reaction replaces theirs and
     * an unreact removes it. A reaction to a message that is not stored is
     * dropped. Meta keeps no delivery order, so the time of each person's
     * latest event stays in `reaction_times`, an unreact included, and an
     * older event never undoes a newer one.
     *
     * @param  list<InboxReaction>  $reactions
     */
    public static function execute(SocialAccount $account, array $reactions): void
    {
        foreach ($reactions as $reaction) {
            $message = DB::transaction(fn (): ?InboxMessage => self::react($account, $reaction));

            if (filled($message)) {
                InboxUpdated::dispatch($message->conversation);
            }
        }
    }

    private static function react(SocialAccount $account, InboxReaction $reaction): ?InboxMessage
    {
        $id = InboxMessage::query()
            ->where('social_account_id', $account->id)
            ->wherePlatformId($reaction->platformMessageId)
            ->value('id');

        if (blank($id)) {
            return null;
        }

        $message = InboxMessage::query()->whereKey($id)->lockForUpdate()->first();

        if (blank($message) || self::isStale($message, $reaction)) {
            return null;
        }

        $messageReactions = collect((array) $message->reactions)
            ->reject(fn (mixed $stored): bool => (string) data_get($stored, 'user_id') === $reaction->userId);

        if (filled($reaction->emoji)) {
            $messageReactions->push(['emoji' => $reaction->emoji, 'user_id' => $reaction->userId]);
        }

        $message->forceFill(['reactions' => self::storedReactions($messageReactions)]);
        $changed = $message->isDirty('reactions');

        if (filled($reaction->observedAt)) {
            $message->forceFill(['reaction_times' => collect((array) $message->reaction_times)->put($reaction->userId, $reaction->observedAt->getTimestampMs())->all()]);
        }

        $message->save();

        if (! $changed) {
            return null;
        }

        return $message;
    }

    /**
     * @param  Collection<int, array{emoji: string, user_id: string}>  $reactions
     * @return list<array{emoji: string, user_id: string}>|null
     */
    private static function storedReactions(Collection $reactions): ?array
    {
        if ($reactions->isEmpty()) {
            return null;
        }

        return $reactions->values()->all();
    }

    private static function isStale(InboxMessage $message, InboxReaction $reaction): bool
    {
        $storedAt = collect((array) $message->reaction_times)->get($reaction->userId);

        if (blank($storedAt) || blank($reaction->observedAt)) {
            return false;
        }

        return $reaction->observedAt->getTimestampMs() < (int) $storedAt;
    }
}
