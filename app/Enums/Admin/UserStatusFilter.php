<?php

declare(strict_types=1);

namespace App\Enums\Admin;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

enum UserStatusFilter: string
{
    case All = 'all';
    case WithPlan = 'with_plan';
    case NoPlan = 'no_plan';
    case Blocked = 'blocked';

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function apply(Builder $query): Builder
    {
        $hasPlan = fn (Builder $account): Builder => $account->whereNotNull('accounts.plan_id');

        return match ($this) {
            self::All => $query,
            self::WithPlan => $query->whereHas('account', $hasPlan),
            self::NoPlan => $query->whereDoesntHave('account', $hasPlan),
            self::Blocked => $query->whereNotNull('users.blocked_at'),
        };
    }
}
