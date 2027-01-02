<?php

declare(strict_types=1);

use App\Actions\Admin\Billing\BuildSubscriptionChurn;
use App\Actions\Admin\Billing\BuildSubscriptionOverview;
use App\Actions\Admin\Billing\ListSubscriptions;
use App\Dto\Analytics\DateRange;
use App\Enums\Plan\Slug;
use App\Http\Resources\Admin\SubscriptionResource;
use App\Models\Offer;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Admin\Billing\StripeNetMrr;
use App\Support\Admin\Billing\SubscriptionHistory;
use App\Support\Math;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;
use Stripe\ApiRequestor;
use Stripe\Subscription as StripeSubscription;

beforeEach(function (): void {
    $this->admin = admin();
    $this->now = CarbonImmutable::now('UTC')->startOfDay()->addHours(12);
    $this->travelTo($this->now);
    Plan::query()->where('slug', Slug::Socials)->update(['stripe_monthly_price_id' => 'price_socials_monthly', 'stripe_yearly_price_id' => 'price_socials_yearly']);
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

function adminSubscriptionFor(string $name, array $attributes = []): Subscription
{
    $slug = str($name)->slug();
    $user = User::factory()->create(['name' => $name, 'email' => "{$slug}@example.test"]);

    return subscribeAccount($user->account, ['stripe_price' => 'price_socials_monthly', ...$attributes]);
}

test('counts subscriptions alive per day, new and canceled ones, churn and list-price MRR', function (): void {
    $old = adminSubscriptionFor('Old', ['created_at' => $this->now->subDays(20)]);
    $leaver = adminSubscriptionFor('Leaver', ['stripe_status' => 'canceled', 'ends_at' => $this->now->subDays(2), 'created_at' => $this->now->subDays(20)]);
    $cancelling = adminSubscriptionFor('Cancelling', ['ends_at' => $this->now->addDays(5), 'created_at' => $this->now->subDays(3)]);
    adminSubscriptionFor('Unknown price', ['stripe_price' => 'price_gone', 'stripe_status' => 'past_due']);
    adminSubscriptionFor('Never paid', ['stripe_status' => 'incomplete']);
    fakeStripeReads(['price_socials_monthly' => [1900, 'month'], 'price_gone' => [1200, 'month']]);

    $overview = BuildSubscriptionOverview::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read());

    expect($overview['now'])->toMatchArray(['alive' => 3, 'active' => 1, 'past_due' => 1, 'cancelling' => 1])
        ->and($overview['period'])->toMatchArray(['new' => 2, 'canceled' => 1, 'alive_at_start' => 2, 'churn_rate' => 25.0])
        ->and($overview['alive_by_day'][0])->toBe(2)
        ->and($overview['alive_by_day'][6])->toBe(3)
        ->and(array_sum($overview['canceled_by_day']))->toBe(1)
        ->and($overview['mrr'])->toBe(['cents' => 5000, 'unpriced' => 0])
        ->and($overview['at_risk'])->toBe(['past_due' => 1, 'past_due_cents' => 1200, 'cancelling' => 1, 'cancelling_cents' => 1900])
        ->and($overview['period']['alive_at_end'])->toBe(3)
        ->and($overview['net_by_day'][6])->toBe(1)
        ->and(collect($overview['plans'])->pluck('interval', 'name')->all())->toMatchArray(['Socials' => 'monthly', 'Unknown price' => null]);
});

test('an offer counts its redemptions and the accounts still subscribed', function (): void {
    $offer = Offer::factory()->create(['slug' => 'fm1']);
    $stayed = adminSubscriptionFor('Stayed');
    $left = adminSubscriptionFor('Left', ['stripe_status' => 'canceled', 'ends_at' => $this->now->subDay()]);
    $stayed->owner->offers()->attach($offer->id, ['claimed_at' => $this->now, 'redeemed_at' => $this->now]);
    $left->owner->offers()->attach($offer->id, ['claimed_at' => $this->now, 'redeemed_at' => $this->now]);

    $overview = BuildSubscriptionOverview::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read());

    expect($overview['offers'])->toBe([['slug' => 'fm1', 'redeemed' => 2, 'still_subscribed' => 1]]);
});

test('churn lists who left in the period, how long subscriptions lasted and retention by start month', function (): void {
    $leaver = adminSubscriptionFor('Leaver', ['stripe_status' => 'canceled', 'ends_at' => $this->now->subDays(2), 'created_at' => $this->now->subDays(40)]);
    adminSubscriptionFor('Stayer');

    $churn = BuildSubscriptionChurn::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read());

    expect($churn['cancellations'])->toHaveCount(1)
        ->and($churn['cancellations'][0])->toMatchArray(['user_name' => 'Leaver', 'lifetime_days' => 38])
        ->and(collect($churn['lifetimes'])->pluck('count', 'label')->all())->toMatchArray(['1 to 3 months' => 1])
        ->and(collect($churn['cohorts'])->sum('started'))->toBe(2);
});

