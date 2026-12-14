<?php

declare(strict_types=1);

namespace App\Services\Wallet;

use App\Enums\Billing\Currency;
use App\Exceptions\Wallet\ExchangeRateUnavailableException;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ApiErrorException;

/**
 * Stripe's live rate from dollars to another currency, from its FX Quotes API.
 * It is a preview the stable stripe-php has no service for, so it goes through
 * the SDK's raw request with the preview version (bump `STRIPE_VERSION` when
 * Stripe retires it). A quote with no lock costs nothing. Its `exchange_rate` takes Stripe's
 * conversion fee off, which a charge in the account's own currency never pays,
 * so the `base_rate` is read.
 */
final class ExchangeRate
{
    public const string STRIPE_VERSION = '2026-09-30.preview';

    private const int CACHE_MINUTES = 15;

    private const int UNAVAILABLE_SECONDS = 60;

    private const string UNAVAILABLE = 'unavailable';

    /**
     * How many units of the currency a dollar buys; null for dollars, which
     * need no rate.
     *
     * @throws ExchangeRateUnavailableException
     */
    public static function fromDollars(Currency $currency): ?float
    {
        if ($currency === Currency::Usd) {
            return null;
        }

        return self::current($currency);
    }

    public static function fromDollarsOrNull(Currency $currency): ?float
    {
        return rescue(fn (): ?float => self::fromDollars($currency), null, report: false);
    }

    /**
     * @throws ExchangeRateUnavailableException
     */
    private static function current(Currency $currency): float
    {
        $cacheKey = "wallet:exchange-rate:usd-{$currency->value}";
        $cached = Cache::get($cacheKey);

        if ($cached === self::UNAVAILABLE) {
            throw new ExchangeRateUnavailableException($currency);
        }

        if (filled($cached)) {
            return (float) $cached;
        }

        $rate = self::fetch($currency);

        if (blank($rate)) {
            Cache::put($cacheKey, self::UNAVAILABLE, now()->addSeconds(self::UNAVAILABLE_SECONDS));

            throw new ExchangeRateUnavailableException($currency);
        }

        Cache::put($cacheKey, $rate, now()->addMinutes(self::CACHE_MINUTES));

        return $rate;
    }

    private static function fetch(Currency $currency): ?float
    {
        try {
            $response = Cashier::stripe()->rawRequest('post', '/v1/fx_quotes', [
                'to_currency' => $currency->value,
                'from_currencies' => [Currency::Usd->value],
                'lock_duration' => 'none',
            ], ['stripe_version' => self::STRIPE_VERSION]);
        } catch (ApiErrorException) {
            return null;
        }

        $rate = (float) data_get($response->json, 'rates.usd.rate_details.base_rate');

        if (! $currency->isPlausibleRateFromDollars($rate)) {
            return null;
        }

        return $rate;
    }
}
