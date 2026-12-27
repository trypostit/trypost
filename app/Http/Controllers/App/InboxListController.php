<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Inbox\BuildInboxPageProps;
use App\Dto\Inbox\InboxFilters;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\InboxView;
use App\Http\Controllers\App\Concerns\EnsuresChannelInCurrentWorkspace;
use App\Http\Controllers\App\Concerns\ScopesInboxToChannel;
use App\Http\Requests\App\Inbox\IndexInboxRequest;
use App\Models\SocialAccount;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class InboxListController extends Controller
{
    use EnsuresChannelInCurrentWorkspace, ScopesInboxToChannel;

    public function index(IndexInboxRequest $request): Response|RedirectResponse
    {
        return $this->render($request, $request->filters());
    }

    public function channel(IndexInboxRequest $request, SocialAccount $account): Response|RedirectResponse
    {
        return $this->render($request, $this->channelFilters($request, $request->filters(), $account));
    }

    private function render(IndexInboxRequest $request, InboxFilters $filters): Response|RedirectResponse
    {
        if ($filters->tab === InboxTab::Messages) {
            return $this->inboxRedirect('app.inbox.index', $request->query(), $filters);
        }

        $workspace = $request->user()->currentWorkspace;
        $this->authorize('createPost', $workspace);

        return Inertia::render('app/inbox/Index', BuildInboxPageProps::execute(
            $request->user(),
            $workspace,
            $filters,
            InboxView::List,
            listAround: $request->validated('list_around'),
        ));
    }
}
