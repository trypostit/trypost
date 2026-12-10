<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Enums\Billing\Currency;
use App\Exceptions\Wallet\ExchangeRateUnavailableException;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ApiErrorException;

/**
 * Stripe's live rate from dollars to reais, from its FX Quotes API, which is a
 * preview: stripe-php has no service for it, so it is asked through
 * `rawRequest()` with the preview version. A quote with no lock costs nothing.
 * Its `exchange_rate` takes Stripe's conversion fee off, which a charge in
 * reais on a Brazilian account never pays, so the `base_rate` is read.
 */
final class UsdBrlRate
{
    public const string STRIPE_VERSION = '2026-09-30.preview';

    private const string CACHE_KEY = 'wallet:usd-brl-rate';

    private const int CACHE_MINUTES = 15;

    /**
     * @throws ExchangeRateUnavailableException
     */
    public static function current(): float
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(self::CACHE_MINUTES), self::fetch(...));
    }

    public static function currentOrNull(): ?float
    {
        return rescue(self::current(...), null, report: false);
    }

    private static function fetch(): float
    {
        try {
            $response = Cashier::stripe()->rawRequest('post', '/v1/fx_quotes', [
                'to_currency' => Currency::Brl->value,
                'from_currencies' => [Currency::Usd->value],
                'lock_duration' => 'none',
            ], ['stripe_version' => self::STRIPE_VERSION]);
        } catch (ApiErrorException $exception) {
            throw new ExchangeRateUnavailableException($exception);
        }

        $rate = (float) data_get($response->json, 'rates.usd.rate_details.base_rate');

        if ($rate <= 0) {
            throw new ExchangeRateUnavailableException;
        }

        return $rate;
    }
}
