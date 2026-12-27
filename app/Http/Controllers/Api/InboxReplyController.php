<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Inbox\ReplyToInboxMessage;
use App\Actions\Inbox\RetryInboxReply;
use App\Http\Requests\Api\Inbox\RetryInboxReplyRequest;
use App\Http\Requests\Api\Inbox\StoreInboxReplyRequest;
use App\Http\Resources\Api\InboxMessageResource;
use App\Models\InboxMessage;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class InboxReplyController extends Controller
{
    public function store(StoreInboxReplyRequest $request, InboxMessage $message): JsonResponse
    {
        $reply = ReplyToInboxMessage::execute($message, $request->user(), $request->validated('text'));

        return (new InboxMessageResource($reply))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function retry(RetryInboxReplyRequest $request, InboxMessage $message): InboxMessageResource
    {
        return new InboxMessageResource(RetryInboxReply::execute($message, $request->user()));
    }
}
