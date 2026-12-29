<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Inbox\ListConversationThreads;
use App\Actions\Inbox\ListInboxConversations;
use App\Actions\Inbox\ShowInboxConversation;
use App\Http\Requests\Api\Inbox\IndexInboxRequest;
use App\Http\Requests\Api\Inbox\ShowInboxConversationRequest;
use App\Http\Resources\Api\InboxConversationPageResource;
use App\Http\Resources\Api\InboxConversationResource;
use App\Models\InboxConversation;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InboxConversationController extends Controller
{
    public function index(IndexInboxRequest $request): AnonymousResourceCollection
    {
        $filters = $request->filters();
        $conversations = ListInboxConversations::paginate(
            $request->user()->currentWorkspace,
            $filters,
            $filters->tab->conversationKinds(),
            page: null,
        );

        return InboxConversationResource::collection($conversations);
    }

    /**
     * The conversation with one page of its top-level messages (newest first),
     * each carrying its reply thread, paged with the app page size.
     */
    public function show(ShowInboxConversationRequest $request, InboxConversation $conversation): InboxConversationPageResource
    {
        $threads = ListConversationThreads::execute($conversation)->paginate((int) config('app.pagination.default'));

        return new InboxConversationPageResource(ShowInboxConversation::execute($conversation), $threads);
    }
}
