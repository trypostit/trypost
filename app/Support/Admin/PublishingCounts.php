<?php

declare(strict_types=1);

namespace App\Support\Admin;

use App\Enums\Post\PublishStatus;
use App\Models\Post;
use App\Support\Admin\Percent;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A sent post counts at `published_at`: later writes on its publication move
 * `publication_updated_at` and must not make an old post count as sent today.
 */
final class PublishingCounts
{
    public const float ALARMING_FAILURE_RATE = 10.0;

    /**
     * @return list<PublishStatus>
     */
    public static function countedStatuses(): array
    {
        return [...PublishStatus::wentOutCases(), ...self::failedStatuses()];
    }

    /**
     * @param  Builder<Post>  $query
     * @param  list<PublishStatus>  $statuses
     * @return Builder<Post>
     */
    public static function countedBetween(Builder $query, CarbonInterface $from, CarbonInterface $until, array $statuses): Builder
    {
        $wentOut = collect($statuses)->filter(fn (PublishStatus $status): bool => $status->wentOut())->values()->all();
        $failed = collect($statuses)->filter(fn (PublishStatus $status): bool => collect(self::failedStatuses())->contains($status))->values()->all();

        return $query->where(fn (Builder $counted): Builder => $counted
            ->where(fn (Builder $sent): Builder => $sent
                ->whereIn('posts.publish_status', $wentOut)
                ->whereBetween('posts.published_at', [$from, $until]))
            ->orWhere(fn (Builder $refused): Builder => $refused
                ->whereIn('posts.publish_status', $failed)
                ->whereBetween('posts.publication_updated_at', [$from, $until])));
    }

    public static function countedAt(object $post): ?string
    {
        if (self::isFailed(PublishStatus::tryFrom((string) data_get($post, 'publish_status')))) {
            return data_get($post, 'publication_updated_at');
        }

        return data_get($post, 'published_at');
    }

    /**
     * @param  Collection<int, array{publish_status: string, total: int}>  $tallies
     * @return array{published: int, failed: int, failure_rate: float}
     */
    public static function of(Collection $tallies): array
    {
        $failed = (int) $tallies->filter(fn (array $tally): bool => self::isFailed(PublishStatus::tryFrom((string) data_get($tally, 'publish_status'))))->sum('total');
        $total = (int) $tallies->sum('total');

        return [
            'published' => $total - $failed,
            'failed' => $failed,
            'failure_rate' => Percent::of($failed, $total),
        ];
    }

    /** @return list<PublishStatus> */
    public static function failedStatuses(): array
    {
        return [PublishStatus::Failed, PublishStatus::Rejected];
    }

    private static function isFailed(?PublishStatus $publishStatus): bool
    {
        return collect(self::failedStatuses())->containsStrict($publishStatus);
    }
}
