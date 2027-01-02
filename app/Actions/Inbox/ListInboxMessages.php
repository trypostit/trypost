<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Dto\Inbox\InboxFilters;
use App\Dto\Inbox\InboxSortKey;
use App\Enums\Inbox\Sort;
use App\Enums\Inbox\StatusFilter;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListInboxMessages
{
    /**
     * Top-level comments whose thread has a message in the range and status:
     * the comment itself or any message under it, so an open follow-up under
     * an answered comment is still found by Unanswered.
     *
     * @return Builder<InboxMessage>
     */
    public static function execute(Workspace $workspace, InboxFilters $filters): Builder
    {
        $matches = function (Builder $messages) use ($filters): void {
            $messages->notRemoved()->where('platform_created_at', '>=', $filters->range->since());

            match ($filters->status) {
                StatusFilter::All => null,
                StatusFilter::Unanswered => $messages->open(),
                StatusFilter::Answered => $messages->answered(),
                StatusFilter::Resolved => $messages->resolved(),
            };
        };

        $query = InboxMessage::query()
            ->roots()
            ->notRemoved()
            ->inbound()
            ->where(fn (Builder $thread) => $thread->where($matches)->orWhereHas('threadMessages', $matches))
            ->whereHas('conversation', function (Builder $conversations) use ($workspace, $filters): void {
                $filters->channels->constrain($conversations->visibleInTab($workspace, $filters->tab));
            })
            ->withThread()
            ->with(['conversation' => fn (BelongsTo $conversation) => $conversation->withCardPost()->with('socialAccount'), 'sentBy']);

        match ($filters->sort) {
            Sort::UnansweredFirst => $query->orderByDesc(self::conversationHasOpen())->orderByDesc('platform_created_at'),
            Sort::Newest => $query->orderByDesc('platform_created_at'),
            Sort::Oldest => $query->orderBy('platform_created_at'),
        };

        return $query->orderByDesc('id');
    }

    /**
     * The page of the list holding a message's thread (a reply is found
     * under its top-level comment), in the list's own order, so a reload
     * lands where the user was. Null when the list does not show it.
     */
    public static function pageOf(Workspace $workspace, InboxFilters $filters, string $messageId): ?int
    {
        $message = InboxMessage::query()->find($messageId, ['id', 'root_id']);

        if (blank($message)) {
            return null;
        }

        $list = self::execute($workspace, $filters)->setEagerLoads([])->reorder();
        $root = (clone $list)->whereKey($message->threadRootId())->first(['inbox_messages.id', 'inbox_messages.inbox_conversation_id', 'inbox_messages.platform_created_at']);

        if (blank($root)) {
            return null;
        }

        $before = $list->where(fn (Builder $query) => self::listedBefore($query, self::sortKeys($filters->sort, $root)))->count();

        return intdiv($before, max(1, (int) config('app.pagination.default'))) + 1;
    }

    /**
     * The list's order as comparisons against one row: a row sorts before it
     * when it wins on a key and ties on every key before that one.
     *
     * @param  list<InboxSortKey>  $keys
     */
    private static function listedBefore(Builder $query, array $keys): void
    {
        collect($keys)->each(fn (InboxSortKey $key, int $index) => $query->orWhere(function (Builder $wins) use ($keys, $key, $index): void {
            collect($keys)->take($index)->each(fn (InboxSortKey $tie) => $wins->where($tie->column, '=', $tie->value));
            $wins->where($key->column, $key->operator, $key->value);
        }));
    }

    /**
     * @return list<InboxSortKey>
     */
    private static function sortKeys(Sort $sort, InboxMessage $root): array
    {
        $newer = new InboxSortKey('inbox_messages.platform_created_at', '>', $root->platform_created_at);
        $tieBreak = new InboxSortKey('inbox_messages.id', '>', $root->id);

        return match ($sort) {
            Sort::UnansweredFirst => [new InboxSortKey(self::conversationHasOpen(), '>', (int) ($root->conversation()->value('open_count') > 0)), $newer, $tieBreak],
            Sort::Newest => [$newer, $tieBreak],
            Sort::Oldest => [new InboxSortKey('inbox_messages.platform_created_at', '<', $root->platform_created_at), $tieBreak],
        };
    }

    /**
     * @return Builder<InboxConversation>
     */
    private static function conversationHasOpen(): Builder
    {
        return InboxConversation::query()->selectRaw(ListInboxConversations::HAS_OPEN)->whereColumn('inbox_conversations.id', 'inbox_messages.inbox_conversation_id');
    }
}
