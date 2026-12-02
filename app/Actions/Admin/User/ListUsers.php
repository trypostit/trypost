<?php

declare(strict_types=1);

namespace App\Actions\Admin\User;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ListUsers
{
    /** @return Builder<User> */
    public static function execute(bool $onlyBlocked, ?string $search = null): Builder
    {
        return User::query()
            ->when($onlyBlocked, fn (Builder $query): Builder => $query->whereNotNull('users.blocked_at'))
            ->when($search, fn (Builder $query, string $term): Builder => $query->search($term))
            ->with(['account.plan', 'account.subscriptions', 'avatarMedia'])
            ->withCount('workspaces')
            ->latest()
            ->orderByDesc('id');
    }
}
