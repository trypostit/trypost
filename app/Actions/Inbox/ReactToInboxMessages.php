<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Dto\Inbox\InboxReaction;
use App\Events\InboxUpdated;
use App\Models\InboxMessage;
use App\Models\SocialAccount;

class ReactToInboxMessages
{
    /**
     * Records each person's reaction on the stored message it is about
     * (`reactions`), one per person: a new reaction replaces theirs and
     * an unreact removes it. A reaction to a message that is not stored is
     * dropped.
     *
     * @param  list<InboxReaction>  $reactions
     */
    public static function execute(SocialAccount $account, array $reactions): void
    {
        foreach ($reactions as $reaction) {
            $message = InboxMessage::query()
                ->where('social_account_id', $account->id)
                ->wherePlatformId($reaction->platformMessageId)
                ->first();

            if (! $message) {
                continue;
            }

            $messageReactions = collect((array) $message->reactions)
                ->reject(fn (mixed $stored): bool => (string) data_get($stored, 'user_id') === $reaction->userId);

            if (filled($reaction->emoji)) {
                $messageReactions->push(['emoji' => $reaction->emoji, 'user_id' => $reaction->userId]);
            }

            $message->forceFill(['reactions' => $messageReactions->isEmpty() ? null : $messageReactions->values()->all()]);

            if ($message->isDirty('reactions')) {
                $message->save();
                InboxUpdated::dispatch($message->conversation);
            }
        }
    }
}
