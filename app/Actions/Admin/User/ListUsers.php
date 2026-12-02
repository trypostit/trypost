<?php

declare(strict_types=1);

namespace App\Actions\Admin\User;

use App\Enums\Admin\UserPlanFilter;
use App\Enums\Admin\UserStatusFilter;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ListUsers
{
    /** @return Builder<User> */
    public static function execute(UserStatusFilter $status, UserPlanFilter $plan, ?string $search = null): Builder
    {
        return $plan->apply($status->apply(User::query()))
            ->when(filled($search), fn (Builder $query): Builder => $query->search($search))
            ->with(['account.plan', 'account.subscriptions', 'avatarMedia'])
            ->withCount('workspaces')
            ->latest()
            ->orderByDesc('id');
    }
}
