<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Models\Account;
use App\Models\Wallet;

class CreateMissingWallets
{
    public function execute(): int
    {
        $created = 0;

        Account::query()
            ->doesntHave('wallet')
            ->eachById(function (Account $account) use (&$created): void {
                $wallet = Wallet::query()->createOrFirst(['account_id' => $account->id]);

                if ($wallet->wasRecentlyCreated) {
                    $created++;
                }
            });

        return $created;
    }
}
