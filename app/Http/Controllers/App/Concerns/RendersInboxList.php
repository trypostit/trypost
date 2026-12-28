<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Concerns;

use App\Actions\Inbox\BuildInboxPageProps;
use App\Dto\Inbox\InboxFilters;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\InboxView;
use App\Http\Requests\App\Inbox\IndexInboxRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

trait RendersInboxList
{
    use EnsuresChannelInCurrentWorkspace, ScopesInboxToChannel;

    private function renderInboxList(IndexInboxRequest $request, InboxFilters $filters): Response|RedirectResponse
    {
        if ($filters->tab === InboxTab::Messages) {
            return $this->inboxRedirect(InboxView::Messages, $request->query(), $filters);
        }

        $workspace = $request->user()->currentWorkspace;
        $this->authorize('createPost', $workspace);

        return Inertia::render('app/inbox/Index', BuildInboxPageProps::forList(
            $request->user(),
            $workspace,
            $filters,
            $request->validated('list_around'),
            $request->liveConversationId(),
        ));
    }
}
