<?php

declare(strict_types=1);

namespace App\Support\Admin\Billing;

use App\Models\Subscription;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Cashier;
use Throwable;

/** A Stripe price never changes its amount, so a known one is kept for good. */
final class StripePriceAmounts
{
    public const int UNKNOWN_SECONDS = 60;

    private const string UNKNOWN = 'unknown';

    public static function forSubscription(Subscription $subscription): ?float
    {
        if (blank($subscription->stripe_price)) {
            return null;
        }

        $monthly = self::monthlyCents($subscription->stripe_price);

        if (blank($monthly)) {
            return null;
        }

        return $monthly * max(1, (int) $subscription->quantity);
    }

    /** @param  Collection<array-key, Subscription>  $subscriptions */
    public static function totalMonthlyCents(Collection $subscriptions): int
    {
        return (int) round($subscriptions->sum(fn (Subscription $subscription): float => self::forSubscription($subscription) ?? 0.0));
    }

    public static function monthlyCents(string $priceId): ?float
    {
        return once(fn (): ?float => self::read($priceId));
    }

    private static function read(string $priceId): ?float
    {
        $key = "admin:stripe-price-monthly:{$priceId}";
        $cached = Cache::get($key);

        if (is_numeric($cached)) {
            return (float) $cached;
        }

        if ($cached === self::UNKNOWN) {
            return null;
        }

        $monthly = self::fromStripe($priceId);

        if (blank($monthly)) {
            Cache::put($key, self::UNKNOWN, self::UNKNOWN_SECONDS);

            return null;
        }

        Cache::forever($key, $monthly);

        return $monthly;
    }

    private static function fromStripe(string $priceId): ?float
    {
        try {
            $price = Cashier::stripe()->prices->retrieve($priceId);
        } catch (Throwable) {
            return null;
        }

        $months = SubscriptionPlans::monthsPerInvoice($price);
        $amount = data_get($price, 'unit_amount');

        if (blank($months) || ! is_numeric($amount)) {
            return null;
        }

        return (float) $amount / $months;
    }
}
