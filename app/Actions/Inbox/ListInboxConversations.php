<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Dto\Inbox\InboxFilters;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\Sort;
use App\Enums\Inbox\StatusFilter;
use App\Models\InboxConversation;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ListInboxConversations
{
    public const string HAS_OPEN = 'CASE WHEN inbox_conversations.open_count > 0 THEN 1 ELSE 0 END';

    /**
     * @param  list<ConversationKind>  $kinds
     * @return Builder<InboxConversation>
     */
    public static function execute(Workspace $workspace, InboxFilters $filters, array $kinds): Builder
    {
        $query = InboxConversation::query()
            ->visibleInTab($workspace, $filters->tab)
            ->whereIn('kind', $kinds)
            ->where('last_message_at', '>=', $filters->range->since())
            ->with('socialAccount');

        if ($filters->tab === InboxTab::Messages) {
            $query->with('latestMessage')->withExists('unresolvedInboundMessages');
        } else {
            $query->withCardPost();
        }

        $filters->channels->constrain($query);

        match ($filters->status) {
            StatusFilter::All => null,
            StatusFilter::Unanswered => $query->open(),
            StatusFilter::Answered => $query->whereHas('messages', fn (Builder $messages) => $messages->inbound()->answered()),
            StatusFilter::Resolved => $query->whereHas('messages', fn (Builder $messages) => $messages->inbound()->resolved()),
        };

        match ($filters->sort) {
            Sort::UnansweredFirst => $query->orderByDesc(DB::raw(self::HAS_OPEN))->orderByDesc('last_message_at'),
            Sort::Newest => $query->orderByDesc('last_message_at'),
            Sort::Oldest => $query->orderBy('last_message_at'),
        };

        return $query->orderByDesc('id');
    }

    /**
     * One page of the list: the conversations, or with "Show all posts" every
     * published post of the Comments tab as its conversation.
     *
     * @param  list<ConversationKind>  $kinds
     * @return LengthAwarePaginator<int, InboxConversation>
     */
    public static function paginate(Workspace $workspace, InboxFilters $filters, array $kinds, ?int $page): LengthAwarePaginator
    {
        if ($filters->listsAllPosts()) {
            return ListInboxPosts::paginate($workspace, $filters, $page);
        }

        return self::execute($workspace, $filters, $kinds)->paginate((int) config('app.pagination.default'), page: $page);
    }

    /**
     * @param  list<ConversationKind>  $kinds
     */
    public static function first(Workspace $workspace, InboxFilters $filters, array $kinds): ?InboxConversation
    {
        if ($filters->listsAllPosts()) {
            return ListInboxPosts::first($workspace, $filters);
        }

        return self::execute($workspace, $filters, $kinds)->first();
    }
}
