<?php

declare(strict_types=1);

use App\Enums\Billing\Currency;
use App\Exceptions\Wallet\ExchangeRateUnavailableException;
use App\Services\Wallet\ExchangeRate;
use Illuminate\Support\Facades\Cache;

beforeEach(fn () => Cache::flush());

test('dollars need no rate and never ask Stripe', function (): void {
    fakeStripeFxQuote();

    expect(ExchangeRate::fromDollars(Currency::Usd))->toBeNull()
        ->and(ExchangeRate::fromDollarsOrNull(Currency::Usd))->toBeNull()
        ->and(stripeFxQuoteRequests())->toBeEmpty();
});

test('the quote asks Stripe for the currency it is for', function (): void {
    fakeStripeFxQuote(5.4321);

    expect(ExchangeRate::fromDollars(Currency::Brl))->toBe(5.4321)
        ->and(stripeFxQuoteRequests()->sole()['params'])->toMatchArray(['to_currency' => 'brl', 'from_currencies' => ['usd']]);
});

test('a quote that never reaches Stripe is no rate, and is not asked again for a minute', function (): void {
    $quote = fakeStripeFxQuote();
    $quote->unreachable = true;

    expect(fn () => ExchangeRate::fromDollars(Currency::Brl))->toThrow(ExchangeRateUnavailableException::class)
        ->and(ExchangeRate::fromDollarsOrNull(Currency::Brl))->toBeNull()
        ->and(stripeFxQuoteRequests())->toHaveCount(1);

    $quote->unreachable = false;
    $this->travel(2)->minutes();

    expect(ExchangeRate::fromDollars(Currency::Brl))->toBe(5.4321)
        ->and(stripeFxQuoteRequests())->toHaveCount(2);
});

test('a quote without a base rate is no rate', function (): void {
    fakeStripeFxQuote()->answer = ['id' => 'fxq_wallet', 'object' => 'fx_quote', 'rates' => ['usd' => ['exchange_rate' => 5.4]]];

    expect(fn () => ExchangeRate::fromDollars(Currency::Brl))->toThrow(ExchangeRateUnavailableException::class);
});

test('the rate is asked again once its 15 minutes in the cache are over', function (): void {
    $quote = fakeStripeFxQuote(5.4321);

    $first = ExchangeRate::fromDollars(Currency::Brl);
    $quote->rate = 5.6789;
    $this->travel(14)->minutes();
    $cached = ExchangeRate::fromDollars(Currency::Brl);
    $this->travel(2)->minutes();
    $renewed = ExchangeRate::fromDollars(Currency::Brl);

    expect([$first, $cached, $renewed])->toBe([5.4321, 5.4321, 5.6789])
        ->and(stripeFxQuoteRequests())->toHaveCount(2);
});

test('a rate outside 1 to 20 reais is no rate', function (float $baseRate): void {
    fakeStripeFxQuote($baseRate);

    expect(fn () => ExchangeRate::fromDollars(Currency::Brl))->toThrow(ExchangeRateUnavailableException::class);
})->with([0.18, 0.99, 20.01]);

test('a rate of 1 or 20 reais is accepted', function (float $baseRate): void {
    fakeStripeFxQuote($baseRate);

    expect(ExchangeRate::fromDollars(Currency::Brl))->toBe($baseRate);
})->with([1.0, 20.0]);
