<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Dto\Inbox\InboxFilters;
use App\Http\Controllers\App\Concerns\EnsuresChannelInCurrentWorkspace;
use App\Http\Controllers\App\Concerns\RendersInboxConversations;
use App\Http\Controllers\App\Concerns\ScopesInboxToChannel;
use App\Http\Requests\App\Inbox\IndexInboxRequest;
use App\Models\InboxConversation;
use App\Models\SocialAccount;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ChannelInboxController extends Controller
{
    use EnsuresChannelInCurrentWorkspace, RendersInboxConversations, ScopesInboxToChannel;

    public function index(IndexInboxRequest $request, SocialAccount $account): Response|RedirectResponse
    {
        return $this->renderInbox($request, $this->channelFilters($request, $request->filters(), $account));
    }

    public function show(IndexInboxRequest $request, SocialAccount $account, InboxConversation $conversation): Response|RedirectResponse
    {
        abort_if($conversation->social_account_id !== $account->id, HttpResponse::HTTP_NOT_FOUND);

        return $this->renderConversation($request, $conversation, fn (): InboxFilters => $this->channelFilters($request, $request->filters(), $account));
    }
}
