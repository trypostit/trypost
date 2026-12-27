<?php

declare(strict_types=1);

namespace App\Console\Commands\Wallet;

use App\Models\XBilledResource;
use Illuminate\Console\Command;

class PruneXBilledResources extends Command
{
    private const int KEEP_DAYS = 2;

    protected $signature = 'wallets:prune-x-billed-resources';

    protected $description = 'Delete the records of X resources already billed once their day is past';

    public function handle(): int
    {
        XBilledResource::query()
            ->where('billed_on', '<', now('UTC')->subDays(self::KEEP_DAYS)->toDateString())
            ->delete();

        return self::SUCCESS;
    }
}
