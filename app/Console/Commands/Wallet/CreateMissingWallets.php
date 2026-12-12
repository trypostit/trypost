<?php

declare(strict_types=1);

namespace App\Console\Commands\Wallet;

use App\Actions\Wallet\CreateMissingWallets as CreateMissingWalletsAction;
use Illuminate\Console\Command;

class CreateMissingWallets extends Command
{
    protected $signature = 'wallets:create-missing';

    protected $description = 'Create the wallet of every account that has none';

    public function handle(CreateMissingWalletsAction $createMissingWallets): int
    {
        $created = $createMissingWallets->execute();

        $this->info("Created {$created} wallets.");

        return self::SUCCESS;
    }
}
