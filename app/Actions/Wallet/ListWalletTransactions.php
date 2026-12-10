<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Pagination\LengthAwarePaginator;

class ListWalletTransactions
{
    /**
     * @return LengthAwarePaginator<int, WalletTransaction>
     */
    public static function execute(Wallet $wallet): LengthAwarePaginator
    {
        return $wallet->transactions()
            ->with('chargeable')
            ->latest()
            ->paginate((int) config('app.pagination.default'));
    }
}
