<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Inbox\ResolveInboxMessages;
use App\Actions\Inbox\UnresolveInboxMessage;
use App\Enums\Inbox\ResolveScope;
use App\Http\Requests\Api\Inbox\DestroyInboxResolutionRequest;
use App\Http\Requests\Api\Inbox\StoreInboxResolutionRequest;
use App\Http\Resources\Api\InboxMessageResource;
use App\Http\Resources\Api\InboxResolutionResource;
use App\Models\InboxMessage;

class InboxResolutionController extends Controller
{
    public function store(StoreInboxResolutionRequest $request): InboxResolutionResource
    {
        $user = $request->user();

        $resolved = ResolveInboxMessages::execute(
            $user->currentWorkspace,
            $user,
            ResolveScope::from($request->validated('scope')),
            $request->message(),
            $request->conversation(),
            $request->channelIds(),
            $request->tab(),
        );

        return new InboxResolutionResource($resolved);
    }

    public function destroy(DestroyInboxResolutionRequest $request, InboxMessage $message): InboxMessageResource
    {
        return new InboxMessageResource(UnresolveInboxMessage::execute($message));
    }
}
