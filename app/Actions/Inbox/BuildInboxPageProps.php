<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Dto\Inbox\ChannelSelection;
use App\Dto\Inbox\InboxFilters;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxDateRange;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\InboxView;
use App\Enums\Inbox\PostsFilter;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Http\Resources\App\InboxCannedResponsesResource;
use App\Http\Resources\App\InboxConversationResource;
use App\Http\Resources\App\InboxMessageResource;
use App\Http\Resources\App\InboxScoreResource;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\InboxSyncState;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Inbox\Contracts\DirectMessageDriver;
use App\Services\Inbox\Contracts\InboxDriver;
use App\Services\Inbox\InboxDrivers;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\ScrollProp;

class BuildInboxPageProps
{
    public const string DIRECT_MESSAGES_PAGE_NAME = 'direct_messages_page';

    /**
     * @return array<string, mixed>
     */
    public static function forList(User $user, Workspace $workspace, InboxFilters $filters, ?string $listAround, ?string $liveConversation): array
    {
        return self::build($user, $workspace, $filters, InboxView::List, null, null, $listAround, $liveConversation);
    }

    /**
     * By post (or the Messages tab's conversations), with the conversation
     * picked open, else the list's first.
     *
     * @return array<string, mixed>
     */
    public static function forPosts(User $user, Workspace $workspace, InboxFilters $filters, ?InboxConversation $selected, ?string $conversationAround, ?string $liveConversation): array
    {
        return self::build($user, $workspace, $filters, InboxView::Post, $selected, $conversationAround, null, $liveConversation);
    }

    /**
     * @return array<string, mixed>
     */
    private static function build(User $user, Workspace $workspace, InboxFilters $filters, InboxView $requestedView, ?InboxConversation $selected, ?string $conversationAround, ?string $listAround, ?string $liveConversation): array
    {
        $view = InboxView::forTab($filters->tab, $requestedView);
        $listsAllPosts = $view === InboxView::Post && $filters->listsAllPosts();
        $isOpened = filled($selected);
        $canReply = $user->canPublishDirectlyIn($workspace);
        $opened = function () use ($view, &$selected, $workspace, $filters): ?InboxConversation {
            if (! $view->listsConversations()) {
                return null;
            }

            return $selected ??= ListInboxConversations::first($workspace, $filters, self::conversationKinds($view, $filters));
        };

        return [
            'view' => $view->value,
            'filters' => self::filtersProp($filters, $listsAllPosts),
            'conversations' => self::conversationsProp($workspace, $filters, $view, $listsAllPosts),
            'conversation' => fn (): ?array => self::conversationProp($opened()),
            'conversationMessages' => self::conversationMessagesProp($view, $opened, $conversationAround),
            'directMessages' => self::directMessagesProp($view, $opened),
            'isConversationOpened' => $isOpened,
            'messages' => self::messagesProp($workspace, $filters, $view, $listAround),
            'liveConversation' => Inertia::optional(fn (): ?array => self::liveConversationProp($workspace, $filters, $view, $liveConversation)),
            'liveMessages' => Inertia::optional(fn (): array => self::liveMessagesProp($workspace, $filters, $view, $liveConversation)),
            'answeredRecentlyCount' => self::answeredRecentlyCountProp($workspace, $filters, $view),
            'visibleTabs' => fn (): array => self::visibleTabs($workspace, $filters),
            'inboxScore' => Inertia::defer(fn (): array => InboxScoreResource::make(CalculateInboxScore::cached($workspace, $user, $filters->channels, $filters->range))->resolve()),
            'mentionNetworks' => fn (): array => self::mentionNetworks(),
            'inboxChannels' => fn (): array => self::channels($workspace, $filters->tab, $filters->range, $filters->channels),
            'filterChannels' => fn (): array => self::filterChannels($workspace),
            'hasInboxChannels' => fn (): bool => $workspace->socialAccounts()->onInboxNetworks()->exists(),
            'hasConversations' => fn (): bool => InboxConversation::query()
                ->visibleInTab($workspace, $filters->tab)
                ->tap(fn (Builder $query) => $filters->channels->constrainToOwnPage($query))
                ->exists(),
            'backfillDays' => (int) config('trypost.inbox.backfill_days'),
            'canReply' => $canReply,
            'cannedResponses' => $canReply ? InboxCannedResponsesResource::once($workspace) : [],
        ];
    }

    /** @return list<ConversationKind> */
    private static function conversationKinds(InboxView $view, InboxFilters $filters): array
    {
        if ($view === InboxView::Messages) {
            return $filters->tab->conversationKinds();
        }

        return [ConversationKind::Comment];
    }

