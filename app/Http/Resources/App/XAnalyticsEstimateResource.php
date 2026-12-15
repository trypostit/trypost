<?php

declare(strict_types=1);

namespace App\Http\Resources\App;

use App\Enums\Analytics\SyncCollector;
use App\Enums\Wallet\Operation;
use App\Models\AnalyticsSyncState;
use App\Models\SocialAccount;
use App\Support\Analytics\SyncCadence;
use App\Support\Wallet\Micros;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property SocialAccount $resource
 */
class XAnalyticsEstimateResource extends JsonResource
{
    private const int FIRST_METRICS_READ = 1;

    private const int READS_PER_IMPORTED_POST = 2;

    private const int FOLLOWER_READS_PER_MONTH = 30;

    /**
     * @return array{per_post: string, followers_per_month: string, history: array{count: int, cost: string}|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'per_post' => Micros::format(Operation::XPostRead->costMicros(count(SyncCadence::X_METRICS_DAYS) + self::FIRST_METRICS_READ)),
            'followers_per_month' => Micros::format(Operation::XUserRead->costMicros(self::FOLLOWER_READS_PER_MONTH)),
            'history' => $this->history(),
        ];
    }

    /**
     * @return array{count: int, cost: string}|null
     */
    private function history(): ?array
    {
        $isImported = AnalyticsSyncState::query()
            ->forIdentity($this->resource)
            ->forCollector(SyncCollector::PublicationBackfill)
            ->terminal()
            ->exists();

        if ($isImported) {
            return null;
        }

        $count = config()->integer('trypost.analytics.x_backfill_limit');

        return [
            'count' => $count,
            'cost' => Micros::format(Operation::XPostRead->costMicros($count * self::READS_PER_IMPORTED_POST)),
        ];
    }
}
