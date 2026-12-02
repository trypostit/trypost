<?php

declare(strict_types=1);

namespace App\Actions\Admin\User;

use App\Enums\Admin\UserStatusFilter;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ListUsers
{
    /** @return Builder<User> */
    public static function execute(UserStatusFilter $status, ?string $search = null): Builder
    {
        return $status->apply(User::query())
            ->when(filled($search), fn (Builder $query): Builder => $query->search($search))
            ->with(['account.plan', 'account.subscriptions', 'avatarMedia'])
            ->withCount('workspaces')
            ->latest()
            ->orderByDesc('id');
    }
}