    /**
     * @return array{channels: list<string>, channel: ?string, status: string, sort: string, range: string, tab: string, posts: string}
     */
    private static function filtersProp(InboxFilters $filters, bool $listsAllPosts): array
    {
        return [
            'channels' => self::filteredChannelIds($filters),
            'channel' => $filters->channels->ownPageChannelId,
            'status' => $filters->status->value,
            'sort' => $filters->sort->value,
            'range' => $filters->range->value,
            'tab' => $filters->tab->value,
            'posts' => self::postsFilter($listsAllPosts)->value,
        ];
    }

    /** @return list<string> */
    private static function filteredChannelIds(InboxFilters $filters): array
    {
        if ($filters->channels->isEvery || filled($filters->channels->ownPageChannelId)) {
            return [];
        }

        return $filters->channels->ids;
    }

    private static function postsFilter(bool $listsAllPosts): PostsFilter
    {
        if ($listsAllPosts) {
            return PostsFilter::All;
        }

        return PostsFilter::Commented;
    }

    private static function conversationsProp(Workspace $workspace, InboxFilters $filters, InboxView $view, bool $listsAllPosts): ?ScrollProp
    {
        if (! $view->listsConversations()) {
            return null;
        }

        return Inertia::scroll(fn () => InboxConversationResource::collection(
            ListInboxConversations::paginate($workspace, $filters, self::conversationKinds($view, $filters), page: null)
        ))->matchOn(self::conversationsMatchKey($listsAllPosts));
    }

    private static function conversationsMatchKey(bool $listsAllPosts): string
    {
        if ($listsAllPosts) {
            return 'data.post_id';
        }

        return 'data.id';
    }

    /** @return array<string, mixed>|null */
    private static function conversationProp(?InboxConversation $conversation): ?array
    {
        if (blank($conversation)) {
            return null;
        }

        return InboxConversationResource::make(ShowInboxConversation::execute($conversation))->resolve();
    }

    /**
     * The row of a conversation that just changed, as the list on screen would
     * show it, or null when the filters no longer keep it.
     *
     * @return array<string, mixed>|null
     */
    private static function liveConversationProp(Workspace $workspace, InboxFilters $filters, InboxView $view, ?string $conversationId): ?array
    {
        if (blank($conversationId) || ! $view->listsConversations()) {
            return null;
        }

        $conversation = ListInboxConversations::execute($workspace, $filters, self::conversationKinds($view, $filters))->whereKey($conversationId)->first();

        if (blank($conversation)) {
            return null;
        }

        return InboxConversationResource::make($conversation)->resolve();
    }

    /**
     * The cards (Mentions, reviews) of a conversation that just changed, as
     * the list would show them.
     *
     * @return list<array<string, mixed>>
     */
    private static function liveMessagesProp(Workspace $workspace, InboxFilters $filters, InboxView $view, ?string $conversationId): array
    {
        if (blank($conversationId) || $view->listsConversations()) {
            return [];
        }

        return InboxMessageResource::collection(
            ListInboxMessages::execute($workspace, $filters)->where('inbox_messages.inbox_conversation_id', $conversationId)->get()
        )->resolve();
    }

    /**
     * @param  Closure(): ?InboxConversation  $opened
     */
    private static function conversationMessagesProp(InboxView $view, Closure $opened, ?string $conversationAround): ?ScrollProp
    {
        if ($view !== InboxView::Post) {
            return null;
        }

        return Inertia::scroll(fn () => InboxMessageResource::collection(
            self::conversationMessages($opened(), $conversationAround)
        ))->matchOn('data.id');
    }

    /**
     * @return LengthAwarePaginator<int, InboxMessage>
     */
    private static function conversationMessages(?InboxConversation $conversation, ?string $conversationAround): LengthAwarePaginator
    {
        if (blank($conversation) || ! $conversation->exists) {
            return InboxMessage::query()->whereKey([])->paginate((int) config('app.pagination.default'), pageName: ListConversationThreads::PAGE_NAME);
        }

        $page = null;

        if (filled($conversationAround)) {
            $page = ListConversationThreads::pageOf($conversation, $conversationAround);
        }

        return ListConversationThreads::execute($conversation)->paginate((int) config('app.pagination.default'), pageName: ListConversationThreads::PAGE_NAME, page: $page);
    }

    /**
     * @param  Closure(): ?InboxConversation  $opened
     */
    private static function directMessagesProp(InboxView $view, Closure $opened): ?ScrollProp
    {
        if ($view !== InboxView::Messages) {
            return null;
        }

        return Inertia::scroll(fn () => InboxMessageResource::collection(InboxMessage::query()
            ->where('inbox_conversation_id', $opened()?->id)
            ->with('sentBy')
            ->orderByDesc('platform_created_at')
            ->orderByDesc('id')
            ->paginate((int) config('app.pagination.default'), pageName: self::DIRECT_MESSAGES_PAGE_NAME)
        ))->matchOn('data.id');
    }

