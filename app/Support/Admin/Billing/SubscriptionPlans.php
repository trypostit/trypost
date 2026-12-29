<?php

declare(strict_types=1);

namespace App\Support\Admin\Billing;

use App\Enums\Billing\Interval;
use App\Models\Plan;

final class SubscriptionPlans
{
    private const string LEGACY = 'legacy';

    private const string LEGACY_NAME = 'Unknown price';

    /**
     * @return array{plan: string, name: string, interval: string|null}
     */
    public static function describe(?string $price): array
    {
        $known = data_get(self::byPrice(), (string) $price);

        if (filled($known)) {
            return $known;
        }

        return ['plan' => self::LEGACY, 'name' => self::LEGACY_NAME, 'interval' => null];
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
