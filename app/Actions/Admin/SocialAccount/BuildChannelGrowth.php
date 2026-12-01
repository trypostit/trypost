<?php

declare(strict_types=1);

namespace App\Actions\Admin\SocialAccount;

use App\Dto\Analytics\DateRange;
use App\Enums\SocialAccount\Platform;
use App\Models\SocialAccount;
use Illuminate\Support\Collection;

class BuildChannelGrowth
{
    /**
     * @return array{days: list<string>, by_network: array<string, list<int>>, total_by_day: list<int>, new_in_range: int, total_now: int}
     */
    public static function execute(DateRange $range): array
    {
        $days = $range->calendarDays();

        $connections = SocialAccount::query()
            ->whereBetween('created_at', [$range->startsAt(), $range->endsAt()])
            ->toBase()
            ->get(['platform', 'created_at'])
            ->map(fn (object $channel): array => [
                'network' => Platform::from((string) $channel->platform)->network(),
                'date' => $range->localDate($channel->created_at),
            ]);

        $totalBefore = SocialAccount::query()->where('created_at', '<', $range->startsAt())->count();

        return [
            'days' => $days,
            'total_by_day' => self::runningTotal($totalBefore, self::perDay($days, $connections->countBy('date'))),
            'by_network' => $connections
                ->groupBy('network')
                ->map(fn (Collection $networkConnections): array => self::perDay($days, $networkConnections->countBy('date')))
                ->sortByDesc(fn (array $perDay): int => (int) collect($perDay)->sum())
                ->all(),
            'new_in_range' => $connections->count(),
            'total_now' => SocialAccount::query()->count(),
        ];
    }

    /**
     * A count for each day of the range, zero on the days without one.
     *
     * @param  list<string>  $days
     * @param  Collection<string, int>  $countsByDate
     * @return list<int>
     */
    private static function perDay(array $days, Collection $countsByDate): array
    {
        return collect($days)
            ->map(fn (string $day): int => (int) $countsByDate->get($day, 0))
            ->all();
    }

    /**
     * @param  list<int>  $counts
     * @return list<int>
     */
    private static function runningTotal(int $total, array $counts): array
    {
        return collect($counts)
            ->map(function (int $count) use (&$total): int {
                $total += $count;

                return $total;
            })
            ->all();
    }
}