test('retention counts accounts by their first month, and one cancelling at its period end as lost', function (): void {
    $stayer = adminSubscriptionFor('Stayer', ['created_at' => $this->now->subDays(3)]);
    adminSubscriptionFor('Switcher', ['stripe_status' => 'canceled', 'ends_at' => $this->now->subDay()]);
    $switcher = User::query()->where('name', 'Switcher')->first()->account;
    subscribeAccount($switcher, ['stripe_price' => 'price_socials_yearly']);
    adminSubscriptionFor('Leaving', ['ends_at' => $this->now->addDays(4)]);

    $churn = BuildSubscriptionChurn::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read());
    $cohorts = collect($churn['cohorts']);

    expect($cohorts->sum('started'))->toBe(3)
        ->and($cohorts->sum('alive'))->toBe(2);
});

test('the MRR after coupons takes off the discounts still running, a yearly price as a twelfth', function (): void {
    $now = CarbonImmutable::now('UTC');
    $subscription = StripeSubscription::constructFrom([
        'id' => 'sub_1',
        'object' => 'subscription',
        'items' => ['object' => 'list', 'data' => [
            ['id' => 'si_1', 'object' => 'subscription_item', 'quantity' => 1, 'price' => ['id' => 'price_y', 'object' => 'price', 'unit_amount' => 19000, 'recurring' => ['interval' => 'year', 'interval_count' => 1]]],
        ]],
        'discounts' => [
            ['id' => 'di_1', 'object' => 'discount', 'end' => null, 'coupon' => ['id' => 'HALF', 'object' => 'coupon', 'percent_off' => 50]],
            ['id' => 'di_2', 'object' => 'discount', 'end' => $now->subDay()->timestamp, 'coupon' => ['id' => 'OLD', 'object' => 'coupon', 'amount_off' => 1000]],
        ],
    ]);

    $monthly = StripeNetMrr::monthly($subscription, $now);

    expect(round($monthly['list'], 2))->toBe(round(19000 / 12, 2))
        ->and(round($monthly['net'], 2))->toBe(round(9500 / 12, 2));
});

