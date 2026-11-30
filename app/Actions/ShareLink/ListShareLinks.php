<?php

declare(strict_types=1);

namespace App\Actions\ShareLink;

use App\Models\ShareLink;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;

class ListShareLinks
{
    /**
     * @return Builder<ShareLink>
     */
    public static function execute(Workspace $workspace): Builder
    {
        return ShareLink::query()
            ->where('workspace_id', $workspace->id)
            ->with(['creator:id,name', 'socialAccounts'])
            ->latest()
            ->orderByDesc('id');
    }
}
