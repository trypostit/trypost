<?php

declare(strict_types=1);

namespace App\Support\Admin;

use App\Enums\Post\PublishStatus;
use App\Support\Math;
use Illuminate\Support\Collection;

/**
 * A sent post counts at `published_at`: later writes on its publication move
 * `publication_updated_at` and must not make an old post count as sent today.
 */
final class PublishOutcomes
{
    public const float ALARMING_FAILURE_RATE = 10.0;

    /**
     * @return list<PublishStatus>
     */
    public static function settledStatuses(): array
    {
        return [...PublishStatus::wentOutCases(), ...PublishStatus::refusedCases()];
    }

    public static function countingTimestamp(object $post): string
    {
        if (PublishStatus::tryFrom((string) data_get($post, 'publish_status'))?->isRefused() === true) {
            return (string) data_get($post, 'publication_updated_at');
        }

        return (string) data_get($post, 'published_at');
    }

    /**
     * @param  Collection<int, array{publish_status: string, total: int}>  $tallies
     * @return array{published: int, failed: int, failure_rate: float}
     */
    public static function tally(Collection $tallies): array
    {
        $failed = (int) $tallies->filter(fn (array $tally): bool => PublishStatus::tryFrom((string) data_get($tally, 'publish_status'))?->isRefused() === true)->sum('total');
        $total = (int) $tallies->sum('total');

        return [
            'published' => $total - $failed,
            'failed' => $failed,
            'failure_rate' => Math::percentage($failed, $total),
        ];
    }
}
