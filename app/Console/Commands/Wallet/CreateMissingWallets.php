<?php

declare(strict_types=1);

namespace App\Console\Commands\Wallet;

use App\Models\Account;
use App\Models\Wallet;
use Illuminate\Console\Command;

class CreateMissingWallets extends Command
{
    protected $signature = 'wallets:create-missing';

    protected $description = 'Create the wallet of every account that has none';

    public function handle(): int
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

        $this->info("Created {$created} wallets.");

        return self::SUCCESS;
    }
}
