<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Enums\Wallet\Operation;
use App\Support\Analytics\SyncCadence;

final class XAnalyticsEstimate
{
    private const int FOLLOWER_READS_PER_MONTH = 30;

    /**
     * @return array{per_post: string, followers_per_month: string}
     */
    public static function toArray(): array
    {
        return [
            'per_post' => Micros::format(Operation::XPostRead->costMicros(count(SyncCadence::X_METRICS_DAYS) + 1)),
            'followers_per_month' => Micros::format(Operation::XUserRead->costMicros(self::FOLLOWER_READS_PER_MONTH)),
        ];
    }
}