test('the subscriptions table filters by where a subscription stands and searches its owner', function (): void {
    adminSubscriptionFor('Active Ann');
    adminSubscriptionFor('Cancelling Carl', ['ends_at' => $this->now->addDays(3)]);
    adminSubscriptionFor('Gone Gina', ['stripe_status' => 'canceled', 'ends_at' => $this->now->subDay()]);

    $this->actingAs($this->admin)
        ->get(route('admin.billing.subscriptions.index', ['tab' => 'subscriptions', 'status' => 'cancelling']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/billing/subscriptions/Index')
            ->has('subscriptions.data', 1)
            ->where('subscriptions.data.0.user_name', 'Cancelling Carl')
            ->where('subscriptions.data.0.state', 'cancelling')
            ->where('subscriptions.data.0.plan.name', 'Socials'),
        );

    $this->actingAs($this->admin)
        ->get(route('admin.billing.subscriptions.index', ['search' => 'gina']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('subscriptions.data', 1)
            ->where('subscriptions.data.0.state', 'canceled'),
        );
});

test('the subscriptions table merges the next page by id', function (): void {
    adminSubscriptionFor('Active Ann');

    $page = $this->actingAs($this->admin)->get(route('admin.billing.subscriptions.index'))->viewData('page');

    expect(data_get($page, 'matchPropsOn'))->toContain('subscriptions.data.id');
});

test('searching a lone zero finds the owners whose name holds it', function (): void {
    adminSubscriptionFor('Active Ann');
    adminSubscriptionFor('Agent 007');

    $this->actingAs($this->admin)
        ->get(route('admin.billing.subscriptions.index', ['search' => '0']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('subscriptions.data', 1)
            ->where('subscriptions.data.0.user_name', 'Agent 007')
            ->where('statusCounts.all', 1),
        );
});

test('a subscription is in All and at most one other group; an unpaid one without an end is in All only', function (): void {
    adminSubscriptionFor('Active Ann');
    adminSubscriptionFor('Unpaid Uma', ['stripe_status' => 'unpaid']);
    adminSubscriptionFor('Late Leo', ['stripe_status' => 'past_due', 'ends_at' => $this->now->addDays(3)]);
    adminSubscriptionFor('Late Lia', ['stripe_status' => 'past_due']);
    adminSubscriptionFor('Gone Gina', ['stripe_status' => 'canceled', 'ends_at' => $this->now->subDay()]);

    $now = BuildSubscriptionOverview::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read())['now'];

    expect($now)->toMatchArray(['alive' => 4, 'active' => 1, 'past_due' => 1, 'cancelling' => 1])
        ->and($now['active'] + $now['past_due'] + $now['trialing'] + $now['cancelling'])->toBe($now['alive'] - 1);

    $this->actingAs($this->admin)
        ->get(route('admin.billing.subscriptions.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('statusCounts', ['all' => 5, 'active' => 1, 'cancelling' => 1, 'past_due' => 1, 'trialing' => 0, 'canceled' => 1]),
        );
});

test('churn sums up the period, and the overview draws its daily cancellations and rolling rate', function (): void {
    $leaver = adminSubscriptionFor('Leaver', ['stripe_status' => 'canceled', 'ends_at' => $this->now->subDays(2), 'created_at' => $this->now->subDays(40)]);
    $stayer = adminSubscriptionFor('Stayer', ['created_at' => $this->now->subDays(40)]);

    $range = new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC');
    $churn = BuildSubscriptionChurn::execute($range, SubscriptionHistory::read());
    $overview = BuildSubscriptionOverview::execute($range, SubscriptionHistory::read());

    expect($churn['summary'])->toMatchArray(['canceled' => 1, 'churn_rate' => 50.0, 'average_lifetime_days' => 38])
        ->and(array_sum($overview['canceled_by_day']))->toBe(1)
        ->and(end($overview['churn_rate_by_day']))->toBe(50.0);
});

test('churn lists every cancellation of the period, and counts how long only those lasted', function (): void {
    foreach (range(1, 55) as $number) {
        adminSubscriptionFor("Leaver {$number}", ['stripe_status' => 'canceled', 'created_at' => $this->now->subDays(40), 'ends_at' => $this->now->subDays(2)]);
    }
    adminSubscriptionFor('Left long ago', ['stripe_status' => 'canceled', 'created_at' => $this->now->subDays(400), 'ends_at' => $this->now->subDays(200)]);

    $churn = BuildSubscriptionChurn::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read());

    expect($churn['cancellations'])->toHaveCount(55)
        ->and(collect($churn['lifetimes'])->sum('count'))->toBe(55);
});

test('churn counts a subscription that started and ended in the period on both sides, so it never passes 100%', function (): void {
    adminSubscriptionFor('Stayer', ['created_at' => $this->now->subDays(40)]);
    foreach (['Quick one', 'Quick two', 'Quick three'] as $name) {
        adminSubscriptionFor($name, ['stripe_status' => 'canceled', 'created_at' => $this->now->subDays(5), 'ends_at' => $this->now->subDays(2)]);
    }

    $range = new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC');

    expect(BuildSubscriptionChurn::execute($range, SubscriptionHistory::read())['summary'])->toMatchArray(['canceled' => 3, 'churn_rate' => 75.0])
        ->and(end(BuildSubscriptionOverview::execute($range, SubscriptionHistory::read())['churn_rate_by_day']))->toBe(75.0);
});

test('churn loads right after the page when its tab is open, and only when asked for otherwise', function (array $query, array $deferred): void {
    $response = $this->actingAs($this->admin)
        ->get(route('admin.billing.subscriptions.index', $query))
        ->assertInertia(fn (AssertableInertia $page) => $page->missing('churn'));

    expect(data_get($response->viewData('page'), 'deferredProps.default'))->toBe($deferred);
})->with([
    'churn tab open' => [['tab' => 'churn'], ['netMrr', 'churn']],
    'another tab open' => [['tab' => 'growth'], ['netMrr']],
    'no tab in the URL' => [[], ['netMrr']],
]);

test('a user who is not an admin cannot see subscriptions', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.billing.subscriptions.index'))
        ->assertForbidden();
});

test('the overview carries the period before, to compare with', function (): void {
    $before = adminSubscriptionFor('Before', ['created_at' => $this->now->subDays(10)]);
    $leftBefore = adminSubscriptionFor('Left before', ['stripe_status' => 'canceled', 'ends_at' => $this->now->subDays(9), 'created_at' => $this->now->subDays(20)]);
    fakeStripeReads(['price_socials_monthly' => [1900, 'month']]);

    $previous = BuildSubscriptionOverview::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read())['previous'];

    expect($previous)->toMatchArray(['new' => 1, 'canceled' => 1, 'churn_rate' => 50.0, 'mrr_cents' => 1900]);
});

