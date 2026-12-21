<?php

declare(strict_types=1);

namespace App\Support\Billing;

use App\Models\Subscription;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Cashier;
use Stripe\Price;
use Stripe\StripeObject;
use Throwable;

/** A Stripe price never changes its amount, so a known one is kept for good. */
final class StripePriceAmounts
{
    public const int UNKNOWN_SECONDS = 60;

    private const string UNKNOWN = 'unknown';

    private const array MONTHS_PER_INTERVAL = ['day' => 12 / 365, 'week' => 12 / 52, 'month' => 1, 'year' => 12];

    public static function forSubscription(Subscription $subscription): ?float
    {
        if (blank($subscription->stripe_price)) {
            return null;
        }

        $price = self::price($subscription->stripe_price);

        if (blank($price)) {
            return null;
        }

        return self::invoicedCents(data_get($price, 'tiers'), max(1, (int) $subscription->quantity)) / data_get($price, 'months');
    }

    /**
     * What one subscription item is invoiced, in the price's own currency: a
     * flat price carries its unit amount, a tiered one (null unit amount) is
     * priced on its tiers.
     */
    public static function itemCents(?string $priceId, ?int $unitAmount, int $quantity): ?int
    {
        if (filled($unitAmount)) {
            return $unitAmount * $quantity;
        }

        if (blank($priceId)) {
            return null;
        }

        $price = self::price($priceId);

        if (blank($price)) {
            return null;
        }

        return (int) round(self::invoicedCents(data_get($price, 'tiers'), max(1, $quantity)));
    }

    public static function monthsPerInvoice(?object $price): ?float
    {
        $months = data_get(self::MONTHS_PER_INTERVAL, (string) data_get($price, 'recurring.interval'));

        if (blank($months)) {
            return null;
        }

        return $months * (int) data_get($price, 'recurring.interval_count', 1);
    }

    /** @param  Collection<array-key, Subscription>  $subscriptions */
    public static function totalMonthlyCents(Collection $subscriptions): int
    {
        return (int) round($subscriptions->sum(fn (Subscription $subscription): float => self::forSubscription($subscription) ?? 0.0));
    }

    public static function monthlyCents(string $priceId): ?float
    {
        $price = self::price($priceId);

        if (blank($price)) {
            return null;
        }

        return self::invoicedCents(data_get($price, 'tiers'), 1) / data_get($price, 'months');
    }

    /**
     * Every tier the quantity reaches is charged up to its own limit, as Stripe
     * bills a graduated price; a flat price is one tier without a limit.
     *
     * @param  list<array{up_to: ?int, unit_amount: int, flat_amount: int}>  $tiers
     */
    private static function invoicedCents(array $tiers, int $quantity): float
    {
        $cents = 0.0;
        $billed = 0;

        foreach ($tiers as $tier) {
            if ($billed >= $quantity) {
                break;
            }

            $upTo = min($quantity, data_get($tier, 'up_to') ?? $quantity);
            $cents += data_get($tier, 'flat_amount') + ($upTo - $billed) * data_get($tier, 'unit_amount');
            $billed = $upTo;
        }

        return $cents;
    }

    /**
     * @return array{months: float, tiers: list<array{up_to: ?int, unit_amount: int, flat_amount: int}>}|null
     */
    private static function price(string $priceId): ?array
    {
        return once(fn (): ?array => self::read($priceId));
    }

    /**
     * @return array{months: float, tiers: list<array{up_to: ?int, unit_amount: int, flat_amount: int}>}|null
     */
    private static function read(string $priceId): ?array
    {
        $key = "admin:stripe-price:{$priceId}";
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        if ($cached === self::UNKNOWN) {
            return null;
        }

        $price = self::fromStripe($priceId);

        if (blank($price)) {
            Cache::put($key, self::UNKNOWN, self::UNKNOWN_SECONDS);

            return null;
        }

        Cache::forever($key, $price);

        return $price;
    }

    /**
     * @return array{months: float, tiers: list<array{up_to: ?int, unit_amount: int, flat_amount: int}>}|null
     */
    private static function fromStripe(string $priceId): ?array
    {
        try {
            $price = Cashier::stripe()->prices->retrieve($priceId, ['expand' => ['tiers']]);
        } catch (Throwable) {
            return null;
        }

        $months = self::monthsPerInvoice($price);
        $tiers = self::tiers($price);

        if (blank($months) || blank($tiers)) {
            return null;
        }

        return ['months' => (float) $months, 'tiers' => $tiers];
    }

    /**
     * @return list<array{up_to: ?int, unit_amount: int, flat_amount: int}>
     */
    private static function tiers(Price $price): array
    {
        $tiers = data_get($price, 'tiers');

        if (filled($tiers)) {
            return collect($tiers)->map(fn (StripeObject $tier): array => [
                'up_to' => data_get($tier, 'up_to'),
                'unit_amount' => (int) data_get($tier, 'unit_amount', 0),
                'flat_amount' => (int) data_get($tier, 'flat_amount', 0),
            ])->values()->all();
        }

        $amount = data_get($price, 'unit_amount');

        if (! is_numeric($amount)) {
            return [];
        }

        return [['up_to' => null, 'unit_amount' => (int) $amount, 'flat_amount' => 0]];
    }
}