    private static function messagesProp(Workspace $workspace, InboxFilters $filters, InboxView $view, ?string $listAround): ?ScrollProp
    {
        if ($view->listsConversations()) {
            return null;
        }

        return Inertia::scroll(fn () => InboxMessageResource::collection(
            ListInboxMessages::execute($workspace, $filters)->paginate((int) config('app.pagination.default'), page: self::messagesPage($workspace, $filters, $listAround))
        ))->matchOn('data.id');
    }

    private static function messagesPage(Workspace $workspace, InboxFilters $filters, ?string $listAround): ?int
    {
        if (blank($listAround)) {
            return null;
        }

        return ListInboxMessages::pageOf($workspace, $filters, $listAround);
    }

    private static function answeredRecentlyCountProp(Workspace $workspace, InboxFilters $filters, InboxView $view): ?Closure
    {
        if ($view->listsConversations() || $filters->tab === InboxTab::Mentions) {
            return null;
        }

        return fn (): int => self::answeredRecentlyCount($workspace, $filters->channels);
    }

    /**
     * @return list<array{tab: string, count: int}>
     */
    private static function visibleTabs(Workspace $workspace, InboxFilters $filters): array
    {
        return collect([
            InboxTab::Comments->value => self::openCount($workspace, InboxTab::Comments, $filters),
            InboxTab::Mentions->value => self::mentionsCount($workspace, $filters),
            InboxTab::Messages->value => self::directMessagesCount($workspace, $filters),
        ])
            ->filter(fn (?int $count): bool => filled($count))
            ->map(fn (int $count, string $tab): array => ['tab' => $tab, 'count' => $count])
            ->values()
            ->all();
    }

    private static function openCount(Workspace $workspace, InboxTab $tab, InboxFilters $filters): int
    {
        return CountOpenInboxMessages::inTab($workspace, $tab, $filters->range, $filters->channels)['total'];
    }

    private static function mentionsCount(Workspace $workspace, InboxFilters $filters): ?int
    {
        if (! self::areMentionsEnabled() || ! self::scopeHas($filters, ConversationKind::Mention)) {
            return null;
        }

        return self::openCount($workspace, InboxTab::Mentions, $filters);
    }

    private static function directMessagesCount(Workspace $workspace, InboxFilters $filters): ?int
    {
        if (! self::areDirectMessagesEnabled($workspace, $filters)) {
            return null;
        }

        return self::openCount($workspace, InboxTab::Messages, $filters);
    }

    private static function answeredRecentlyCount(Workspace $workspace, ChannelSelection $channels): int
    {
        return InboxMessage::query()
            ->inbound()
            ->where('answered_at', '>=', now()->subDays(7))
            ->whereHas('conversation', fn (Builder $conversations) => $channels->constrain($conversations->visibleInTab($workspace, InboxTab::Comments)))
            ->count();
    }

    /**
     * A workspace with no inbox channel yet still shows the Messages tab, so its
     * empty state can invite the user to connect one.
     */
    public static function areDirectMessagesEnabled(Workspace $workspace, InboxFilters $filters): bool
    {
        $platforms = app(InboxDrivers::class)->networkValuesFor(ConversationKind::DirectMessage);

        if (blank($platforms)) {
            return false;
        }

        if ($workspace->socialAccounts()->whereIn('platform', $platforms)->exists()) {
            return self::scopeHas($filters, ConversationKind::DirectMessage);
        }

        if ($workspace->socialAccounts()->onInboxNetworks()->exists()) {
            return false;
        }

        return self::scopeHas($filters, ConversationKind::DirectMessage);
    }

    /**
     * A channel's own inbox shows the tabs its network offers it, granted or
     * not, so a tab still missing its permission can ask for it.
     */
    private static function scopeHas(InboxFilters $filters, ConversationKind $kind): bool
    {
        if (blank($filters->channels->ownPageChannelId)) {
            return true;
        }

        $account = SocialAccount::query()->find($filters->channels->ownPageChannelId);

        if (blank($account)) {
            return false;
        }

        if (! $account->isInboxEnabled()) {
            return false;
        }

        return app(InboxDrivers::class)->readsKind($account->platform, $kind);
    }

    private static function areMentionsEnabled(): bool
    {
        return filled(app(InboxDrivers::class)->networkValuesFor(ConversationKind::Mention));
    }

