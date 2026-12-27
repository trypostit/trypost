<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Inbox\DeleteInboxReply;
use App\Actions\Inbox\ReplyToInboxMessage;
use App\Actions\Inbox\RetryInboxReply;
use App\Http\Requests\App\Inbox\DestroyInboxReplyRequest;
use App\Http\Requests\App\Inbox\RetryInboxReplyRequest;
use App\Http\Requests\App\Inbox\StoreInboxReplyRequest;
use App\Models\InboxMessage;
use Illuminate\Http\RedirectResponse;

class InboxReplyController extends Controller
{
    public function store(StoreInboxReplyRequest $request, InboxMessage $message): RedirectResponse
    {
        ReplyToInboxMessage::execute($message, $request->user(), $request->validated('text'));

        return back();
    }

    public function retry(RetryInboxReplyRequest $request, InboxMessage $message): RedirectResponse
    {
        RetryInboxReply::execute($message, $request->user());

        return back();
    }

    public function destroy(DestroyInboxReplyRequest $request, InboxMessage $message): RedirectResponse
    {
        DeleteInboxReply::execute($message);

        return back();
    }
}
