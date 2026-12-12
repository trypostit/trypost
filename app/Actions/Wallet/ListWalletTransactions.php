<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Models\Account;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Collection;

class ListWalletTransactions
{
    private const int LATEST = 20;

    /**
     * @return Collection<int, WalletTransaction>
     */
    public static function latest(Account $account): Collection
    {
        return WalletTransaction::query()
            ->whereIn('wallet_id', Wallet::query()->select('id')->where('account_id', $account->id))
            ->with('chargeable')
            ->latest()
            ->orderByDesc('id')
            ->limit(self::LATEST)
            ->get();
    }
}
