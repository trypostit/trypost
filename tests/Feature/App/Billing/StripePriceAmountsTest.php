<?php

declare(strict_types=1);

use App\Models\Subscription;
use App\Models\User;
use App\Support\Billing\StripePriceAmounts;
use Illuminate\Support\Once;
use Stripe\ApiRequestor;

afterEach(fn () => ApiRequestor::setHttpClient(null));

test('a price is worth its amount per month, whatever interval Stripe bills it on', function (array $price, float $monthly): void {
    fakeStripeReads(['price_any' => $price]);

    expect(round(StripePriceAmounts::forSubscription(new Subscription(['stripe_price' => 'price_any', 'quantity' => 1])), 2))->toBe($monthly);
})->with([
    'monthly' => [[1900, 'month'], 1900.0],
    'every three months' => [[5700, 'month', 3], 1900.0],
    'yearly' => [[19000, 'year'], round(19000 / 12, 2)],
    'weekly' => [[500, 'week'], round(500 * 52 / 12, 2)],
]);

test('a subscription is worth its price times its quantity', function (): void {
    fakeStripeReads(['price_any' => [1900, 'month']]);
    $subscription = subscribeAccount(User::factory()->create()->account, ['stripe_price' => 'price_any', 'quantity' => 3]);

    expect(StripePriceAmounts::forSubscription($subscription))->toBe(5700.0)
        ->and(StripePriceAmounts::forSubscription(new Subscription(['stripe_price' => null])))->toBeNull();
});

test('a subscription on a graduated price is worth each tier up to its quantity', function (int $quantity, float $monthly): void {
    fakeStripeReads(['price_channels' => [null, 'month', 'tiers' => [
        ['up_to' => 5, 'unit_amount' => 0, 'flat_amount' => 1900],
        ['up_to' => 100, 'unit_amount' => 300],
        ['up_to' => null, 'unit_amount' => 100],
    ]]]);
    $subscription = subscribeAccount(User::factory()->create()->account, ['stripe_price' => 'price_channels', 'quantity' => $quantity]);

    expect(StripePriceAmounts::forSubscription($subscription))->toBe($monthly);
})->with([
    'within the included channels' => [3, 1900.0],
    'at the included channels' => [5, 1900.0],
    'past them' => [12, 4000.0],
    'past the hundredth' => [102, 30600.0],
]);

test('a price is read from Stripe once and kept', function (): void {
    $stripe = fakeStripeReads(['price_any' => [1900, 'month']]);

    StripePriceAmounts::forSubscription(new Subscription(['stripe_price' => 'price_any', 'quantity' => 1]));
    StripePriceAmounts::forSubscription(new Subscription(['stripe_price' => 'price_any', 'quantity' => 1]));
    Once::flush();
    StripePriceAmounts::forSubscription(new Subscription(['stripe_price' => 'price_any', 'quantity' => 1]));

    expect($stripe->requests)->toBe(1);
});

test('a price Stripe cannot tell is unknown, and kept a minute before Stripe is asked again', function (): void {
    $stripe = fakeStripeReads(down: true);

    expect(StripePriceAmounts::forSubscription(new Subscription(['stripe_price' => 'price_any', 'quantity' => 1])))->toBeNull();

    Once::flush();
    StripePriceAmounts::forSubscription(new Subscription(['stripe_price' => 'price_any', 'quantity' => 1]));

    expect($stripe->requests)->toBe(1);

    $this->travel(StripePriceAmounts::UNKNOWN_SECONDS + 1)->seconds();
    Once::flush();
    StripePriceAmounts::forSubscription(new Subscription(['stripe_price' => 'price_any', 'quantity' => 1]));

    expect($stripe->requests)->toBe(2);
});
