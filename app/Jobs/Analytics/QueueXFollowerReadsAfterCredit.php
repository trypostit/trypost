<?php

declare(strict_types=1);

namespace App\Jobs\Analytics;

use App\Actions\Analytics\QueueXFollowerReads;
use App\Models\Account;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class QueueXFollowerReadsAfterCredit implements ShouldBeUniqueUntilProcessing, ShouldQueue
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

    public function handle(QueueXFollowerReads $queueXFollowerReads): void
    {
        $account = Account::query()->find($this->accountId);

        if (blank($account)) {
            return;
        }

        $queueXFollowerReads->forAccount($account);
    }
}
