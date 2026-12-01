<?php

declare(strict_types=1);

namespace App\Actions\Admin\Account;

use App\Dto\Admin\Account\AccountActivity;
use App\Dto\Analytics\DateRange;
use App\Enums\Post\CreatedVia;
use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CountAccountActivity
{
    /** Posts written in TryPost only; one account when `$accountId` is given, every account otherwise. */
    public static function execute(DateRange $range, ?string $accountId = null): AccountActivity
    {
        $sentIn = fn (DateRange $period): Builder => Post::query()
            ->createdInTryPost()
            ->wentOutBetween($period->startsAt(), $period->endsAt())
            ->perAccount($accountId);

        return new AccountActivity(
            sent: self::totals($sentIn($range)->countPostsBy('workspaces.account_id')),
            previousSent: self::totals($sentIn($range->previous())->countPostsBy('workspaces.account_id')),
            automated: self::totals($sentIn($range)->createdVia(CreatedVia::Api, CreatedVia::Mcp)->countPostsBy('workspaces.account_id')),
            failed: self::totals(Post::query()
                ->createdInTryPost()
                ->publicationRefusedBetween($range->startsAt(), $range->endsAt())
                ->perAccount($accountId)
                ->countPostsBy('workspaces.account_id')),
            channels: self::channels(SocialAccount::query()
                ->perAccount($accountId)
                ->countChannelsBy('workspaces.account_id', 'social_accounts.status')),
        );
    }

    /**
     * The driver reads a count back as an int (MySQL) or a string (PostgreSQL), hence the union.
     *
     * @param  Builder<Post>  $counts
     * @return Collection<string, int>
     */
    private static function totals(Builder $counts): Collection
    {
        return $counts->toBase()->pluck('total', 'account_id')->map(fn (int|string $total): int => (int) $total);
    }

    /**
     * @param  Builder<SocialAccount>  $counts
     * @return Collection<string, array{total: int, disconnected: int}>
     */
    private static function channels(Builder $counts): Collection
    {
        return $counts->toBase()->get()->groupBy('account_id')->map(fn (Collection $statuses): array => [
            'total' => (int) $statuses->sum('total'),
            'disconnected' => (int) $statuses->whereIn('status', collect(SocialAccount::DISCONNECTED_STATUSES)->map->value)->sum('total'),
        ]);
    }
}
