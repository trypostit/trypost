<?php

declare(strict_types=1);

namespace App\Actions\Billing\Invoice;

use App\Models\Account;
use App\Models\Invoice;
use Illuminate\Pagination\LengthAwarePaginator;

class ListAccountPayments
{
    /**
     * @return LengthAwarePaginator<int, Invoice>
     */
    public static function execute(Account $account): LengthAwarePaginator
    {
        return Invoice::query()
            ->where('account_id', $account->id)
            ->paid()
            ->latest('paid_at')
            ->latest('id')
            ->paginate((int) config('app.pagination.default'));
    }
}