test('an unpaid subscription that is cancelling counts in neither the money nor the subscriptions at risk', function (): void {
    adminSubscriptionFor('Paying cancelling', ['ends_at' => $this->now->addDays(5), 'created_at' => $this->now->subDays(20)]);
    adminSubscriptionFor('Unpaid cancelling', ['stripe_status' => 'unpaid', 'ends_at' => $this->now->addDays(5), 'created_at' => $this->now->subDays(20)]);
    fakeStripeReads(['price_socials_monthly' => [1900, 'month']]);

    $overview = BuildSubscriptionOverview::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read());

    expect($overview['at_risk'])->toMatchArray(['cancelling' => 1, 'cancelling_cents' => 1900])
        ->and($overview['now']['cancelling'])->toBe(2);
});

test('the overview compares each figure with the period before, with no change against a past of zero', function (): void {
    adminSubscriptionFor('Before', ['created_at' => $this->now->subDays(10)]);
    adminSubscriptionFor('New', ['created_at' => $this->now->subDays(2)]);
    fakeStripeReads(['price_socials_monthly' => [1900, 'month']]);

    $changes = BuildSubscriptionOverview::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read())['changes'];

    expect($changes)->toBe(['mrr' => 100.0, 'alive' => 100.0, 'new' => 0.0, 'canceled' => null, 'churn_rate' => null]);
});

test('the MRR after coupons takes a fixed amount off once per invoice, however many items it has', function (): void {
    $now = CarbonImmutable::now('UTC');
    $subscription = StripeSubscription::constructFrom([
        'id' => 'sub_1',
        'object' => 'subscription',
        'items' => ['object' => 'list', 'data' => [
            ['id' => 'si_1', 'object' => 'subscription_item', 'quantity' => 1, 'price' => ['id' => 'price_a', 'object' => 'price', 'unit_amount' => 1900, 'recurring' => ['interval' => 'month', 'interval_count' => 1]]],
            ['id' => 'si_2', 'object' => 'subscription_item', 'quantity' => 2, 'price' => ['id' => 'price_b', 'object' => 'price', 'unit_amount' => 500, 'recurring' => ['interval' => 'month', 'interval_count' => 1]]],
        ]],
        'discounts' => [
            ['id' => 'di_1', 'object' => 'discount', 'end' => null, 'coupon' => ['id' => 'TEN', 'object' => 'coupon', 'amount_off' => 1000]],
        ],
    ]);

    $monthly = StripeNetMrr::monthly($subscription, $now);

    expect(round($monthly['list'], 2))->toBe(2900.0)
        ->and(round($monthly['net'], 2))->toBe(1900.0);
});

test('the MRR after coupons prices a per-channel subscription on its tiers and channels', function (): void {
    fakeStripeReads(['price_channels' => [null, 'month', 'tiers' => [
        ['up_to' => 5, 'unit_amount' => 0, 'flat_amount' => 1900],
        ['up_to' => 100, 'unit_amount' => 300],
        ['up_to' => null, 'unit_amount' => 100],
    ]]]);
    $subscription = StripeSubscription::constructFrom([
        'id' => 'sub_1',
        'object' => 'subscription',
        'items' => ['object' => 'list', 'data' => [
            ['id' => 'si_1', 'object' => 'subscription_item', 'quantity' => 7, 'price' => ['id' => 'price_channels', 'object' => 'price', 'unit_amount' => null, 'billing_scheme' => 'tiered', 'recurring' => ['interval' => 'month', 'interval_count' => 1]]],
        ]],
        'discounts' => [],
    ]);

    $monthly = StripeNetMrr::monthly($subscription, CarbonImmutable::now('UTC'));

    expect(round($monthly['list'], 2))->toBe(2500.0)
        ->and(round($monthly['net'], 2))->toBe(2500.0);
});

test('the MRR after coupons keeps a failed Stripe read a minute, so the page does not ask again at once', function (): void {
    $stripe = fakeStripeReads(down: true);

    expect(StripeNetMrr::read())->toHaveKey('error')
        ->and(StripeNetMrr::read())->toHaveKey('error')
        ->and($stripe->requests)->toBe(1);

    $this->travel(StripeNetMrr::ERROR_CACHE_SECONDS + 1)->seconds();
    StripeNetMrr::read();

    expect($stripe->requests)->toBe(2);
});

