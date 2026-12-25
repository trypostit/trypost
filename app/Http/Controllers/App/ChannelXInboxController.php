<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Inbox\UpdateChannelXInbox;
use App\Http\Requests\App\Channel\UpdateChannelXInboxRequest;
use App\Models\SocialAccount;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

class ChannelXInboxController extends Controller
{
    public function update(UpdateChannelXInboxRequest $request, SocialAccount $account, UpdateChannelXInbox $updateChannelXInbox): RedirectResponse
    {
        $updateChannelXInbox->execute($account, $request->boolean('enabled'), $request->user());

        return back(Response::HTTP_SEE_OTHER);
    }
}
