<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyChannelCount;
use App\Enums\Plan\Slug;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Jobs\PostHog\CaptureAccountEvent;
use App\Models\Account;
use App\Models\Plan;
use App\Models\SocialAccount;
use App\Models\Workspace;
use Illuminate\Support\Facades\Bus;
use Stripe\ApiRequestor;
use Tests\FakeStripeQuantityClient;

beforeEach(function (): void {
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

test('a new channel raises the quantity of the subscription item, the request Stripe accepts with a pending update', function (): void {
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

test('a card Stripe declines on a new channel refuses the channel, voids the invoice of the pending update and tracks nothing', function (): void {
    enablePostHog();
    Bus::fake([CaptureAccountEvent::class]);
    $stripe = new FakeStripeQuantityClient(quantity: 5, cardDeclines: true);
    ApiRequestor::setHttpClient($stripe);
    $account = perChannelAccountOnStripe(5);

    expect(fn () => app(ApplyChannelCount::class)->execute($account, 6))->toThrow(ChannelChargeRefused::class)
        ->and($account->subscription(Account::SUBSCRIPTION_NAME)->fresh()->quantity)->toBe(5)
        ->and(collect($stripe->requests)->pluck('path'))->toContain('invoices/in_pending/void');

    Bus::assertNotDispatched(CaptureAccountEvent::class);
});

function legacyAccountOnStripe(array $subscription = []): Account
{
    $account = Account::factory()->create(['plan_id' => Plan::where('slug', Slug::Socials)->value('id')]);
    $legacy = subscribeAccount($account, ['quantity' => 1, 'stripe_price' => 'price_socials', ...$subscription]);
    $legacy->items()->create([
        'stripe_id' => 'si_channels',
        'stripe_product' => 'prod_channels',
        'stripe_price' => 'price_socials',
        'quantity' => 1,
    ]);
    SocialAccount::factory()->count(31)->create(['workspace_id' => Workspace::factory()->create(['account_id' => $account->id])->id]);

    return $account->fresh();
}

test('moving a legacy plan swaps its price for the per-channel one on every channel and invoices it at once', function (): void {
    Plan::where('slug', Slug::Channels)->update(['stripe_monthly_price_id' => 'price_channels']);
    $stripe = new FakeStripeQuantityClient(quantity: 1, price: 'price_socials');
    ApiRequestor::setHttpClient($stripe);
    $account = legacyAccountOnStripe();

    app(ApplyChannelCount::class)->movePlan($account);

    $swap = collect($stripe->requests)->first(fn (array $request): bool => $request['method'] === 'post' && filled(data_get($request, 'params.items')));

    expect(data_get($swap, 'params'))->toMatchArray([
        'proration_behavior' => 'always_invoice',
        'payment_behavior' => 'error_if_incomplete',
    ])->and(collect(data_get($swap, 'params.items'))->firstWhere('price', 'price_channels'))->toMatchArray(['quantity' => 31])
        ->and(collect(data_get($swap, 'params.items'))->firstWhere('id', 'si_channels'))->toMatchArray(['deleted' => 'true'])
        ->and($account->fresh()->plan->slug)->toBe(Slug::Channels)
        ->and($account->subscription(Account::SUBSCRIPTION_NAME)->fresh()->quantity)->toBe(31);
});

test('a card Stripe declines on the move keeps the legacy plan', function (): void {
    Plan::where('slug', Slug::Channels)->update(['stripe_monthly_price_id' => 'price_channels']);
    ApiRequestor::setHttpClient(new FakeStripeQuantityClient(quantity: 1, cardDeclines: true, price: 'price_socials'));
    $account = legacyAccountOnStripe();

    expect(fn () => app(ApplyChannelCount::class)->movePlan($account))->toThrow(ChannelChargeRefused::class)
        ->and($account->fresh()->plan->slug)->toBe(Slug::Socials);
});

test('moving a yearly legacy plan the owner cancelled keeps it ending on the day it was paid until', function (): void {
    Plan::where('slug', Slug::Channels)->update(['stripe_monthly_price_id' => 'price_channels']);
    $stripe = new FakeStripeQuantityClient(quantity: 1, price: 'price_socials', cancelAtPeriodEnd: true);
    ApiRequestor::setHttpClient($stripe);
    $endsAt = now()->addMonthsNoOverflow(7)->startOfSecond();
    $account = legacyAccountOnStripe(['ends_at' => $endsAt]);

    app(ApplyChannelCount::class)->movePlan($account);

    $swap = collect($stripe->requests)->first(fn (array $request): bool => $request['method'] === 'post' && filled(data_get($request, 'params.items')));

    $cancellation = collect($stripe->requests)->last(fn (array $request): bool => $request['method'] === 'post' && filled(data_get($request, 'params.cancel_at')));

    expect(data_get($swap, 'params.cancel_at'))->toBeNull()
        ->and((int) data_get($cancellation, 'params.cancel_at'))->toBe($endsAt->getTimestamp())
        ->and(collect($stripe->requests)->search($cancellation))->toBeGreaterThan(collect($stripe->requests)->search($swap))
        ->and($account->subscription(Account::SUBSCRIPTION_NAME)->fresh()->ends_at->equalTo($endsAt))->toBeTrue();
});
