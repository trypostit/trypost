<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Dto\Inbox\InboxFilters;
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
                StatusFilter::Answered => $messages->whereNotNull('answered_at'),
                StatusFilter::Resolved => $messages->whereNotNull('resolved_at'),
            };
        };

        $query = InboxMessage::query()
            ->whereNull('parent_id')
            ->notRemoved()
            ->inbound()
            ->where(fn (Builder $thread) => $thread->where($matches)->orWhereHas('threadMessages', $matches))
            ->whereHas('conversation', function (Builder $conversations) use ($workspace, $filters) {
                $filters->channels->constrain($conversations->visibleInTab($workspace, $filters->tab));
            })
            ->withThread()
            ->with(['conversation' => fn (BelongsTo $conversation) => $conversation->withCardPost()->with('socialAccount'), 'sentBy']);

        match ($filters->sort) {
            Sort::UnansweredFirst => $query->orderByDesc(self::conversationOpenCount())->orderByDesc('platform_created_at'),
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

        if (! $message) {
            return null;
        }

        $list = self::execute($workspace, $filters)->setEagerLoads([])->reorder();
        $root = (clone $list)->whereKey($message->threadRootId())->first(['inbox_messages.id', 'inbox_messages.inbox_conversation_id', 'inbox_messages.platform_created_at']);

        if (! $root) {
            return null;
        }

        $before = $list->where(fn (Builder $query) => self::listedBefore($query, self::sortKeys($filters->sort, $root)))->count();

        return intdiv($before, max(1, (int) config('app.pagination.default'))) + 1;
    }

    /**
     * The list's order as comparisons against one row: a row sorts before it
     * when it wins on a key and ties on every key before that one.
     *
     * @param  list<array{0: string|Builder<InboxConversation>, 1: string, 2: mixed}>  $keys
     */
    private static function listedBefore(Builder $query, array $keys): void
    {
        collect($keys)->each(fn (array $key, int $index) => $query->orWhere(function (Builder $wins) use ($keys, $key, $index): void {
            collect($keys)->take($index)->each(fn (array $tie) => $wins->where($tie[0], '=', $tie[2]));
            $wins->where($key[0], $key[1], $key[2]);
        }));
    }

    /**
     * @return list<array{0: string|Builder<InboxConversation>, 1: string, 2: mixed}>
     */
    private static function sortKeys(Sort $sort, InboxMessage $root): array
    {
        $newer = ['inbox_messages.platform_created_at', '>', $root->platform_created_at];
        $tieBreak = ['inbox_messages.id', '>', $root->id];

        return match ($sort) {
            Sort::UnansweredFirst => [[self::conversationOpenCount(), '>', $root->conversation()->value('open_count')], $newer, $tieBreak],
            Sort::Newest => [$newer, $tieBreak],
            Sort::Oldest => [['inbox_messages.platform_created_at', '<', $root->platform_created_at], $tieBreak],
        };
    }

    /**
     * @return Builder<InboxConversation>
     */
    private static function conversationOpenCount(): Builder
    {
        return InboxConversation::query()->select('open_count')->whereColumn('inbox_conversations.id', 'inbox_messages.inbox_conversation_id');
    }
}
