<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Actions\Media\DeleteOwnedMedia;
use App\Dto\Inbox\IncomingMedia;
use App\Dto\Inbox\IncomingMessage;
use App\Dto\Inbox\ReplyTarget\ReplyTarget;
use App\Dto\Inbox\UpsertedInboxMessage;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\ReviewReplyState;
use App\Events\InboxUpdated;
use App\Models\AnalyticsPublication;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Support\Inbox\HoldsInboxMedia;
use App\Support\Inbox\InboxMediaSlots;
use App\Support\Inbox\PlatformIdHash;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class UpsertInboxMessage
{
    private const array META_COLUMNS = ['reply_target', 'content', 'reactions', 'policy_violation', 'platform_reply_count', 'platform_updated_at'];

    private const array JSON_COLUMNS = ['media', 'reply_target', 'content', 'reactions', InboxMediaSlots::STORAGE];

    public static function execute(SocialAccount $account, IncomingMessage $incoming): InboxMessage
    {
        $upserted = self::upsert($account, $incoming);
        self::recount(collect($upserted->touchedConversationIds()));
        $upserted->message->conversation->refresh();

        InboxUpdated::dispatchForConversations(collect($upserted->touchedConversationIds()));

        return $upserted->message;
    }

    /**
     * A webhook and a poll may insert the same first message at once. On
     * MySQL the losing transaction cannot see the winner's row from its
     * snapshot, so the whole upsert runs again once, in a new transaction.
     * The caller recounts the conversations it touched (recount()), once per
     * batch rather than once per message.
     */
    public static function upsert(SocialAccount $account, IncomingMessage $incoming): UpsertedInboxMessage
    {
        try {
            $upserted = self::store($account, $incoming);
        } catch (UniqueConstraintViolationException) {
            $upserted = self::store($account, $incoming);
        }

        StoreInboxMedia::dispatchFor($upserted->message);

        return $upserted;
    }

    private static function store(SocialAccount $account, IncomingMessage $incoming): UpsertedInboxMessage
    {
        return DB::transaction(function () use ($account, $incoming): UpsertedInboxMessage {
            $identity = [
                'social_account_id' => $account->id,
                'platform_message_hash' => PlatformIdHash::hash($incoming->platformMessageId),
            ];
            $existing = self::lockedExisting($identity);
            $parent = self::parent($account, $incoming) ?? self::storedParent($existing);
            $conversation = $parent?->conversation ?? self::conversation($account, $incoming);
            $previousConversationId = $existing?->inbox_conversation_id;
            $isOwn = $incoming->direction === MessageDirection::Outbound || filled($existing?->sent_by_user_id);
            $removed = $incoming->removed || RemoveInboxMessages::wasRemoved($account, $incoming->platformMessageId);
            $values = InboxMediaSlots::fromNetwork([
                'inbox_conversation_id' => $conversation->id,
                'platform_message_id' => $incoming->platformMessageId,
                'platform_parent_id' => $incoming->platformParentId,
                'parent_id' => $parent?->id,
                'root_id' => $parent?->threadRootId(),
                'direction' => $incoming->direction,
                'author_platform_id' => $incoming->authorPlatformId,
                'author_name' => $incoming->authorName,
                'author_username' => $incoming->authorUsername,
                'author_avatar_url' => self::authorAvatarUrl($incoming, $isOwn),
                'body' => $incoming->body,
                'media' => IncomingMedia::listToArray($incoming->media),
                ...self::metaColumns($incoming),
                'platform_url' => $incoming->platformUrl,
                'platform_created_at' => $incoming->platformCreatedAt,
                'observed_at' => $incoming->observedAt ?? now(),
                'review_reply_state' => $incoming->reviewReplyState,
            ]);

            $message = $existing ?? InboxMessage::query()->createOrFirst($identity, $values);

            if (! $message->wasRecentlyCreated) {
                $known = self::keepingKnownValues($message, $incoming, $values);
                $released = InboxMediaSlots::releasedCopies($message, $known);
                $message->fill($known)->save();
                DeleteOwnedMedia::forRows($released, fn (Builder $query) => $query->whereMorphedTo('mediable', $message));
            }

            if ($removed && blank($message->removed_at)) {
                $message->forceFill(['removed_at' => now()])->save();
            } elseif (! $removed && filled($message->removed_at) && self::isReviewReply($incoming)) {
                $message->forceFill(['removed_at' => null])->save();
            }

            if (filled($incoming->hidden) && $incoming->hidden !== filled($message->hidden_at)) {
                $message->forceFill(['hidden_at' => self::hiddenAt($incoming->hidden)])->save();
            }

            $adoptedFromConversationIds = self::adoptOrphans($message);

            self::syncThreadAnswered($message, $conversation);

            $leftConversationIds = collect([$previousConversationId, ...$adoptedFromConversationIds])
                ->filter()
                ->reject(fn (string $id): bool => $id === $message->inbox_conversation_id)
                ->unique()
                ->values()
                ->all();

            return new UpsertedInboxMessage($message->setRelation('conversation', $conversation), $leftConversationIds);
        });
    }

    /**
     * Every count is worked out again from the stored messages under the
     * conversation's lock, so recounting after the writes keeps it right
     * whatever else wrote meanwhile; conversations lock in id order.
     *
     * @param  Collection<int, string>  $conversationIds
     */
    public static function recount(Collection $conversationIds): void
    {
        if ($conversationIds->isEmpty()) {
            return;
        }

        InboxConversation::query()
            ->whereIn('id', $conversationIds->unique()->values()->all())
            ->orderBy('id')
            ->get()
            ->each(fn (InboxConversation $conversation) => RecountInboxConversation::execute($conversation));
    }

    /**
     * Locked by its key once found, so two reads of one message never both
     * write from the same copies, without the gap lock a locked lookup of a
     * missing row takes on MySQL (two first inserts would deadlock).
     *
     * @param  array{social_account_id: string, platform_message_hash: string}  $identity
     */
    private static function lockedExisting(array $identity): ?InboxMessage
    {
        $id = InboxMessage::query()->where($identity)->value('id');

        if (blank($id)) {
            return null;
        }

        return InboxMessage::query()->whereKey($id)->lockForUpdate()->first();
    }

    /**
     * A later, partial delivery of a stored message (a webhook without the
     * author, the link or the real time) never blanks what is already known,
     * the first time stored stays, and a reply sent from the inbox stays outbound.
     * A review reply is the exception to the frozen time: Google keeps one
     * reply per review under the same id, so a replaced reply brings its new
     * time. The review reply state always comes from the latest read, so a
     * rejection replaces pending. A direct message keeps its media and content when a
     * later read carries none.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function keepingKnownValues(InboxMessage $message, IncomingMessage $incoming, array $values): array
    {
        if (! $message->exists) {
            return $values;
        }

        foreach (['body', 'platform_url', 'author_platform_id', 'author_name', 'author_username', 'author_avatar_path'] as $key) {
            if (blank(data_get($values, $key)) && filled($message->getAttribute($key))) {
                Arr::forget($values, $key);
            }
        }

        if (blank(data_get($values, 'platform_parent_id')) && filled($message->platform_parent_id)) {
            Arr::forget($values, ['platform_parent_id', 'platform_parent_hash']);
        }

        if (filled($message->platform_created_at) && ! self::isReviewReply($incoming)) {
            Arr::forget($values, 'platform_created_at');
        }

        if (filled($message->sent_by_user_id)) {
            Arr::forget($values, 'direction');
        }

        if (blank($incoming->observedAt)) {
            Arr::forget($values, 'observed_at');
        }

        if (self::isStale($message, $incoming)) {
            foreach (['body', 'media', ...self::META_COLUMNS, 'platform_url', 'author_platform_id', 'author_name', 'author_username', 'author_avatar_path', 'review_reply_state', 'observed_at'] as $key) {
                if (filled($message->getAttribute($key))) {
                    Arr::forget($values, $key);
                }
            }

            return self::withoutEquivalentJson($message, InboxMediaSlots::keepStored($message, $values), self::JSON_COLUMNS);
        }

        if ($incoming->kind === ConversationKind::DirectMessage) {
            $values['media'] = self::directMessageMedia((array) $message->media, (array) data_get($values, 'media', []));
            $values['content'] = self::directMessageContent((array) $message->content, (array) data_get($values, 'content', []));
            $values['reactions'] = self::directMessageReactions($message, $incoming, data_get($incoming->meta, 'reactions'));
        }

        return self::withoutEquivalentJson($message, InboxMediaSlots::keepStored($message, $values), self::JSON_COLUMNS);
    }

    /**
     * MySQL stores JSON objects with their keys reordered, so a value read
     * back equal to the stored one but in another key order is not a change:
     * it is dropped instead of saved again and broadcast.
     *
     * @param  array<string, mixed>  $values
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private static function withoutEquivalentJson(HoldsInboxMedia $model, array $values, array $keys): array
    {
        foreach ($keys as $key) {
            if (Arr::exists($values, $key) && self::sameJson($model->getAttribute($key), data_get($values, $key))) {
                Arr::forget($values, $key);
            }
        }

        return $values;
    }

    /** Mixed: a decoded JSON column, or the typed reply target that casts to one. */
    private static function sameJson(mixed $stored, mixed $incoming): bool
    {
        return self::sortedKeys($stored) === self::sortedKeys($incoming);
    }

    /** Mixed: any node of a decoded JSON column. */
    private static function sortedKeys(mixed $value): mixed
    {
        if ($value instanceof ReplyTarget) {
            return self::sortedKeys($value->toArray());
        }

        if (! is_array($value)) {
            return $value;
        }

        if (! Arr::isList($value)) {
            ksort($value);
        }

        return Arr::map($value, fn (mixed $item): mixed => self::sortedKeys($item));
    }

    /**
     * What a network read carries besides the message itself, each in its
     * own column.
     *
     * @return array<string, mixed>
     */
    private static function metaColumns(IncomingMessage $incoming): array
    {
        $meta = $incoming->meta;
        $reactions = data_get($meta, 'reactions');

        return [
            'reply_target' => $incoming->replyTarget,
            'content' => data_get($meta, 'content'),
            'reactions' => filled($reactions) ? $reactions : null,
            'policy_violation' => data_get($meta, 'policy_violation'),
            'platform_reply_count' => data_get($meta, 'platform_reply_count'),
            'platform_updated_at' => data_get($meta, 'platform_updated_at'),
        ];
    }

    /**
     * A direct message read again fills what an earlier read left empty without losing
     * what only the earlier read had: a webhook brings a shared post's
     * preview, the Conversations API its link.
     *
     * @param  array<string, mixed>  $stored
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>|null
     */
    private static function directMessageContent(array $stored, array $incoming): ?array
    {
        if (blank($incoming)) {
            return filled($stored) ? $stored : null;
        }

        if (data_get($stored, 'type') === data_get($incoming, 'type')) {
            return [...$stored, ...$incoming];
        }

        return $incoming;
    }

    /**
     * A read that did not ask for reactions (null) keeps the stored ones,
     * while an empty list means nobody reacts. A read without an observed
     * time (a poll) may predate a reaction event applied since, so it only
     * decides the reactions of people no event timed (`reaction_times`,
     * ReactToInboxMessages).
     *
     * @param  list<array{emoji: string, user_id: string}>|null  $incomingReactions
     * @return list<array{emoji: string, user_id: string}>|null
     */
    private static function directMessageReactions(InboxMessage $message, IncomingMessage $incoming, ?array $incomingReactions): ?array
    {
        if ($incomingReactions === null) {
            return $message->reactions;
        }

        if (filled($incoming->observedAt) || blank($message->reaction_times)) {
            return filled($incomingReactions) ? $incomingReactions : null;
        }

        $timedUsers = collect($message->reaction_times)->keys()->map(strval(...));
        $isTimed = fn (mixed $reaction): bool => $timedUsers->containsStrict((string) data_get($reaction, 'user_id'));
        $reactions = collect((array) $message->reactions)->filter($isTimed)
            ->merge(collect($incomingReactions)->reject($isTimed))
            ->values()
            ->all();

        if (blank($reactions)) {
            return null;
        }

        return $reactions;
    }

    /**
     * A message read again without its attachments (an edit event) keeps the
     * ones stored.
     *
     * @param  array<int, mixed>  $stored
     * @param  array<int, mixed>  $incoming
     * @return array<int, mixed>
     */
    private static function directMessageMedia(array $stored, array $incoming): array
    {
        if (blank($incoming)) {
            return $stored;
        }

        return $incoming;
    }

    private static function hiddenAt(bool $hidden): ?CarbonInterface
    {
        if (! $hidden) {
            return null;
        }

        return now();
    }

    private static function storedParent(?InboxMessage $existing): ?InboxMessage
    {
        if (blank($existing?->parent_id)) {
            return null;
        }

        return InboxMessage::query()->with('conversation')->find($existing->parent_id);
    }

    private static function authorAvatarUrl(IncomingMessage $incoming, bool $isOwn): ?string
    {
        if ($isOwn || $incoming->kind === ConversationKind::DirectMessage) {
            return null;
        }

        return $incoming->authorAvatarUrl;
    }

    /**
     * A delivery older than what is stored (Meta does not keep webhook order,
     * and retries an event for up to 36 hours) never overwrites a newer
     * state: it only fills what is still empty.
     */
    private static function isStale(InboxMessage $message, IncomingMessage $incoming): bool
    {
        if (blank($incoming->observedAt) || blank($message->observed_at)) {
            return false;
        }

        return $incoming->observedAt->lt($message->observed_at);
    }

    private static function isReviewReply(IncomingMessage $incoming): bool
    {
        return $incoming->kind === ConversationKind::Review && filled($incoming->platformParentId);
    }

    private static function conversation(SocialAccount $account, IncomingMessage $incoming): InboxConversation
    {
        $subject = $incoming->subject;

        $conversation = InboxConversation::query()->firstOrCreate(
            [
                'social_account_id' => $account->id,
                'kind' => $incoming->kind,
                'platform_conversation_hash' => PlatformIdHash::hash($subject->platformId),
            ],
            fn (): array => InboxMediaSlots::fromNetwork([
                'workspace_id' => $account->workspace_id,
                'platform_conversation_id' => $subject->platformId,
                'analytics_publication_id' => self::publicationId($account, $incoming),
                'post_id' => LinkInboxConversationPost::forSubject($account, $incoming),
                ...self::subjectSnapshot($incoming),
                'rating' => $incoming->rating,
                'participant_name' => $subject->participant?->name,
                'participant_username' => $subject->participant?->username,
                'participant_avatar_url' => $subject->participant?->avatarUrl,
                'reply_target' => $subject->replyTarget,
            ]),
        );

        if ($conversation->wasRecentlyCreated) {
            return $conversation;
        }

        $conversation = InboxConversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
        $known = InboxMediaSlots::keepStored($conversation, InboxMediaSlots::fromNetwork([...Arr::where([
            ...self::subjectSnapshot($incoming),
            'post_id' => self::missing($conversation->post_id, fn (): ?string => LinkInboxConversationPost::forSubject($account, $incoming)),
            'rating' => $incoming->rating,
            'participant_name' => $subject->participant?->name,
            'participant_username' => $subject->participant?->username,
            'participant_avatar_url' => $subject->participant?->avatarUrl,
            'analytics_publication_id' => self::missing($conversation->analytics_publication_id, fn (): ?string => self::publicationId($account, $incoming)),
        ], fn (mixed $value): bool => filled($value)), InboxMediaSlots::STORAGE => $conversation->media_storage]));
        $released = InboxMediaSlots::releasedCopies($conversation, $known);
        $conversation->fill($known);

        foreach (['subject_media', InboxMediaSlots::STORAGE] as $key) {
            if (self::sameJson($conversation->getOriginal($key), $conversation->getAttribute($key))) {
                $conversation->syncOriginalAttribute($key);
            }
        }

        if ($conversation->isDirty()) {
            $conversation->save();
        }

        DeleteOwnedMedia::forRows($released, fn (Builder $query) => $query->whereMorphedTo('mediable', $conversation));

        return $conversation;
    }

    /**
     * A comment's post is in TryPost, so its conversation keeps no copy of
     * it; a mention is about a post of someone else, kept as read.
     *
     * @return array<string, mixed>
     */
    private static function subjectSnapshot(IncomingMessage $incoming): array
    {
        if ($incoming->kind === ConversationKind::Comment) {
            return [];
        }

        return [
            'subject_text' => $incoming->subject->text,
            'subject_media' => IncomingMedia::listToArray($incoming->subject->media),
            'subject_url' => $incoming->subject->url,
            'subject_published_at' => $incoming->subject->publishedAt,
        ];
    }

    private static function publicationId(SocialAccount $account, IncomingMessage $incoming): ?string
    {
        $remoteId = $incoming->subject->remoteId;

        if (blank($remoteId)) {
            return null;
        }

        return AnalyticsPublication::query()->ofChannelPost($account, $remoteId)->value('id');
    }

    /**
     * @param  Closure(): ?string  $resolve
     */
    private static function missing(?string $stored, Closure $resolve): ?string
    {
        if (filled($stored)) {
            return null;
        }

        return $resolve();
    }

    private static function parent(SocialAccount $account, IncomingMessage $incoming): ?InboxMessage
    {
        if (blank($incoming->platformParentId)) {
            return null;
        }

        return InboxMessage::query()
            ->where('social_account_id', $account->id)
            ->wherePlatformId($incoming->platformParentId)
            ->with('conversation')
            ->first();
    }

    /**
     * Hangs the replies that arrived before this message under it and moves
     * its whole thread into its conversation.
     *
     * @return list<string> the conversations the thread left
     */
    private static function adoptOrphans(InboxMessage $message): array
    {
        $left = [];
        $rootId = $message->threadRootId();

        $frontier = InboxMessage::query()
            ->where('social_account_id', $message->social_account_id)
            ->where('platform_parent_hash', $message->platform_message_hash)
            ->roots()
            ->pluck('id');

        InboxMessage::query()->whereIn('id', $frontier)->update(['parent_id' => $message->id]);

        $frontier = InboxMessage::query()->where('parent_id', $message->id)->pluck('id');
        $seen = [$message->id];

        while ($frontier->isNotEmpty()) {
            $left = [...$left, ...InboxMessage::query()->whereIn('id', $frontier)->where('inbox_conversation_id', '!=', $message->inbox_conversation_id)->distinct()->pluck('inbox_conversation_id')->all()];
            InboxMessage::query()->whereIn('id', $frontier)->update(['root_id' => $rootId, 'inbox_conversation_id' => $message->inbox_conversation_id]);

            $seen = [...$seen, ...$frontier->all()];
            $frontier = InboxMessage::query()->whereIn('parent_id', $frontier)->whereNotIn('id', $seen)->pluck('id');
        }

        return collect($left)->unique()->values()->all();
    }

    private static function syncThreadAnswered(InboxMessage $message, InboxConversation $conversation): void
    {
        $rootId = $message->threadRootId();
        $thread = fn (Builder $query) => $query->when(! $conversation->isDirectMessage(), fn (Builder $inThread) => $inThread->inThread($rootId));

        $latestOutbound = InboxMessage::query()
            ->where('inbox_conversation_id', $message->inbox_conversation_id)
            ->countsAsAnswer()
            ->where($thread)
            ->orderByDesc('platform_created_at')
            ->first();

        if ($latestOutbound) {
            MarkInboxThreadAnswered::execute($latestOutbound);

            return;
        }

        if ($message->review_reply_state === ReviewReplyState::Rejected) {
            InboxMessage::query()
                ->where('inbox_conversation_id', $message->inbox_conversation_id)
                ->inbound()
                ->where($thread)
                ->update(['answered_at' => null]);
        }
    }
}
