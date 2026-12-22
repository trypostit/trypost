<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Enums\Analytics\SyncCollector;
use App\Models\AnalyticsSyncState;
use App\Models\SocialAccount;
use App\Services\Analytics\Collectors\Publications\XPublicationCollector;

class HasPendingXHistory
{
    public function execute(SocialAccount $account): bool
    {
        $import = AnalyticsSyncState::query()
            ->forIdentity($account)
            ->forCollector(SyncCollector::PublicationBackfill)
            ->first();

        if (blank($import)) {
            return XPublicationCollector::backfillPageSize(0) > 0;
        }

        if ($import->isFinishedForGood()) {
            return false;
        }

        return XPublicationCollector::backfillPageSize($import->chargedBackfillReads()) > 0;
    }
}
