<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Inbox\ResolveInboxMessages;
use App\Actions\Inbox\UnresolveInboxMessage;
use App\Enums\Inbox\ResolveScope;
use App\Http\Requests\App\Inbox\DestroyInboxResolutionRequest;
use App\Http\Requests\App\Inbox\StoreInboxResolutionRequest;
use App\Models\InboxMessage;
use Illuminate\Http\RedirectResponse;

class InboxResolutionController extends Controller
{
    public function store(StoreInboxResolutionRequest $request): RedirectResponse
    {
        $user = $request->user();

        match ($request->scope()) {
            ResolveScope::Message => ResolveInboxMessages::message($user, $request->message()),
            ResolveScope::Thread => ResolveInboxMessages::thread($user, $request->message()),
            ResolveScope::Conversation => ResolveInboxMessages::conversation($user, $request->conversation()),
            ResolveScope::All => ResolveInboxMessages::all($user->currentWorkspace, $user, $request->tab(), $request->channelIds()),
            ResolveScope::Older => ResolveInboxMessages::older($user->currentWorkspace, $user, $request->tab(), $request->channelIds()),
        };

        return back();
    }

    public function destroy(DestroyInboxResolutionRequest $request, InboxMessage $message): RedirectResponse
    {
        UnresolveInboxMessage::execute($message);

        return back();
    }
}
