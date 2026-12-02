<?php

declare(strict_types=1);

use App\Actions\Admin\Billing\BuildRevenue;
use App\Dto\Analytics\DateRange;
use App\Enums\Invoice\BillingReason;
use App\Models\Invoice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->now = CarbonImmutable::now('UTC')->startOfDay()->addHours(12);
    $this->travelTo($this->now);
    $this->admin = admin();
    $this->range = new DateRange($this->now->subDays(6), $this->now, timezone: 'UTC');
});

/** @return array<string, int> */
function revenueTotalsByKind(array $revenue): array
{
    return collect($revenue['kinds'])->mapWithKeys(fn (array $kind): array => [$kind['key'] => array_sum($kind['cents_by_day'])])->all();
}

test('splits what was paid into new subscriptions, renewals, plan changes and other, in dollars', function () {
    Invoice::factory()->create(['stripe_subscription_id' => 'sub_old', 'paid_at' => $this->now->subMonths(2)]);
    Invoice::factory()->create(['stripe_subscription_id' => 'sub_old', 'paid_at' => $this->now->subDay()]);
    Invoice::factory()->create(['stripe_subscription_id' => 'sub_old', 'billing_reason' => BillingReason::SubscriptionUpdate, 'amount_paid_usd' => 500, 'paid_at' => $this->now->subDay()]);
    Invoice::factory()->inBrl(9900, 0.18)->create(['stripe_subscription_id' => 'sub_trial', 'paid_at' => $this->now->subDays(2), 'fee_usd' => 80]);
    Invoice::factory()->create(['stripe_subscription_id' => null, 'billing_reason' => BillingReason::Manual, 'amount_paid_usd' => 1000, 'paid_at' => $this->now]);
    Invoice::factory()->create(['amount_paid' => 0, 'amount_paid_usd' => 0, 'paid_at' => $this->now]);

    $revenue = BuildRevenue::execute($this->range);

    expect(revenueTotalsByKind($revenue))->toBe(['new' => 1782, 'renewal' => 1900, 'plan_change' => 500, 'other' => 1000])
        ->and($revenue['totals'])->toMatchArray(['gross_cents' => 5182, 'refunds_cents' => 0, 'net_cents' => 5182, 'fees_cents' => 80, 'payments' => 4, 'new_subscriptions' => 1]);
});

test('a refund counts below zero on the day it was made, against the period before', function () {
    Invoice::factory()->create(['paid_at' => $this->now->subDays(10), 'stripe_subscription_id' => 'sub_a']);
    Invoice::factory()->refunded(1900)->create(['paid_at' => $this->now->subDays(9), 'stripe_subscription_id' => 'sub_b', 'refunded_at' => $this->now->subDay()]);
    Invoice::factory()->create(['paid_at' => $this->now, 'stripe_subscription_id' => 'sub_a']);

    $revenue = BuildRevenue::execute($this->range);

    expect($revenue['refunds_by_day'])->toBe([0, 0, 0, 0, 0, 1900, 0])
        ->and($revenue['totals'])->toMatchArray(['gross_cents' => 1900, 'refunds_cents' => 1900, 'net_cents' => 0])
        ->and($revenue['previous'])->toMatchArray(['gross_cents' => 3800, 'refunds_cents' => 0])
        ->and($revenue['changes']['gross_cents'])->toBe(-50.0);
});

test('the revenue page shows the chart and the breakdowns', function () {
    Invoice::factory()->create(['customer_country' => 'BR']);

    $this->actingAs($this->admin)
        ->get(route('admin.billing.revenue.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/billing/revenue/Index')
            ->has('revenue.kinds', 4)
            ->where('revenue.countries.0.label', 'BR')
            ->where('revenue.plans.0.label', 'No plan'));
});

test('a user who is not an admin cannot see the revenue', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.billing.revenue.index'))
        ->assertForbidden();
});
