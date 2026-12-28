<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Models\InboxCannedResponse;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;

class ListInboxCannedResponses
{
    /**
     * @return Builder<InboxCannedResponse>
     */
    public static function execute(Workspace $workspace, ?string $search = null): Builder
    {
        return $workspace->inboxCannedResponses()
            ->getQuery()
            ->when(filled($search), fn (Builder $query) => $query->where(fn (Builder $matches) => $matches
                ->whereLike('name', "%{$search}%")
                ->orWhereLike('content', "%{$search}%")))
            ->latest()
            ->orderByDesc('id');
    }
}
