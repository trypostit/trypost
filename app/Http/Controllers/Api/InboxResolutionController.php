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

        $resolved = match ($request->scope()) {
            ResolveScope::Message => ResolveInboxMessages::message($user, $request->message()),
            ResolveScope::Thread => ResolveInboxMessages::thread($user, $request->message()),
            ResolveScope::Conversation => ResolveInboxMessages::conversation($user, $request->conversation()),
            ResolveScope::All => ResolveInboxMessages::all($user->currentWorkspace, $user, $request->tab(), $request->channelIds()),
            ResolveScope::Older => ResolveInboxMessages::older($user->currentWorkspace, $user, $request->tab(), $request->channelIds()),
        };

        return new InboxResolutionResource($resolved);
    }

    public function destroy(DestroyInboxResolutionRequest $request, InboxMessage $message): InboxMessageResource
    {
        return new InboxMessageResource(UnresolveInboxMessage::execute($message));
    }
}
