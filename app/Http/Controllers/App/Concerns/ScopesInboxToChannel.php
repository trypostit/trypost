<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Concerns;

use App\Dto\Inbox\InboxFilters;
use App\Enums\Inbox\InboxView;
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
    private function inboxRedirect(InboxView $view, array $parameters, InboxFilters $filters): RedirectResponse
    {
        $channelId = $filters->channels->ownPageChannelId;

        if (blank($channelId)) {
            return redirect()->route($this->inboxRoute($view), $parameters);
        }

        return redirect()->route($this->channelInboxRoute($view), ['account' => $channelId, ...Arr::except($parameters, ['channels'])]);
    }

    private function inboxRoute(InboxView $view): string
    {
        return match ($view) {
            InboxView::Post, InboxView::Messages => 'app.inbox.index',
            InboxView::List => 'app.inbox.list.index',
        };
    }

    private function channelInboxRoute(InboxView $view): string
    {
        return match ($view) {
            InboxView::Post, InboxView::Messages => 'app.channels.inbox',
            InboxView::List => 'app.channels.inbox.list',
        };
    }
}
