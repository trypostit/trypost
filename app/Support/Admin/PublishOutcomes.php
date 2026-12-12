<?php

declare(strict_types=1);

namespace App\Support\Admin;

use App\Enums\Post\PublishStatus;
use App\Support\Math;
use Illuminate\Support\Collection;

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
        if (self::isRefused(data_get($post, 'publish_status'))) {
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
        $failed = (int) $tallies->filter(fn (array $tally): bool => self::isRefused(data_get($tally, 'publish_status')))->sum('total');
        $total = (int) $tallies->sum('total');

        return [
            'published' => $total - $failed,
            'failed' => $failed,
            'failure_rate' => Math::percentage($failed, $total),
        ];
    }

    private static function isRefused(?string $publishStatus): bool
    {
        return PublishStatus::tryFrom((string) $publishStatus)?->isRefused() === true;
    }
}
