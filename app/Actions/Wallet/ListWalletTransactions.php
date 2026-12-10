<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Models\Account;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class ListWalletTransactions
{
    private const int LATEST = 20;

    /**
     * @return Collection<int, WalletTransaction>
     */
    public static function latest(Account $account): Collection
    {
        return self::query($account)->limit(self::LATEST)->get();
    }

    /**
     * @return LengthAwarePaginator<int, WalletTransaction>
     */
    public static function execute(Account $account): LengthAwarePaginator
    {
        return self::query($account)->paginate((int) config('app.pagination.default'));
    }

    /**
     * @return Builder<WalletTransaction>
     */
    private static function query(Account $account): Builder
    {
        return WalletTransaction::query()
            ->whereIn('wallet_id', Wallet::query()->select('id')->where('account_id', $account->id))
            ->with('chargeable')
            ->latest()
            ->orderByDesc('id');
    }
}
