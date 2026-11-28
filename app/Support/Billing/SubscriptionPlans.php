<?php

declare(strict_types=1);

namespace App\Support\Billing;

use App\Enums\Billing\Interval;
use App\Models\Plan;

final class SubscriptionPlans
{
    private const string LEGACY = 'legacy';

    private const string LEGACY_NAME = 'Legacy';

    private const string UNKNOWN_INTERVAL = 'unknown';

    private const array MONTHS_PER_INTERVAL = ['day' => 12 / 365, 'week' => 12 / 52, 'month' => 1, 'year' => 12];

    /**
     * @return array{plan: string, name: string, interval: string}
     */
    public static function describe(?string $price): array
    {
        $known = data_get(self::byPrice(), (string) $price);

        if (filled($known)) {
            return $known;
        }

        return ['plan' => self::LEGACY, 'name' => self::LEGACY_NAME, 'interval' => self::UNKNOWN_INTERVAL];
    }

    public static function intervalOf(?string $price): ?Interval
    {
        return transform(data_get(self::byPrice(), [(string) $price, 'interval']), fn (string $interval): Interval => Interval::from($interval));
    }

    public static function monthsPerInvoice(?object $price): ?float
    {
        $months = data_get(self::MONTHS_PER_INTERVAL, (string) data_get($price, 'recurring.interval'));

        if (blank($months)) {
            return null;
        }

        return $months * (int) data_get($price, 'recurring.interval_count', 1);
    }

    /** @return array<string, array{plan: string, name: string, interval: string}> */
    private static function byPrice(): array
    {
        return once(fn (): array => Plan::query()
            ->get()
            ->flatMap(fn (Plan $plan): array => collect(Interval::cases())
                ->mapWithKeys(fn (Interval $interval): array => [
                    (string) $interval->priceIdFor($plan) => ['plan' => $plan->slug->value, 'name' => $plan->name, 'interval' => $interval->value],
                ])
                ->all())
            ->reject(fn (array $price, string $id): bool => blank($id))
            ->all());
    }
}
