<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Account;

class AccountObserver
{
    public function created(Account $account): void
    {
        $account->wallet()->create();
    }
}
