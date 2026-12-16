<?php

declare(strict_types=1);

namespace App\Actions\Admin\Account;

use App\Dto\Admin\Account\AccountActivity;
use App\Dto\Analytics\DateRange;
use App\Enums\Post\CreatedVia;
use App\Models\Account;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CountAccountActivity
{
    /** Posts written in TryPost only; one account when `$accountId` is given, every account otherwise. */
    public static function execute(DateRange $range, ?string $accountId = null): AccountActivity
    {
        $previous = $range->previous();

        $accounts = Account::query()
            ->when($accountId, fn (Builder $one, string $id): Builder => $one->whereKey($id))
            ->withCount([
                'posts as sent_count' => fn (Builder $posts): Builder => $posts->createdInTryPost()->wentOutBetween($range->startsAt(), $range->endsAt()),
                'posts as previous_sent_count' => fn (Builder $posts): Builder => $posts->createdInTryPost()->wentOutBetween($previous->startsAt(), $previous->endsAt()),
                'posts as automated_count' => fn (Builder $posts): Builder => $posts->createdInTryPost()->wentOutBetween($range->startsAt(), $range->endsAt())->createdVia(CreatedVia::Api, CreatedVia::Mcp),
                'posts as failed_count' => fn (Builder $posts): Builder => $posts->createdInTryPost()->publicationRefusedBetween($range->startsAt(), $range->endsAt()),
                'socialAccounts as channels_count',
                'socialAccounts as disconnected_channels_count' => fn (Builder $channels): Builder => $channels->disconnected(),
            ])
            ->get(['accounts.id']);

        return new AccountActivity(
            sent: self::countsOf($accounts, 'sent_count'),
            previousSent: self::countsOf($accounts, 'previous_sent_count'),
            automated: self::countsOf($accounts, 'automated_count'),
            failed: self::countsOf($accounts, 'failed_count'),
            channels: $accounts
                ->toBase()
                ->filter(fn (Account $account): bool => $account->channels_count > 0)
                ->mapWithKeys(fn (Account $account): array => [$account->id => [
                    'total' => $account->channels_count,
                    'disconnected' => $account->disconnected_channels_count,
                ]]),
        );
    }

    /**
     * Only the accounts with a count above zero, so an account that did nothing has no key.
     *
     * @param  Collection<int, Account>  $accounts
     * @return Collection<string, int>
     */
    private static function countsOf(Collection $accounts, string $count): Collection
    {
        return $accounts->pluck($count, 'id')->filter();
    }
}
