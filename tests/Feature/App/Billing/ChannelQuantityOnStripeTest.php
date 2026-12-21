<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyChannelCount;
use App\Enums\Plan\Slug;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Models\Account;
use App\Models\Plan;
use Stripe\ApiRequestor;
use Tests\FakeStripeQuantityClient;

beforeEach(function () {
    config(['trypost.self_hosted' => false, 'cashier.secret' => 'sk_test_fake']);
});

function perChannelAccountOnStripe(int $quantity): Account
{
    $account = Account::factory()->create(['plan_id' => Plan::where('slug', Slug::Channels)->value('id')]);
    $subscription = subscribeAccount($account, ['quantity' => $quantity, 'stripe_price' => 'price_channels']);
    $subscription->items()->create([
        'stripe_id' => 'si_channels',
        'stripe_product' => 'prod_channels',
        'stripe_price' => 'price_channels',
        'quantity' => $quantity,
    ]);

    return $account->fresh();
}

test('a new channel raises the quantity of the subscription item, the request Stripe accepts with a pending update', function () {
    $stripe = new FakeStripeQuantityClient(quantity: 5);
    ApiRequestor::setHttpClient($stripe);
    $account = perChannelAccountOnStripe(5);

    app(ApplyChannelCount::class)->execute($account, 6);

    $itemUpdate = collect($stripe->requests)->firstWhere('path', 'subscription_items/si_channels');

    expect(data_get($itemUpdate, 'params'))->toMatchArray([
        'quantity' => 6,
        'payment_behavior' => 'pending_if_incomplete',
        'proration_behavior' => 'always_invoice',
    ])->and($account->subscription(Account::SUBSCRIPTION_NAME)->fresh()->quantity)->toBe(6);
});

test('a card Stripe declines on a new channel refuses the channel and voids the invoice of the pending update', function () {
    $stripe = new FakeStripeQuantityClient(quantity: 5, cardDeclines: true);
    ApiRequestor::setHttpClient($stripe);
    $account = perChannelAccountOnStripe(5);

    expect(fn () => app(ApplyChannelCount::class)->execute($account, 6))->toThrow(ChannelChargeRefused::class)
        ->and($account->subscription(Account::SUBSCRIPTION_NAME)->fresh()->quantity)->toBe(5)
        ->and(collect($stripe->requests)->pluck('path'))->toContain('invoices/in_pending/void');
});
