<?php

declare(strict_types=1);

namespace App\Services\Wallet;

use App\Enums\Billing\Currency;
use App\Exceptions\Wallet\ExchangeRateUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Cashier\Cashier;

/**
 * Stripe's live rate from dollars to reais, from its FX Quotes API. It is a
 * preview that stripe-php has no service for, asked with the preview version
 * (bump `STRIPE_VERSION` when Stripe retires it) and a short timeout of its own,
 * since a Stripe call made through Cashier waits up to 80 seconds. A quote with
 * no lock costs nothing. Its `exchange_rate` takes Stripe's conversion fee off,
 * which a charge in reais on a Brazilian account never pays, so the `base_rate`
 * is read.
 */
final class UsdBrlRate
{
    public const string STRIPE_VERSION = '2026-09-30.preview';

    private const string CACHE_KEY = 'wallet:usd-brl-rate';

    private const int CACHE_MINUTES = 15;

    private const int UNAVAILABLE_SECONDS = 60;

    private const int TIMEOUT_SECONDS = 5;

    private const float LOWEST_PLAUSIBLE = 1.0;

    private const float HIGHEST_PLAUSIBLE = 20.0;

    private const string UNAVAILABLE = 'unavailable';

    /**
     * @throws ExchangeRateUnavailableException
     */
    public static function current(): float
    {
        $cached = Cache::get(self::CACHE_KEY);

        if ($cached === self::UNAVAILABLE) {
            throw new ExchangeRateUnavailableException;
        }

        if (filled($cached)) {
            return (float) $cached;
        }

        $rate = self::fetch();

        if (blank($rate)) {
            Cache::put(self::CACHE_KEY, self::UNAVAILABLE, now()->addSeconds(self::UNAVAILABLE_SECONDS));

            throw new ExchangeRateUnavailableException;
        }

        Cache::put(self::CACHE_KEY, $rate, now()->addMinutes(self::CACHE_MINUTES));

        return $rate;
    }

    public static function currentOrNull(): ?float
    {
        return rescue(self::current(...), null, report: false);
    }

    /**
     * @throws ExchangeRateUnavailableException
     */
    public static function for(Currency $currency): ?float
    {
        return match ($currency) {
            Currency::Usd => null,
            Currency::Brl => self::current(),
        };
    }

    private static function fetch(): ?float
    {
        try {
            $response = Http::withToken((string) config('cashier.secret'))
                ->withHeaders(['Stripe-Version' => self::STRIPE_VERSION])
                ->timeout(self::TIMEOUT_SECONDS)
                ->asForm()
                ->post(Cashier::$apiBaseUrl.'/v1/fx_quotes', [
                    'to_currency' => Currency::Brl->value,
                    'from_currencies' => [Currency::Usd->value],
                    'lock_duration' => 'none',
                ]);
        } catch (ConnectionException) {
            return null;
        }

        if ($response->failed()) {
            return null;
        }

        $rate = (float) $response->json('rates.usd.rate_details.base_rate');

        if ($rate < self::LOWEST_PLAUSIBLE || $rate > self::HIGHEST_PLAUSIBLE) {
            return null;
        }

        return $rate;
    }
}
