<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Enums\Wallet\WalletOperation;
use App\Support\Analytics\SyncCadence;

final class XAnalyticsEstimate
{
    private const int FOLLOWER_READS_PER_MONTH = 30;

    /**
     * @return array{post: string, followers: string}
     */
    public static function toArray(): array
    {
        return [
            'post' => Micros::format(WalletOperation::XPostRead->costOf(count(SyncCadence::X_METRICS_DAYS) + 1)),
            'followers' => Micros::format(WalletOperation::XUserRead->costOf(self::FOLLOWER_READS_PER_MONTH)),
        ];
    }
}
