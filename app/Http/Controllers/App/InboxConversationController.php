<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Inbox\BuildInboxPageProps;
use App\Actions\Inbox\ListConversationThreads;
use App\Actions\Inbox\ListInboxPosts;
use App\Dto\Inbox\ChannelSelection;
use App\Dto\Inbox\InboxFilters;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\StatusFilter;
use App\Enums\SocialAccount\Platform;
use App\Http\Controllers\App\Concerns\EnsuresChannelInCurrentWorkspace;
use App\Http\Controllers\App\Concerns\ScopesInboxToChannel;
use App\Http\Requests\App\Inbox\IndexInboxRequest;
use App\Models\InboxConversation;
use App\Models\SocialAccount;
use App\Models\Workspace;
use App\Services\Inbox\InboxDrivers;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class InboxConversationController extends Controller
{
    use EnsuresChannelInCurrentWorkspace, ScopesInboxToChannel;

    public function index(IndexInboxRequest $request): Response|RedirectResponse
    {
        return $this->renderInbox($request, $request->filters());
    }

    public function channel(IndexInboxRequest $request, SocialAccount $account): Response|RedirectResponse
    {
        return $this->renderInbox($request, $this->channelFilters($request, $request->filters(), $account));
    }

    public function show(IndexInboxRequest $request, InboxConversation $conversation): Response|RedirectResponse
    {
        return $this->renderConversation($request, $conversation, fn (): InboxFilters => $request->filters());
    }

    /**
     * A conversation on its channel's own inbox (channels/{account}/inbox/conversations/{conversation}).
     */
    public function showInChannel(IndexInboxRequest $request, SocialAccount $account, InboxConversation $conversation): Response|RedirectResponse
    {
        abort_if($conversation->social_account_id !== $account->id, HttpResponse::HTTP_NOT_FOUND);

        return $this->renderConversation($request, $conversation, fn (): InboxFilters => $this->channelFilters($request, $request->filters(), $account));
    }

    private function renderInbox(IndexInboxRequest $request, InboxFilters $filters): Response|RedirectResponse
    {
        $workspace = $request->user()->currentWorkspace;
        $this->authorize('createPost', $workspace);

        if ($filters->tab === InboxTab::Messages && ! BuildInboxPageProps::areDirectMessagesEnabled($workspace, $filters)) {
            return $this->inboxRedirect('app.inbox.index', Arr::except($request->query(), ['tab', 'open_conversation', BuildInboxPageProps::DIRECT_MESSAGES_PAGE_NAME]), $filters);
        }

        if ($filters->tab === InboxTab::Mentions || ($filters->tab === InboxTab::Comments && $this->isReviewOnly($workspace, $filters->channels))) {
            return $this->inboxRedirect('app.inbox.list.index', Arr::except($request->query(), ['open_conversation', 'conversation_around', ListConversationThreads::PAGE_NAME]), $filters);
        }

        return Inertia::render('app/inbox/Index', BuildInboxPageProps::forPosts(
            $request->user(),
            $workspace,
            $filters,
            $this->scrolledConversation($workspace, $filters, $request->openConversationId())
                ?? $this->pickedPost($workspace, $filters, $request->postId()),
            $request->validated('conversation_around'),
            $request->liveConversationId(),
        ));
    }

    /**
     * The filters are read only once the conversation's workspace is the
     * current one, since a channel page checks its channel against it.
     *
     * @param  Closure(): InboxFilters  $filters
     */
    private function renderConversation(IndexInboxRequest $request, InboxConversation $conversation, Closure $filters): Response|RedirectResponse
    {
        $user = $request->user();

        $this->authorize('createPost', $user->currentWorkspace);

        $this->authorize('view', $conversation);

        if ($conversation->workspace_id !== $user->current_workspace_id) {
            abort_unless($user->belongsToWorkspace($conversation->workspace), HttpResponse::HTTP_NOT_FOUND);

            $user->switchWorkspace($conversation->workspace);

            return redirect()->to($request->fullUrl());
        }

        $conversationFilters = $filters()->onTab(InboxTab::forKind($conversation->kind));

        if ($conversation->kind === ConversationKind::Review) {
            return $this->listRedirect($conversation, [], $conversationFilters);
        }

        if ($conversation->kind === ConversationKind::Mention) {
            return $this->listRedirect($conversation, ['tab' => InboxTab::Mentions->value], $conversationFilters);
        }

        return Inertia::render('app/inbox/Index', BuildInboxPageProps::forPosts(
            $user,
            $user->currentWorkspace,
            $conversationFilters,
            $conversation,
            $request->validated('conversation_around'),
            $request->liveConversationId(),
        ));
    }

    /**
     * The next pages of the open post's comments (or the open conversation's
     * messages) name it, so they keep to it even when the list's first
     * conversation has changed meanwhile.
     */
    private function scrolledConversation(Workspace $workspace, InboxFilters $filters, ?string $conversationId): ?InboxConversation
    {
        if (blank($conversationId)) {
            return null;
        }

        $kind = $filters->tab === InboxTab::Messages ? ConversationKind::DirectMessage : ConversationKind::Comment;

        return InboxConversation::query()
            ->visibleIn($workspace)
            ->where('kind', $kind)
            ->when($filters->channels->ownPageChannelId, fn (Builder $query, string $channelId) => $query->where('social_account_id', $channelId))
            ->find($conversationId);
    }

    /**
     * @param  array<string, string>  $query
     */
    private function listRedirect(InboxConversation $conversation, array $query, InboxFilters $filters): RedirectResponse
    {
        return $this->inboxRedirect('app.inbox.list.index', [
            ...$query,
            'channels' => [$conversation->social_account_id],
            'status' => StatusFilter::All->value,
        ], $filters);
    }

    /**
     * A post picked in "Show all posts": its comment conversation, or the
     * post on its own while nobody has commented on it.
     */
    private function pickedPost(Workspace $workspace, InboxFilters $filters, ?string $postId): ?InboxConversation
    {
        if (blank($postId) || $filters->tab !== InboxTab::Comments) {
            return null;
        }

        $post = ListInboxPosts::forPost($workspace, $postId);
        $channelId = $filters->channels->ownPageChannelId;

        if (blank($channelId)) {
            return $post;
        }

        if ($post?->social_account_id === $channelId) {
            return $post;
        }

        return null;
    }

    /**
     * By post lists comments only, so channels that all have reviews only,
     * or a workspace whose inbox channels all have reviews only, open the
     * List view, wherever the link came from.
     */
    private function isReviewOnly(Workspace $workspace, ChannelSelection $channels): bool
    {
        $drivers = app(InboxDrivers::class);
        $accounts = $channels->constrain($workspace->socialAccounts()->whereIn('platform', Platform::inboxNetworkValues())->getQuery(), 'id')
            ->get(['id', 'platform']);

        if ($accounts->isEmpty()) {
            return false;
        }

        return $accounts->every(function (SocialAccount $account) use ($drivers): bool {
            if (! $drivers->readsKind($account->platform, ConversationKind::Review)) {
                return false;
            }

            return ! $drivers->readsKind($account->platform, ConversationKind::Comment);
        });
    }
}
