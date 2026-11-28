<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Only the database session driver keeps sessions in a table; any other
 * driver has none to list or end.
 */
final class DatabaseSessions
{
    /** @return Collection<int, object{id: string, ip_address: ?string, user_agent: ?string, last_activity: int}> */
    public static function of(User $user): Collection
    {
        if (! self::kept()) {
            return collect();
        }

        return self::table($user)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']);
    }

    public static function forget(User $user, ?string $exceptId = null): void
    {
        if (! self::kept()) {
            return;
        }

        self::table($user)
            ->when($exceptId, fn (Builder $query, string $id): Builder => $query->where('id', '!=', $id))
            ->delete();
    }

    private static function kept(): bool
    {
        return config('session.driver') === 'database';
    }

    private static function table(User $user): Builder
    {
        return DB::table(config()->string('session.table'))->where('user_id', $user->id);
    }
}
