<?php

declare(strict_types=1);

use App\Actions\Admin\Billing\BuildRevenue;
use App\Dto\Analytics\DateRange;
use App\Enums\Billing\Interval;
use App\Enums\Invoice\BillingReason;
use App\Enums\Plan\Slug;
use App\Models\Invoice;
use App\Models\Offer;
use App\Models\Plan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->now = CarbonImmutable::now('UTC')->startOfDay()->addHours(12);
    $this->travelTo($this->now);
    $this->admin = admin();
    $this->range = new DateRange($this->now->subDays(6), $this->now, timezone: 'UTC');
});

/** @return array<string, int> */
function revenueTotalsByKind(array $revenue): array
{
    return collect($revenue['kinds'])->mapWithKeys(fn (array $kind): array => [$kind['key'] => collect($kind['cents_by_day'])->sum()])->all();
}

test('splits what was paid into new subscriptions, renewals, plan changes, balance top-ups and other, in dollars', function (): void {
    Invoice::factory()->create(['stripe_subscription_id' => 'sub_old', 'paid_at' => $this->now->subMonths(2)]);
    Invoice::factory()->create(['stripe_subscription_id' => 'sub_old', 'paid_at' => $this->now->subDay()]);
    Invoice::factory()->create(['stripe_subscription_id' => 'sub_old', 'billing_reason' => BillingReason::SubscriptionUpdate, 'amount_paid_usd' => 500, 'paid_at' => $this->now->subDay()]);
    Invoice::factory()->inBrl(9900, 0.18)->create(['stripe_subscription_id' => 'sub_trial', 'paid_at' => $this->now->subDays(2), 'fee_usd' => 80]);
    Invoice::factory()->create(['stripe_subscription_id' => null, 'billing_reason' => BillingReason::Manual, 'amount_paid_usd' => 1000, 'paid_at' => $this->now]);
    Invoice::factory()->create(['amount_paid' => 0, 'amount_paid_usd' => 0, 'paid_at' => $this->now]);
    Invoice::factory()->wallet()->create(['paid_at' => $this->now]);

    $revenue = BuildRevenue::execute($this->range);

    expect(revenueTotalsByKind($revenue))->toBe(['new' => 1782, 'renewal' => 1900, 'plan_change' => 500, 'wallet' => 2500, 'other' => 1000])
        ->and($revenue['totals'])->toMatchArray(['gross_cents' => 7682, 'refunds_cents' => 0, 'net_cents' => 7682, 'fees_cents' => 80, 'payments' => 5, 'new_subscriptions' => 1])
        ->and(collect($revenue['plans'])->pluck('label'))->toContain('Balance top-up');
});

test('a subscription opened by a free invoice is new on its first paid one', function (): void {
    Invoice::factory()->create(['stripe_subscription_id' => 'sub_trial', 'billing_reason' => BillingReason::SubscriptionCreate, 'amount_paid' => 0, 'amount_paid_usd' => 0, 'paid_at' => $this->now->subDays(14)]);
    Invoice::factory()->create(['stripe_subscription_id' => 'sub_trial', 'paid_at' => $this->now]);

    $revenue = BuildRevenue::execute($this->range);

    expect(revenueTotalsByKind($revenue))->toMatchArray(['new' => 1900, 'renewal' => 0]);
});

test('payments are split by plan and interval, offer and country, the largest first', function (): void {
    $offer = Offer::factory()->create();
    $plan = Plan::query()->where('slug', Slug::Socials)->firstOrFail();
    Invoice::factory()->create(['plan_id' => $plan->id, 'interval' => Interval::Monthly, 'offer_id' => $offer->id, 'customer_country' => 'BR', 'amount_paid_usd' => 100]);
    Invoice::factory()->create(['amount_paid_usd' => 1900]);

    $revenue = BuildRevenue::execute($this->range);

    expect(collect($revenue['plans'])->pluck('label')->all())->toBe(['No plan', "{$plan->name} · monthly"])
        ->and(collect($revenue['offers'])->pluck('label')->all())->toBe(['No offer', $offer->slug])
        ->and(collect($revenue['countries'])->pluck('code')->all())->toBe([null, 'BR']);
});

test("a payment counts on the admin's own day", function (): void {
    Invoice::factory()->create(['paid_at' => $this->now->addDay()->startOfDay()->addHour()]);

    $revenue = BuildRevenue::execute(new DateRange($this->now->subDays(6), $this->now, timezone: 'America/Sao_Paulo'));

    expect($revenue['totals']['gross_cents'])->toBe(1900)
        ->and(collect($revenue['kinds'])->firstWhere('key', 'new')['cents_by_day'])->toBe([0, 0, 0, 0, 0, 0, 1900]);
});

test('a refund counts below zero on the day it was made, against the period before', function (): void {
    Invoice::factory()->create(['paid_at' => $this->now->subDays(10), 'stripe_subscription_id' => 'sub_a']);
    Invoice::factory()->refunded(1900)->create(['paid_at' => $this->now->subDays(9), 'stripe_subscription_id' => 'sub_b', 'refunded_at' => $this->now->subDay()]);
    Invoice::factory()->create(['paid_at' => $this->now, 'stripe_subscription_id' => 'sub_a']);

    $revenue = BuildRevenue::execute($this->range);

    expect($revenue['refunds_by_day'])->toBe([0, 0, 0, 0, 0, 1900, 0])
        ->and($revenue['totals'])->toMatchArray(['gross_cents' => 1900, 'refunds_cents' => 1900, 'net_cents' => 0])
        ->and($revenue['changes'])->toMatchArray(['gross_cents' => -50.0, 'refunds_cents' => null]);
});

test('the revenue page shows the chart and the breakdowns', function (): void {
    Invoice::factory()->create(['customer_country' => 'BR']);

    $this->actingAs($this->admin)
        ->get(route('admin.billing.revenue.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/billing/revenue/Index')
            ->has('revenue.kinds', 5)
            ->where('revenue.countries.0.code', 'BR')
            ->where('revenue.plans.0.label', 'No plan'));
});

test('a user who is not an admin cannot see the revenue', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.billing.revenue.index'))
        ->assertForbidden();
});