test('the MRR after coupons reads every paying subscription from Stripe', function (): void {
    $item = fn (int $amount): array => ['object' => 'list', 'data' => [
        ['id' => "si_{$amount}", 'object' => 'subscription_item', 'quantity' => 1, 'price' => ['id' => "price_{$amount}", 'object' => 'price', 'unit_amount' => $amount, 'recurring' => ['interval' => 'month', 'interval_count' => 1]]],
    ]];
    fakeStripeReads(subscriptions: [
        ['id' => 'sub_a', 'object' => 'subscription', 'status' => 'active', 'items' => $item(1900), 'discounts' => []],
        ['id' => 'sub_p', 'object' => 'subscription', 'status' => 'past_due', 'items' => $item(9900), 'discounts' => [
            ['id' => 'di_1', 'object' => 'discount', 'end' => null, 'coupon' => ['id' => 'HALF', 'object' => 'coupon', 'percent_off' => 50]],
        ]],
    ]);

    expect(StripeNetMrr::read())->toBe(['cents' => 6850]);
});

test('the overview counts a subscription on the day it started in the viewer\'s zone', function (): void {
    $today = $this->now->startOfDay();
    adminSubscriptionFor('Night owl', ['created_at' => $today->addHour()]);

    $saoPaulo = BuildSubscriptionOverview::execute(new DateRange(CarbonImmutable::parse($today->subDay()->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'America/Sao_Paulo'), SubscriptionHistory::read());
    $utc = BuildSubscriptionOverview::execute(new DateRange(CarbonImmutable::parse($today->subDay()->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read());

    expect($saoPaulo['new_by_day'])->toBe([1, 0])
        ->and($utc['new_by_day'])->toBe([0, 1]);
});

test('a subscription lists only the offers its account redeemed, not those it only claimed', function (): void {
    $redeemed = Offer::factory()->create(['slug' => 'fm1']);
    $claimed = Offer::factory()->create(['slug' => 'bf26']);
    $left = adminSubscriptionFor('Left', ['stripe_status' => 'canceled', 'ends_at' => $this->now->subDay()]);
    $left->owner->offers()->attach($redeemed->id, ['claimed_at' => $this->now->subMonth(), 'redeemed_at' => $this->now->subMonth()]);
    $left->owner->offers()->attach($claimed->id, ['claimed_at' => $this->now->subWeek(), 'redeemed_at' => null]);

    $churn = BuildSubscriptionChurn::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read());

    expect($churn['cancellations'][0]['offers'])->toBe(['fm1']);

    $this->actingAs($this->admin)
        ->get(route('admin.billing.subscriptions.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('subscriptions.data.0.offers', ['fm1']));
});

test('a canceled subscription in the churn list reads like a row of the subscriptions table, with how long it lasted', function (): void {
    $leaver = adminSubscriptionFor('Leaver', ['stripe_status' => 'canceled', 'ends_at' => $this->now->subDays(2), 'created_at' => $this->now->subDays(40)]);

    $row = BuildSubscriptionChurn::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read())['cancellations'][0];

    expect($row)->toMatchArray([
        ...SubscriptionResource::make($leaver->fresh())->resolve(),
        'state' => 'canceled',
        'ends_at' => $this->now->subDays(2)->toIso8601String(),
        'lifetime_days' => 38,
    ]);
});

test('each status filter lists exactly the subscriptions its count says, each in that state', function (string $status, int $count, ?string $state): void {
    adminSubscriptionFor('Active Ann');
    adminSubscriptionFor('Trial Tom', ['stripe_status' => 'trialing']);
    adminSubscriptionFor('Late Lia', ['stripe_status' => 'past_due']);
    adminSubscriptionFor('Late Leo', ['stripe_status' => 'past_due', 'ends_at' => $this->now->addDays(3)]);
    adminSubscriptionFor('Cancelling Carl', ['ends_at' => $this->now->addDays(3)]);
    adminSubscriptionFor('Gone Gina', ['stripe_status' => 'canceled', 'ends_at' => $this->now->subDay()]);
    adminSubscriptionFor('Unpaid Uma', ['stripe_status' => 'unpaid']);
    adminSubscriptionFor('Never Ned', ['stripe_status' => 'incomplete']);

    $this->actingAs($this->admin)
        ->get(route('admin.billing.subscriptions.index', ['status' => $status]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where("statusCounts.{$status}", $count)
            ->has('subscriptions.data', $count)
            ->where('subscriptions.data', fn (Collection $rows): bool => $state === null || $rows->every(fn (array $row): bool => $row['state'] === $state)),
        );
})->with([
    'all' => ['all', 7, null],
    'active' => ['active', 1, 'active'],
    'cancelling, a past due one with an end included' => ['cancelling', 2, 'cancelling'],
    'past due without an end only' => ['past_due', 1, 'past_due'],
    'trialing' => ['trialing', 1, 'trialing'],
    'canceled' => ['canceled', 1, 'canceled'],
]);

test('the status counts follow the search, and the filters keep every choice', function (): void {
    adminSubscriptionFor('Active Ann');
    adminSubscriptionFor('Cancelling Carl', ['ends_at' => $this->now->addDays(3)]);
    $today = now($this->admin->timezone);
    $filters = ['range' => 'custom', 'start' => $today->subDays(10)->toDateString(), 'end' => $today->toDateString(), 'status' => 'cancelling', 'search' => 'carl'];

    expect(ListSubscriptions::statusCounts('carl'))->toBe(['all' => 1, 'active' => 0, 'cancelling' => 1, 'past_due' => 0, 'trialing' => 0, 'canceled' => 0]);

    $this->actingAs($this->admin)
        ->get(route('admin.billing.subscriptions.index', $filters))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filters', $filters)
            ->where('statusCounts.all', 1)
            ->where('statusCounts.active', 0),
        );
});

test('a subscription in no status group sends no state, and its Stripe status apart', function (): void {
    adminSubscriptionFor('Unpaid Uma', ['stripe_status' => 'unpaid']);

    $this->actingAs($this->admin)
        ->get(route('admin.billing.subscriptions.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('subscriptions.data.0.state', null)
            ->where('subscriptions.data.0.stripe_status', 'unpaid'),
        );
});

test('a subscription that converted after its trial, and one still trialing, stay in the history', function (): void {
    adminSubscriptionFor('Converted', ['created_at' => $this->now->subDays(20), 'trial_ends_at' => $this->now->subDays(13)]);
    adminSubscriptionFor('Trialing', ['stripe_status' => 'trialing', 'trial_ends_at' => $this->now->addDays(3)]);
    adminSubscriptionFor('Abandoned trial', ['stripe_status' => 'canceled', 'created_at' => $this->now->subDays(20), 'trial_ends_at' => $this->now->subDays(13), 'ends_at' => $this->now->subDays(13)]);
    fakeStripeReads(['price_socials_monthly' => [1900, 'month']]);

    $overview = BuildSubscriptionOverview::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read());

    expect($overview['now'])->toMatchArray(['alive' => 2, 'active' => 1, 'trialing' => 1])
        ->and($overview['mrr']['cents'])->toBe(1900)
        ->and($overview['period']['canceled'])->toBe(0);
});

test('the daily series count every day like checking each subscription one by one, over a long range', function (string $timezone): void {
    $subscriptions = collect(range(0, 59))->map(function (int $index): Subscription {
        $createdAt = $this->now->subDays(200 - ($index * 3))->subHours($index % 7);

        return (new Subscription)->forceFill([
            'created_at' => $createdAt,
            'ends_at' => match ($index % 3) {
                0 => null,
                1 => $createdAt->addDays(10 + $index)->addHours($index % 5),
                2 => $this->now->addDays($index),
            },
        ]);
    })->push(
        (new Subscription)->forceFill(['created_at' => $this->now->subDays(2), 'ends_at' => $this->now->subDays(5)]),
        (new Subscription)->forceFill(['created_at' => $this->now->subDays(40), 'ends_at' => $this->now->subDays(SubscriptionHistory::ROLLING_DAYS)]),
        (new Subscription)->forceFill(['created_at' => $this->now->subDays(90), 'ends_at' => CarbonImmutable::parse($this->now->subDays(70)->toDateString(), $timezone)->endOfDay()->startOfSecond()->utc()]),
    );
    $history = new SubscriptionHistory($subscriptions, $this->now);
    $range = new DateRange(CarbonImmutable::parse($this->now->subDays(180)->toDateString(), $timezone), CarbonImmutable::parse($this->now->toDateString(), $timezone), timezone: $timezone);
    $closes = collect($range->calendarDays())->map(fn (string $day): CarbonImmutable => CarbonImmutable::parse($day, $timezone)->endOfDay()->utc()->min($this->now));
    $startOf = fn (Subscription $subscription): CarbonImmutable => $subscription->created_at->min($subscription->ends_at ?? $subscription->created_at);

    $alive = $closes->map(fn (CarbonImmutable $moment): int => $subscriptions->filter(fn (Subscription $subscription): bool => $subscription->isAliveAt($moment))->count())->all();
    $churn = $closes->map(function (CarbonImmutable $moment) use ($subscriptions, $startOf): float {
        $from = $moment->subDays(SubscriptionHistory::ROLLING_DAYS);
        $left = $subscriptions->filter(fn (Subscription $subscription): bool => filled($subscription->ends_at) && $subscription->ends_at->gt($from) && $subscription->ends_at->lte($moment))->count();
        $alive = $subscriptions->filter(fn (Subscription $subscription): bool => $startOf($subscription)->lte($moment) && (blank($subscription->ends_at) || $subscription->ends_at->gte($from)))->count();

        return Math::percentage($left, $alive);
    })->all();

    expect($history->aliveByDay($range))->toBe($alive)
        ->and($history->churnRateByDay($range))->toBe($churn);
})->with(['UTC', 'America/New_York']);

test('today counts a subscription ending later today as still alive, as Right now does', function (): void {
    adminSubscriptionFor('Leaving tonight', ['created_at' => $this->now->subDays(20), 'ends_at' => $this->now->addHours(3)]);
    fakeStripeReads(['price_socials_monthly' => [1900, 'month']]);

    $overview = BuildSubscriptionOverview::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read());

    expect($overview['period']['alive_at_end'])->toBe(1)
        ->and($overview['now']['alive'])->toBe(1);
});

test('the MRR before the period leaves out a subscription still trialing at the period start', function (): void {
    adminSubscriptionFor('Paying', ['created_at' => $this->now->subDays(20)]);
    adminSubscriptionFor('Trialing then', ['created_at' => $this->now->subDays(20), 'trial_ends_at' => $this->now->subDays(3)]);
    fakeStripeReads(['price_socials_monthly' => [1900, 'month']]);

    $previous = BuildSubscriptionOverview::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read())['previous'];

    expect($previous['mrr_cents'])->toBe(1900);
});

test('the list-price MRR counts a paying subscription whose price Stripe does not know as unpriced', function (): void {
    adminSubscriptionFor('Known');
    adminSubscriptionFor('Unknown', ['stripe_price' => 'price_not_in_stripe']);
    fakeStripeReads(['price_socials_monthly' => [1900, 'month']]);

    $overview = BuildSubscriptionOverview::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read());

    expect($overview['mrr'])->toBe(['cents' => 1900, 'unpriced' => 1]);
});

