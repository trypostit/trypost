<?php

declare(strict_types=1);

namespace App\Actions\Admin\Wallet;

use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Collection;

class ListTransactions
{
    private const int LIMIT = 20;

    /**
     * @return Collection<int, WalletTransaction>
     */
    public static function latest(Wallet $wallet): Collection
    {
        return $wallet->transactions()
            ->with('chargeable', 'actor')
            ->latest()
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get();
    }
}
