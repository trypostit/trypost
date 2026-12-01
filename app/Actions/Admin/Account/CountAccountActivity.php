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
        $previous = $range->previous();

        return new AccountActivity(
            sent: self::perAccount(Post::query()->createdInTryPost()->wentOutBetween($range->startsAt(), $range->endsAt()), $accountId),
            previousSent: self::perAccount(Post::query()->createdInTryPost()->wentOutBetween($previous->startsAt(), $previous->endsAt()), $accountId),
            automated: self::perAccount(Post::query()->createdInTryPost()->wentOutBetween($range->startsAt(), $range->endsAt())->createdVia(CreatedVia::Api, CreatedVia::Mcp), $accountId),
            failed: self::perAccount(Post::query()->createdInTryPost()->refusedBetween($range->startsAt(), $range->endsAt()), $accountId),
            channels: self::channels($accountId),
        );
    }

    /**
     * @param  Builder<Post>  $posts
     * @return Collection<string, int>
     */
    private static function perAccount(Builder $posts, ?string $accountId): Collection
    {
        return $posts
            ->join('workspaces', 'workspaces.id', '=', 'posts.workspace_id')
            ->when($accountId, fn (Builder $query, string $id): Builder => $query->where('workspaces.account_id', $id))
            ->countPostsBy('workspaces.account_id')
            ->toBase()
            ->pluck('total', 'account_id')
            ->map(fn (mixed $total): int => (int) $total);
    }

    /** @return Collection<string, array{total: int, broken: int}> */
    private static function channels(?string $accountId): Collection
    {
        $total = SocialAccount::query()
            ->join('workspaces', 'workspaces.id', '=', 'social_accounts.workspace_id')
            ->when($accountId, fn (Builder $query, string $id): Builder => $query->where('workspaces.account_id', $id))
            ->countChannelsBy('workspaces.account_id')
            ->toBase()
            ->pluck('total', 'account_id');

        $broken = SocialAccount::query()
            ->join('workspaces', 'workspaces.id', '=', 'social_accounts.workspace_id')
            ->when($accountId, fn (Builder $query, string $id): Builder => $query->where('workspaces.account_id', $id))
            ->disconnected()
            ->countChannelsBy('workspaces.account_id')
            ->toBase()
            ->pluck('total', 'account_id');

        return $total->map(fn (mixed $count, string $accountId): array => [
            'total' => (int) $count,
            'broken' => (int) $broken->get($accountId, 0),
        ]);
    }
}