test('the MRR after coupons never goes below zero, and skips an item it cannot price', function (): void {
    $now = CarbonImmutable::now('UTC');
    $subscription = StripeSubscription::constructFrom([
        'id' => 'sub_1',
        'object' => 'subscription',
        'items' => ['object' => 'list', 'data' => [
            ['id' => 'si_1', 'object' => 'subscription_item', 'quantity' => 1, 'price' => ['id' => 'price_a', 'object' => 'price', 'unit_amount' => 1000, 'recurring' => ['interval' => 'month', 'interval_count' => 1]]],
            ['id' => 'si_2', 'object' => 'subscription_item', 'quantity' => 1, 'price' => ['id' => 'price_once', 'object' => 'price', 'unit_amount' => 700, 'recurring' => null]],
        ]],
        'discounts' => [
            ['id' => 'di_1', 'object' => 'discount', 'end' => null, 'coupon' => ['id' => 'BIG', 'object' => 'coupon', 'amount_off' => 5000]],
        ],
    ]);

    $monthly = StripeNetMrr::monthly($subscription, $now);

    expect(round($monthly['list'], 2))->toBe(1000.0)
        ->and(round($monthly['net'], 2))->toBe(0.0);
});

test('the MRR after coupons keeps a good Stripe read, so the next read asks Stripe nothing', function (): void {
    $stripe = fakeStripeReads(subscriptions: [
        ['id' => 'sub_a', 'object' => 'subscription', 'status' => 'active', 'items' => ['object' => 'list', 'data' => [
            ['id' => 'si_a', 'object' => 'subscription_item', 'quantity' => 1, 'price' => ['id' => 'price_a', 'object' => 'price', 'unit_amount' => 1900, 'recurring' => ['interval' => 'month', 'interval_count' => 1]]],
        ]], 'discounts' => []],
    ]);

    expect(StripeNetMrr::read())->toBe(['cents' => 1900]);
    $requests = $stripe->requests;

    expect(StripeNetMrr::read())->toBe(['cents' => 1900])
        ->and($stripe->requests)->toBe($requests);
});

