<?php

declare(strict_types=1);

namespace App\Enums\Admin;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

enum UserPlanFilter: string
{
    case Any = 'any';
    case WithPlan = 'with_plan';
    case NoPlan = 'no_plan';

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function apply(Builder $query): Builder
    {
        $hasPlan = fn (Builder $account): Builder => $account->whereNotNull('accounts.plan_id');

        return match ($this) {
            self::Any => $query,
            self::WithPlan => $query->whereHas('account', $hasPlan),
            self::NoPlan => $query->whereDoesntHave('account', $hasPlan),
        };
    }
}
