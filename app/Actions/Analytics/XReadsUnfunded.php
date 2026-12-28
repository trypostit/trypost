<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Enums\Wallet\Operation;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Publications\XPublicationCollector;

class XReadsUnfunded
{
    public function __construct(private HasPendingXHistory $hasPendingXHistory) {}

    public function execute(SocialAccount $account): bool
    {
        if (! $account->billsXReads()) {
            return false;
        }

        $wallet = $account->workspace->account->wallet;

        if ($this->hasPendingXHistory->execute($account)) {
            return ! $wallet->covers(Operation::XPostRead, XPublicationCollector::MIN_PAGE_SIZE);
        }

        return ! $wallet->covers(Operation::XUserRead);
    }
}
