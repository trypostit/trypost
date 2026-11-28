<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DatabaseSession
{
    /** @return Collection<int, object{id: string, ip_address: ?string, user_agent: ?string, last_activity: int}> */
    public static function listForUser(User $user, bool $activeOnly = false): Collection
    {
        if (! self::isDatabaseDriver()) {
            return collect();
        }

        return self::queryForUser($user)
            ->when($activeOnly, fn (Builder $query): Builder => $query
                ->where('last_activity', '>=', now()->subMinutes(config()->integer('session.lifetime'))->timestamp))
            ->latest('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']);
    }

    /** @return object{ip_address: ?string, user_agent: ?string, last_activity: int}|null */
    public static function lastForUser(User $user): ?object
    {
        if (! self::isDatabaseDriver()) {
            return null;
        }

        return self::queryForUser($user)
            ->latest('last_activity')
            ->first(['ip_address', 'user_agent', 'last_activity']);
    }

    public static function deleteForUser(User $user, ?string $exceptSessionId = null): void
    {
        if (! self::isDatabaseDriver()) {
            return;
        }

        self::queryForUser($user)
            ->when($exceptSessionId, fn (Builder $query, string $id): Builder => $query->where('id', '!=', $id))
            ->delete();
    }

    private static function isDatabaseDriver(): bool
    {
        return config('session.driver') === 'database';
    }

    private static function queryForUser(User $user): Builder
    {
        return DB::connection(config('session.connection'))
            ->table(config()->string('session.table'))
            ->where('user_id', $user->id);
    }
}
