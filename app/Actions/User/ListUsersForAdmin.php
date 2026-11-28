<?php

declare(strict_types=1);

namespace App\Actions\User;

use App\Enums\User\UserStatusFilter;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ListUsersForAdmin
{
    /** @return Builder<User> */
    public static function execute(?string $search, UserStatusFilter $status): Builder
    {
        return $status->apply(User::query())
            ->with(['account.plan', 'account.subscriptions', 'avatarMedia'])
            ->withCount('workspaces')
            ->when($search, fn (Builder $query, string $term): Builder => $query->matching($term))
            ->latest()
            ->orderByDesc('id');
    }
}
