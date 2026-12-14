<?php

declare(strict_types=1);

namespace App\Console\Commands\Wallet;

use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\Wallet;
use Illuminate\Console\Command;

class CheckStaleWalletAutoTopUps extends Command
{
    protected $signature = 'wallets:check-stale-auto-top-ups';

    protected $description = 'Check again the wallets whose auto top-up has been pending too long';

    public function handle(): int
    {
        Wallet::query()
            ->withStaleAutoTopUp()
            ->eachById(fn (Wallet $wallet) => CheckWalletBalance::dispatch($wallet));

        return self::SUCCESS;
    }
}