    /**
     * @return list<array{platform: string}>
     */
    private static function mentionNetworks(): array
    {
        if (! self::areMentionsEnabled()) {
            return [];
        }

        return collect(app(InboxDrivers::class)->networkValuesFor(ConversationKind::Mention))
            ->map(fn (string $platform): string => Platform::from($platform)->network())
            ->unique()
            ->map(fn (string $network): array => ['platform' => $network])
            ->values()
            ->all();
    }

    /**
     * @return array{has_access: bool, max_length: int, unit: string}|null
     */
    private static function directMessages(InboxDrivers $drivers, InboxDriver $driver, SocialAccount $account): ?array
    {
        if (! $driver instanceof DirectMessageDriver || ! $drivers->readsKind($account->platform, ConversationKind::DirectMessage)) {
            return null;
        }

        $limit = $driver->directMessageLimit($account);

        return [
            'has_access' => $account->hasInboxAccessFor(ConversationKind::DirectMessage),
            'max_length' => $limit->max,
            'unit' => $limit->unit->value,
        ];
    }

    /**
     * @return array{has_access: bool}|null
     */
    private static function mentions(InboxDrivers $drivers, SocialAccount $account): ?array
    {
        if (! $drivers->readsKind($account->platform, ConversationKind::Mention)) {
            return null;
        }

        return ['has_access' => $account->hasInboxMentionAccess()];
    }

    /**
     * How each kind the channel syncs is doing: why it stopped, if it did
     * (messages_unavailable, permission or failing), and when it last synced.
     *
     * @return list<array{kind: string, sync_error: ?string, last_synced_at: ?string}>
     */
    private static function syncStates(InboxDrivers $drivers, SocialAccount $account): array
    {
        $states = $account->inboxSyncStates->keyBy(fn (InboxSyncState $state): string => $state->kind->value);

        return collect($drivers->enabledKinds($account))
            ->map(fn (ConversationKind $kind): array => [
                'kind' => $kind->value,
                'sync_error' => $states->get($kind->value)?->syncError()?->value,
                'last_synced_at' => $states->get($kind->value)?->last_synced_at?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * Every channel of the workspace for the channel filter, in the
     * workspace's order; the ones without an inbox are listed but cannot be
     * picked.
     *
     * @return list<array{id: string, platform: string, username: string, display_name: ?string, avatar_url: ?string, status: string, has_inbox: bool}>
     */
    private static function filterChannels(Workspace $workspace): array
    {
        $inboxPlatforms = app(InboxDrivers::class)->networkValues();

        return $workspace->socialAccounts()
            ->get()
            ->map(fn (SocialAccount $account): array => [
                ...self::channelIdentity($account),
                'status' => $account->status->value,
                'has_inbox' => collect($inboxPlatforms)->containsStrict($account->platform->value),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function channels(Workspace $workspace, InboxTab $tab, InboxDateRange $range, ChannelSelection $channels): array
    {
        $counts = CountOpenInboxMessages::inTab($workspace, $tab, $range, ChannelSelection::every())['channels'];
        $drivers = app(InboxDrivers::class);

        return $channels->constrainToOwnPage($workspace->socialAccounts()->onInboxNetworks()->getQuery(), 'id')
            ->with('inboxSyncStates')
            ->get()
            ->map(fn (SocialAccount $account): array => self::inboxChannel($account, $drivers, (int) data_get($counts, $account->id, 0)))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private static function inboxChannel(SocialAccount $account, InboxDrivers $drivers, int $openCount): array
    {
        $driver = $drivers->forPlatform($account->platform);
        $replyLimit = $driver->replyLimit($account);

        return [
            ...self::channelIdentity($account),
            'has_inbox_comment_access' => $account->hasInboxCommentAccess(),
            'is_connected' => $account->status === Status::Connected,
            'open_count' => $openCount,
            'kinds' => collect($drivers->enabledKinds($account))->map(fn (ConversationKind $kind): string => $kind->value)->all(),
            'replies' => [
                'max_length' => $replyLimit->max,
                'unit' => $replyLimit->unit->value,
                'prefills_mention' => $driver->prefillsMention(),
            ],
            'mentions' => self::mentions($drivers, $account),
            'direct_messages' => self::directMessages($drivers, $driver, $account),
            'sync_states' => self::syncStates($drivers, $account),
        ];
    }

    /**
     * @return array{id: string, platform: string, username: string, display_name: ?string, avatar_url: ?string}
     */
    private static function channelIdentity(SocialAccount $account): array
    {
        return [
            'id' => $account->id,
            'platform' => $account->platform->value,
            'username' => (string) $account->username,
            'display_name' => $account->display_name,
            'avatar_url' => $account->avatar_url,
        ];
    }
}
