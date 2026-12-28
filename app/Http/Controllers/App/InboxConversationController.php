<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Dto\Inbox\InboxFilters;
use App\Http\Controllers\App\Concerns\EnsuresChannelInCurrentWorkspace;
use App\Http\Controllers\App\Concerns\RendersInboxConversations;
use App\Http\Controllers\App\Concerns\ScopesInboxToChannel;
use App\Http\Requests\App\Inbox\IndexInboxRequest;
use App\Models\InboxConversation;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;

class InboxConversationController extends Controller
{
    use EnsuresChannelInCurrentWorkspace, RendersInboxConversations, ScopesInboxToChannel;

    public function index(IndexInboxRequest $request): Response|RedirectResponse
    {
        return $this->renderInbox($request, $request->filters());
    }

    public function show(IndexInboxRequest $request, InboxConversation $conversation): Response|RedirectResponse
    {
        return $this->renderConversation($request, $conversation, fn (): InboxFilters => $request->filters());
    }
}
