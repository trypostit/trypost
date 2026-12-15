<?php

declare(strict_types=1);

namespace App\Jobs\Analytics;

use App\Actions\Analytics\QueueXReads;
use App\Models\Account;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class QueueXReadsAfterCredit implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function __construct(public string $accountId)
    {
        $this->onQueue('analytics');
    }

    public function uniqueId(): string
    {
        $today = CarbonImmutable::now('UTC')->toDateString();

        return "{$this->accountId}:{$today}";
    }

    public function handle(QueueXReads $queueXReads): void
    {
        $account = Account::query()->find($this->accountId);

        if (blank($account)) {
            return;
        }

        $queueXReads->forAccount($account);
    }
}
