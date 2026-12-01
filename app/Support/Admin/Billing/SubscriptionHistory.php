<?php

declare(strict_types=1);

namespace App\Support\Admin\Billing;

use App\Dto\Analytics\DateRange;
use App\Models\Subscription;
use App\Support\Math;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * An ended subscription keeps its row with `ends_at`, so who was alive on a day is exact;
 * a trial abandoned before its first charge never paid and is left out.
 */
final readonly class SubscriptionHistory
{
    public const int ROLLING_DAYS = 30;

    /** @var Collection<int, Subscription> */
    public Collection $ended;

    /** @var list<int> Every start, as a sorted Unix timestamp, so a day's count is a binary search. */
    private array $starts;

    /** @var list<int> Every end, past or to come, sorted the same way. */
    private array $ends;

    /**
     * @param  Collection<int, Subscription>  $subscriptions
     */
    public function __construct(public Collection $subscriptions, public CarbonImmutable $now)
    {
        $this->ended = $subscriptions->filter(fn (Subscription $subscription): bool => $subscription->hasEndedAsOf($now));
        $this->starts = $subscriptions->map(fn (Subscription $subscription): int => $subscription->created_at->getTimestamp())->sort()->values()->all();
        $this->ends = $subscriptions
            ->filter(fn (Subscription $subscription): bool => filled($subscription->ends_at))
            ->map(fn (Subscription $subscription): int => $subscription->ends_at->getTimestamp())
            ->sort()
            ->values()
            ->all();
    }

    public static function read(): self
    {
        return new self(
            Subscription::query()
                ->billed()
                ->whereNot(fn (Builder $trial): Builder => $trial->endedInTrial())
                ->get(['id', 'account_id', 'type', 'stripe_status', 'stripe_price', 'quantity', 'trial_ends_at', 'ends_at', 'created_at']),
            CarbonImmutable::now('UTC'),
        );
    }

    /**
     * @return Collection<int, Subscription>
     */
    public function aliveAt(CarbonImmutable $moment): Collection
    {
        return $this->subscriptions->filter(fn (Subscription $subscription): bool => $subscription->isAliveAt($moment));
    }

    /** @return Collection<int, Subscription> */
    public function canceledIn(DateRange $range): Collection
    {
        return $this->ended->filter(fn (Subscription $subscription): bool => $subscription->ends_at->between($range->startsAt(), $range->endsAt()));
    }

    /**
     * A subscription that starts and ends inside the range counts on both
     * sides, so the rate never passes 100%.
     */
    public function churnRate(DateRange $range): float
    {
        return Math::percentage($this->canceledIn($range)->count(), $this->aliveBetween($range->startsAt(), $range->endsAt())->count());
    }

    /** @return Collection<int, Subscription> */
    private function aliveBetween(CarbonImmutable $from, CarbonImmutable $until): Collection
    {
        return $this->subscriptions->filter(fn (Subscription $subscription): bool => $subscription->created_at->lte($until)
            && (blank($subscription->ends_at) || $subscription->ends_at->gte($from)));
    }

    /** @return list<int> */
    public function aliveByDay(DateRange $range): array
    {
        return collect($range->calendarDays())
            ->map(function (string $day) use ($range): int {
                $moment = $this->closeOf($range, $day)->getTimestamp();

                return self::countUpTo($this->starts, $moment) - self::countUpTo($this->ends, $moment);
            })
            ->all();
    }

    /** @return list<int> */
    public function canceledByDay(DateRange $range): array
    {
        return $range->countsPerDay($this->canceledIn($range)->countBy(fn (Subscription $subscription): string => $range->localDate($subscription->ends_at)));
    }

    /** @return list<float> */
    public function churnRateByDay(DateRange $range): array
    {
        return collect($range->calendarDays())
            ->map(fn (string $day): float => $this->rollingChurn($this->closeOf($range, $day)))
            ->all();
    }

    /** Those that ended in the 30 days up to the moment, of those alive at any point in them. */
    private function rollingChurn(CarbonImmutable $moment): float
    {
        $until = $moment->getTimestamp();
        $from = $moment->subDays(self::ROLLING_DAYS)->getTimestamp();
        $left = self::countUpTo($this->ends, $until) - self::countUpTo($this->ends, $from);
        $alive = self::countUpTo($this->starts, $until) - self::countUpTo($this->ends, $from - 1);

        return Math::percentage($left, $alive);
    }

    /** A day is counted at its end, or now for a day still running. */
    private function closeOf(DateRange $range, string $day): CarbonImmutable
    {
        $end = CarbonImmutable::parse($day, $range->timezone)->endOfDay()->utc();

        if ($end->isAfter($this->now)) {
            return $this->now;
        }

        return $end;
    }

    /**
     * How many of the sorted timestamps are at or before the moment.
     *
     * @param  list<int>  $sorted
     */
    private static function countUpTo(array $sorted, int $moment): int
    {
        $low = 0;
        $high = count($sorted);

        while ($low < $high) {
            $middle = intdiv($low + $high, 2);

            if ($sorted[$middle] <= $moment) {
                $low = $middle + 1;

                continue;
            }

            $high = $middle;
        }

        return $low;
    }
}
