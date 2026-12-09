<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Models\Wallet;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CheckWalletBalance implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public int $uniqueFor = 60;

    public function __construct(public Wallet $wallet)
    {
        $this->onQueue('wallet');
    }

    public function uniqueId(): string
    {
        return (string) $this->wallet->id;
    }

    public function handle(): void {}
}
