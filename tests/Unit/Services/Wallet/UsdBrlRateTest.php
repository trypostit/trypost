<?php

declare(strict_types=1);

use App\Exceptions\Wallet\ExchangeRateUnavailableException;
use App\Services\Wallet\UsdBrlRate;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Cashier\Cashier;

beforeEach(function (): void {
    Cache::flush();
    config(['cashier.secret' => 'sk_test_fake']);
});

test('a quote that never reaches Stripe is no rate, and is not asked again for a minute', function () {
    $attempts = 0;
    Http::fake([Cashier::$apiBaseUrl.'/v1/fx_quotes' => function () use (&$attempts): never {
        $attempts++;

        throw new ConnectionException('Timed out');
    }]);

    expect(fn () => UsdBrlRate::current())->toThrow(ExchangeRateUnavailableException::class)
        ->and(UsdBrlRate::currentOrNull())->toBeNull()
        ->and($attempts)->toBe(1);
});

test('a quote without a base rate is no rate', function () {
    Http::fake([Cashier::$apiBaseUrl.'/v1/fx_quotes' => Http::response(['id' => 'fxq_wallet', 'object' => 'fx_quote', 'rates' => ['usd' => ['exchange_rate' => 5.4]]])]);

    expect(fn () => UsdBrlRate::current())->toThrow(ExchangeRateUnavailableException::class);
});

test('the rate is asked again once its 15 minutes in the cache are over', function () {
    $quote = fakeStripeFxQuote(5.4321);

    $first = UsdBrlRate::current();
    $quote->usdBrlRate = 5.6789;
    $this->travel(14)->minutes();
    $cached = UsdBrlRate::current();
    $this->travel(2)->minutes();
    $renewed = UsdBrlRate::current();

    expect([$first, $cached, $renewed])->toBe([5.4321, 5.4321, 5.6789]);
    Http::assertSentCount(2);
});

test('a rate outside 1 to 20 reais is no rate', function (float $baseRate) {
    fakeStripeFxQuote($baseRate);

    expect(fn () => UsdBrlRate::current())->toThrow(ExchangeRateUnavailableException::class);
})->with([0.18, 0.99, 20.01]);

test('a rate of 1 or 20 reais is accepted', function (float $baseRate) {
    fakeStripeFxQuote($baseRate);

    expect(UsdBrlRate::current())->toBe($baseRate);
})->with([1.0, 20.0]);
