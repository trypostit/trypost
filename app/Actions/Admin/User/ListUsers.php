<?php

declare(strict_types=1);

namespace App\Actions\Admin\User;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ListUsers
{
    /** @return Builder<User> */
    public static function execute(bool $onlyBlocked): Builder
    {
        return User::query()
            ->when($onlyBlocked, fn (Builder $query): Builder => $query->whereNotNull('users.blocked_at'))
            ->with(['account.plan', 'account.subscriptions', 'avatarMedia'])
            ->withCount('workspaces')
            ->latest()
            ->orderByDesc('id');
    }
}
