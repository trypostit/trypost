<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Models\Wallet;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CheckWalletBalance implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Wallet $wallet)
    {
        $this->onQueue('wallet');
    }

    public function handle(): void {}
}
