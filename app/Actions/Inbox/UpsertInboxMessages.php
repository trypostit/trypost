<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\UpsertedInboxMessage;
use App\Enums\Inbox\ConversationKind;
use App\Events\InboxUpdated;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * The one way network reads (polls and webhooks) reach the inbox. A comment
 * always belongs to a post in TryPost: one whose post is not there yet is pending
 * (StorePendingInboxMessages) until its post is imported. Mentions, reviews and
 * direct messages have no post and are stored at once.
 */
class UpsertInboxMessages
{
    /**
     * A message read without its id (or its subject's) cannot be told apart
     * from another one, so it is skipped instead of merged into it.
     *
     * @param  list<IncomingMessage>  $messages
     */
    public static function execute(SocialAccount $account, array $messages): void
    {
        InboxUpdated::dispatchForConversations(self::upsert($account, $messages));
    }

    /**
     * Stores the messages without broadcasting and returns the conversations
     * they changed, for a caller that broadcasts once its own state is saved.
     *
     * @param  list<IncomingMessage>  $messages
     * @return Collection<int, string>
     */
    public static function upsert(SocialAccount $account, array $messages): Collection
    {
        $isPostStoredBySubject = [];

        [$pending, $ready] = collect($messages)
            ->filter(fn (IncomingMessage $message): bool => filled($message->platformMessageId) && filled($message->subject->platformId))
            ->partition(function (IncomingMessage $message) use ($account, &$isPostStoredBySubject): bool {
                return self::isPendingItsPost($account, $message, $isPostStoredBySubject);
            });

        if ($pending->isNotEmpty()) {
            StorePendingInboxMessages::execute($account, $pending->values()->all());
        }

        $upserted = collect();

        try {
            $ready
                ->sortBy(fn (IncomingMessage $message): int => $message->platformCreatedAt->getTimestamp())
                ->each(fn (IncomingMessage $message) => $upserted->push(UpsertInboxMessage::upsert($account, $message)));
        } finally {
            UpsertInboxMessage::recount($upserted->flatMap(fn (UpsertedInboxMessage $stored): array => $stored->touchedConversationIds()));
        }

        return $upserted
            ->filter(fn (UpsertedInboxMessage $stored): bool => $stored->changedAnything())
            ->flatMap(fn (UpsertedInboxMessage $stored): array => $stored->touchedConversationIds())
            ->unique()
            ->values();
    }

    /**
     * @param  array<string, bool>  $isPostStoredBySubject  whether each subject's post is stored, read once per subject
     */
    private static function isPendingItsPost(SocialAccount $account, IncomingMessage $message, array &$isPostStoredBySubject): bool
    {
        if ($message->kind !== ConversationKind::Comment) {
            return false;
        }

        $subjectId = $message->subject->platformId;

        if (! Arr::exists($isPostStoredBySubject, $subjectId)) {
            $isPostStoredBySubject[$subjectId] = self::postIsStored($account, $message);
        }

        if ($isPostStoredBySubject[$subjectId]) {
            return false;
        }

        return ! self::parentHasPost($account, $message);
    }

    private static function postIsStored(SocialAccount $account, IncomingMessage $message): bool
    {
        $linked = $account->inboxConversations()
            ->storedWithSubject(ConversationKind::Comment)
            ->wherePlatformId($message->subject->platformId)
            ->exists();

        if ($linked) {
            return true;
        }

        return filled(LinkInboxConversationPost::forSubject($account, $message));
    }

    private static function parentHasPost(SocialAccount $account, IncomingMessage $message): bool
    {
        if (blank($message->platformParentId)) {
            return false;
        }

        return InboxMessage::query()
            ->where('social_account_id', $account->id)
            ->wherePlatformId($message->platformParentId)
            ->whereHas('conversation', fn (Builder $conversation) => $conversation->whereNotNull('post_id'))
            ->exists();
    }
}
