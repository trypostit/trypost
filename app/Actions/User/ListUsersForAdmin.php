<?php

declare(strict_types=1);

namespace App\Actions\User;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ListUsersForAdmin
{
    /** @return Builder<User> */
    public static function execute(?string $search, bool $onlyBlocked): Builder
    {
        return User::query()
            ->when($onlyBlocked, fn (Builder $query): Builder => $query->whereNotNull('users.blocked_at'))
            ->with(['account.plan', 'account.subscriptions', 'avatarMedia'])
            ->withCount('workspaces')
            ->when(filled($search), fn (Builder $query): Builder => $query->matching($search))
            ->latest()
            ->orderByDesc('id');
    }
}