test('the overview counts a cancellation on the day it happened in the viewer\'s zone', function (): void {
    $today = $this->now->startOfDay();
    adminSubscriptionFor('Night leaver', ['stripe_status' => 'canceled', 'created_at' => $this->now->subDays(40), 'ends_at' => $today->addHour()]);

    $saoPaulo = BuildSubscriptionOverview::execute(new DateRange(CarbonImmutable::parse($today->subDay()->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'America/Sao_Paulo'), SubscriptionHistory::read());
    $utc = BuildSubscriptionOverview::execute(new DateRange(CarbonImmutable::parse($today->subDay()->toDateString(), 'UTC'), CarbonImmutable::parse($today->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read());

    expect($saoPaulo['canceled_by_day'])->toBe([1, 0])
        ->and($saoPaulo['alive_by_day'])->toBe([0, 0])
        ->and($utc['canceled_by_day'])->toBe([0, 1])
        ->and($utc['alive_by_day'])->toBe([1, 0]);
});

test('the overview groups plans by plan and interval', function (): void {
    adminSubscriptionFor('Monthly Mo');
    adminSubscriptionFor('Yearly Yu', ['stripe_price' => 'price_socials_yearly']);

    $plans = BuildSubscriptionOverview::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read())['plans'];

    expect(collect($plans)->map(fn (array $plan): array => [$plan['plan'], $plan['interval'], $plan['count']])->sort()->values()->all())
        ->toBe([['socials', 'monthly', 1], ['socials', 'yearly', 1]]);
});

test('the overview leaves out an offer that was only claimed', function (): void {
    $offer = Offer::factory()->create(['slug' => 'bf26']);
    adminSubscriptionFor('Claimer')->owner->offers()->attach($offer->id, ['claimed_at' => $this->now, 'redeemed_at' => null]);

    $overview = BuildSubscriptionOverview::execute(new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC'), SubscriptionHistory::read());

    expect($overview['offers'])->toBe([]);
});

test('the search finds an owner by email, and never by a workspace member\'s name', function (): void {
    $owner = workspaceOwner(['name' => 'Olga Owner', 'email' => 'billing-desk@acme.test']);
    subscribeAccount($owner->account, ['stripe_price' => 'price_socials_monthly']);
    $member = User::factory()->create(['name' => 'Mallory Member', 'email' => 'mm@acme.test']);
    $owner->currentWorkspace->members()->attach($member, membershipPivot('member'));

    $this->actingAs($this->admin)
        ->get(route('admin.billing.subscriptions.index', ['tab' => 'subscriptions', 'search' => 'billing-desk']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('subscriptions.data', 1)
            ->where('subscriptions.data.0.user_name', 'Olga Owner'),
        );

    $this->actingAs($this->admin)
        ->get(route('admin.billing.subscriptions.index', ['tab' => 'subscriptions', 'search' => 'mallory']))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('subscriptions.data', 0));
});

test('a trial abandoned before its first charge is not churn', function (): void {
    adminSubscriptionFor('Stayer', ['created_at' => $this->now->subDays(20)]);
    adminSubscriptionFor('Paid then left', ['stripe_status' => 'canceled', 'ends_at' => $this->now->subDays(2), 'created_at' => $this->now->subDays(20)]);
    adminSubscriptionFor('Tried', ['stripe_status' => 'canceled', 'trial_ends_at' => $this->now->addDays(4), 'ends_at' => $this->now->subDay(), 'created_at' => $this->now->subDays(3)]);
    $range = new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC');

    $churn = BuildSubscriptionChurn::execute($range, SubscriptionHistory::read());

    expect($churn['summary'])->toMatchArray(['canceled' => 1, 'churn_rate' => 50.0]);
});

test('retention counts an account only while it still pays', function (): void {
    adminSubscriptionFor('Paying', ['created_at' => $this->now->subDays(40)]);
    adminSubscriptionFor('Unpaid', ['stripe_status' => 'unpaid', 'created_at' => $this->now->subDays(40)]);
    $range = new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC');

    $cohort = collect(BuildSubscriptionChurn::execute($range, SubscriptionHistory::read())['cohorts'])->sole();

    expect($cohort)->toMatchArray(['started' => 2, 'alive' => 1]);
});

test('the MRR before the period leaves out a subscription that is unpaid now, as the MRR of now does', function (): void {
    adminSubscriptionFor('Paying', ['created_at' => $this->now->subDays(20)]);
    adminSubscriptionFor('Unpaid', ['stripe_status' => 'unpaid', 'created_at' => $this->now->subDays(20)]);
    fakeStripeReads(['price_socials_monthly' => [1900, 'month']]);
    $range = new DateRange(CarbonImmutable::parse($this->now->subDays(6)->toDateString(), 'UTC'), CarbonImmutable::parse($this->now->toDateString(), 'UTC'), timezone: 'UTC');

    $overview = BuildSubscriptionOverview::execute($range, SubscriptionHistory::read());

    expect($overview['previous']['mrr_cents'])->toBe(1900)
        ->and($overview['mrr']['cents'])->toBe(1900);
});
