<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Concerns;

use App\Dto\Inbox\InboxFilters;
use App\Http\Requests\App\Inbox\IndexInboxRequest;
use App\Models\SocialAccount;
use App\Services\Inbox\InboxDrivers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

/**
 * A channel's own inbox (channels/{account}/inbox, like its publish and
 * insights pages) is the inbox with the channel held by the URL instead of
 * the channel filter, and every redirect stays under the channel.
 */
trait ScopesInboxToChannel
{
    use EnsuresChannelInCurrentWorkspace;

    private function channelFilters(IndexInboxRequest $request, SocialAccount $account): InboxFilters
    {
        $this->ensureCurrentWorkspace($request, $account);
        abort_unless(app(InboxDrivers::class)->isEnabled($account->platform), Response::HTTP_NOT_FOUND);

        return $request->filters()->onChannelPage($account->id);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function inboxRedirect(array $parameters, InboxFilters $filters): RedirectResponse
    {
        $channelId = $filters->channels->ownPageChannelId;

        if (blank($channelId)) {
            return redirect()->route('app.inbox.index', $parameters);
        }

        return redirect()->route('app.channels.inbox', ['account' => $channelId, ...Arr::except($parameters, ['channels'])]);
    }
}
