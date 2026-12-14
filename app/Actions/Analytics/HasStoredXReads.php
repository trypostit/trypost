<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsPublicationDailySnapshot;
use App\Models\SocialAccount;
use Illuminate\Database\Eloquent\Builder;

class HasStoredXReads
{
    public function execute(SocialAccount $account): bool
    {
        if (AnalyticsAccountDailySnapshot::query()->forProviderIdentity($account)->exists()) {
            return true;
        }

        return AnalyticsPublicationDailySnapshot::query()
            ->whereHas('publication', fn (Builder $publications): Builder => $publications->forProviderIdentity($account))
            ->exists();
    }
}
