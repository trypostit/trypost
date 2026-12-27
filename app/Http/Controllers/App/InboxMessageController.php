<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Inbox\RetryOutboundInboxMessage;
use App\Http\Requests\App\Inbox\RetryInboxMessageRequest;
use App\Models\InboxMessage;
use Illuminate\Http\RedirectResponse;

class InboxMessageController extends Controller
{
    public function retry(RetryInboxMessageRequest $request, InboxMessage $message): RedirectResponse
    {
        RetryOutboundInboxMessage::execute($message, $request->user());

        return back();
    }
}
