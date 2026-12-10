<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Models\Account;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Pagination\LengthAwarePaginator;

class ListWalletTransactions
{
    /**
     * @return LengthAwarePaginator<int, WalletTransaction>
     */
    public static function execute(Account $account): LengthAwarePaginator
    {
        return WalletTransaction::query()
            ->whereIn('wallet_id', Wallet::query()->select('id')->where('account_id', $account->id))
            ->with('chargeable')
            ->latest()
            ->orderByDesc('id')
            ->paginate((int) config('app.pagination.default'));
    }
}
