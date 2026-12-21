<?php

declare(strict_types=1);

namespace App\Actions\Admin\User;

use App\Enums\Admin\UserPlanFilter;
use App\Enums\Admin\UserStatusFilter;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ListUsers
{
    /** @return Builder<User> */
    public static function execute(UserStatusFilter $status, UserPlanFilter $plan, ?string $search = null): Builder
    {
        $users = User::query()
            ->when(filled($search), fn (Builder $query): Builder => $query->search($search))
            ->with(['account.plan', 'account.subscriptions', 'avatarMedia'])
            ->withCount('workspaces')
            ->latest()
            ->orderByDesc('id');

        return self::withPlan(self::withStatus($users, $status), $plan);
    }

    /**
     * @param  Builder<User>  $users
     * @return Builder<User>
     */
    private static function withStatus(Builder $users, UserStatusFilter $status): Builder
    {
        return match ($status) {
            UserStatusFilter::All => $users,
            UserStatusFilter::Active => $users->whereNull('users.blocked_at'),
            UserStatusFilter::Blocked => $users->whereNotNull('users.blocked_at'),
        };
    }

    /**
     * @param  Builder<User>  $users
     * @return Builder<User>
     */
    private static function withPlan(Builder $users, UserPlanFilter $plan): Builder
    {
        $hasPlan = fn (Builder $account): Builder => $account->whereNotNull('accounts.plan_id');

        return match ($plan) {
            UserPlanFilter::Any => $users,
            UserPlanFilter::WithPlan => $users->whereHas('account', $hasPlan),
            UserPlanFilter::NoPlan => $users->whereDoesntHave('account', $hasPlan),
            UserPlanFilter::MustReviewChannels => $users->whereHas('account', fn (Builder $account): Builder => $account
                ->whereHas('plan', fn (Builder $plan): Builder => $plan->where('bills_extra_channels', false))
                ->has('socialAccounts', '>', DB::raw('(select included_channels from plans where plans.id = accounts.plan_id)'))),
        };
    }
}
