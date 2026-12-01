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

    /**
     * @param  Collection<int, Subscription>  $subscriptions
     */
    public function __construct(public Collection $subscriptions, public CarbonImmutable $now)
    {
        $this->ended = $subscriptions->filter(fn (Subscription $subscription): bool => $subscription->endedBy($now));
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
            ->map(fn (string $day): int => $this->aliveAt(self::endOfDay($range, $day))->count())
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
            ->map(fn (string $day): float => $this->rollingChurn(self::endOfDay($range, $day)))
            ->all();
    }

    private function rollingChurn(CarbonImmutable $moment): float
    {
        $from = $moment->subDays(self::ROLLING_DAYS);
        $left = $this->ended->filter(fn (Subscription $subscription): bool => $subscription->ends_at->gt($from) && $subscription->ends_at->lte($moment));

        return Math::percentage($left->count(), $this->aliveBetween($from, $moment)->count());
    }

    private static function endOfDay(DateRange $range, string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, $range->timezone)->endOfDay()->utc();
    }
}
