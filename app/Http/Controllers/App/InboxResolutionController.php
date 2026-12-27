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

        ResolveInboxMessages::execute(
            $user->currentWorkspace,
            $user,
            ResolveScope::from($request->validated('scope')),
            $request->message(),
            $request->conversation(),
            $request->channelIds(),
            $request->tab(),
        );

        return back();
    }

    public function destroy(DestroyInboxResolutionRequest $request, InboxMessage $message): RedirectResponse
    {
        UnresolveInboxMessage::execute($message);

        return back();
    }
}
