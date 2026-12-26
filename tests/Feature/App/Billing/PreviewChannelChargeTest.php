<?php

declare(strict_types=1);

use App\Actions\Billing\PreviewChannelCharge;
use App\Dto\Billing\ChannelCharge;
use App\Dto\Billing\ChannelPriceTier;
use App\Enums\Plan\Slug;
use App\Models\Account;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Number;
use Inertia\Testing\AssertableInertia;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Invoice;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiConnectionException;
use Stripe\Invoice as StripeInvoice;
use Stripe\Subscription as StripeSubscription;

beforeEach(function (): void {
    config(['trypost.self_hosted' => false]);

    Plan::where('slug', Slug::Channels)->update(['stripe_monthly_price_id' => 'price_channels']);
    Cashier::useSubscriptionModel(PreviewingChannelSubscription::class);
    PreviewingChannelSubscription::$previews = [];
    PreviewingChannelSubscription::$currency = 'usd';
    PreviewingChannelSubscription::$fails = false;
    PreviewingChannelSubscription::$pendingCredit = 0;
    PreviewingChannelSubscription::$discount = 0;
});

afterEach(function (): void {
    Cashier::useSubscriptionModel(Subscription::class);
    ApiRequestor::setHttpClient(null);
});

function previewAccount(Slug $slug): Account
{
    $account = Account::factory()->create([
        'plan_id' => Plan::where('slug', $slug)->value('id'),
    ]);
    $account->forceFill(['stripe_id' => 'cus_preview'])->save();
    subscribeAccount($account, ['quantity' => 5]);

    return $account->fresh();
}

function fakeChannelPrice(): void
{
    fakeStripeReads(['price_channels' => [null, 'month',
        'tiers' => [
            ['up_to' => 5, 'unit_amount' => 0, 'flat_amount' => 1900],
            ['up_to' => 100, 'unit_amount' => 300],
            ['up_to' => null, 'unit_amount' => 100],
        ],
        'currency_options' => ['brl' => ['tiers' => [
            ['up_to' => 5, 'unit_amount' => 0, 'flat_amount' => 9500],
            ['up_to' => 100, 'unit_amount' => 1500],
            ['up_to' => null, 'unit_amount' => 500],
        ]]],
    ]]);
}

test('the preview reads what is due now, the next monthly total and the tiers from Stripe', function (): void {
    fakeChannelPrice();

    $charge = app(PreviewChannelCharge::class)->execute(previewAccount(Slug::Channels), 7);

    expect($charge)->toEqual(new ChannelCharge(dueNow: '$4.50', monthly: '$25.00', tiers: [
        new ChannelPriceTier(from: 1, upTo: 5, price: '$19.00', flat: true, channels: 5, amount: '$19.00', unitPrice: '$3.80'),
        new ChannelPriceTier(from: 6, upTo: 100, price: '$3.00', flat: false, channels: 2, amount: '$6.00', unitPrice: '$3.00'),
        new ChannelPriceTier(from: 101, upTo: null, price: '$1.00', flat: false, channels: 0, amount: '$0.00', unitPrice: '$1.00'),
    ]))
        ->and(PreviewingChannelSubscription::$previews)->toBe([
            [['price_channels' => ['quantity' => 7]], StripeSubscription::PRORATION_BEHAVIOR_ALWAYS_INVOICE],
            [['price_channels' => ['quantity' => 7]], StripeSubscription::PRORATION_BEHAVIOR_NONE],
        ]);
});

test('the tiers follow the currency the subscription is invoiced in', function (): void {
    fakeChannelPrice();
    PreviewingChannelSubscription::$currency = 'brl';

    $charge = app(PreviewChannelCharge::class)->execute(previewAccount(Slug::Channels), 7);

    expect(collect($charge->tiers)->pluck('price')->all())->toBe([
        Number::currency(95, in: 'BRL', locale: app()->getLocale()),
        Number::currency(15, in: 'BRL', locale: app()->getLocale()),
        Number::currency(5, in: 'BRL', locale: app()->getLocale()),
    ]);
});

test('each tier counts the channels it bills and what they cost, zero for a tier it does not reach', function (int $channels, array $counts, array $amounts): void {
    fakeChannelPrice();

    $charge = app(PreviewChannelCharge::class)->execute(previewAccount(Slug::Channels), $channels);

    expect(collect($charge->tiers)->pluck('channels')->all())->toBe($counts)
        ->and(collect($charge->tiers)->pluck('amount')->all())->toBe($amounts);
})->with([
    'within the first five' => [3, [3, 0, 0], ['$19.00', '$0.00', '$0.00']],
    'thirty channels' => [30, [5, 25, 0], ['$19.00', '$75.00', '$0.00']],
    'past the hundredth' => [102, [5, 95, 2], ['$19.00', '$285.00', '$2.00']],
]);

test('a price without tiers in the subscription currency leaves the tiers out instead of showing them in another', function (): void {
    fakeStripeReads(['price_channels' => [null, 'month', 'tiers' => [
        ['up_to' => 5, 'unit_amount' => 0, 'flat_amount' => 1900],
        ['up_to' => null, 'unit_amount' => 300],
    ]]]);
    PreviewingChannelSubscription::$currency = 'brl';

    $charge = app(PreviewChannelCharge::class)->execute(previewAccount(Slug::Channels), 7);

    expect($charge->tiers)->toBe([])
        ->and($charge->monthly)->not->toBeEmpty();
});

test('a price Stripe cannot read leaves the tiers out', function (): void {
    fakeStripeReads(down: true);

    $charge = app(PreviewChannelCharge::class)->execute(previewAccount(Slug::Channels), 7);

    expect($charge->monthly)->toBe('$25.00')
        ->and($charge->tiers)->toBe([]);
});

test('a legacy account previews the move to the per-channel price', function (): void {
    app(PreviewChannelCharge::class)->execute(previewAccount(Slug::Socials), 31);

    expect(PreviewingChannelSubscription::$previews[0][0])->toBe(['price_channels' => ['quantity' => 31]]);
});

test('an account without a subscription has no preview', function (): void {
    $account = Account::factory()->create();

    expect(app(PreviewChannelCharge::class)->execute($account, 7))->toBeNull();
});

class PreviewingChannelSubscription extends Subscription
{
    protected $table = 'subscriptions';

    /**
     * @var list<array{0: array<string, array<string, int>>, 1: string}>
     */
    public static array $previews = [];

    public static string $currency = 'usd';

    public static bool $fails = false;

    public static int $pendingCredit = 0;

    public static int $discount = 0;

    public function getForeignKey(): string
    {
        return 'subscription_id';
    }

    public function previewInvoice(string|array $prices, array $options = []): ?Invoice
    {
        if (self::$fails) {
            throw ApiConnectionException::factory('Stripe is unreachable.');
        }

        self::$previews[] = [$prices, $this->prorationBehavior];

        if ($this->prorationBehavior !== StripeSubscription::PRORATION_BEHAVIOR_NONE) {
            return $this->previewWithLines(450, []);
        }

        $lines = [
            ['amount' => 1900, 'parent' => ['subscription_item_details' => ['proration' => false]], 'discount_amounts' => [['amount' => self::$discount]]],
            ['amount' => 600, 'parent' => ['subscription_item_details' => ['proration' => false]], 'discount_amounts' => []],
        ];

        if (self::$pendingCredit !== 0) {
            $lines[] = ['amount' => self::$pendingCredit, 'parent' => ['subscription_item_details' => ['proration' => true]], 'discount_amounts' => []];
        }

        return $this->previewWithLines(2500 - self::$discount + self::$pendingCredit, $lines);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function previewWithLines(int $amountDue, array $lines): Invoice
    {
        return new Invoice($this->owner, StripeInvoice::constructFrom([
            'id' => 'in_preview',
            'customer' => $this->owner->stripe_id,
            'currency' => self::$currency,
            'amount_due' => $amountDue,
            'total' => $amountDue,
            'lines' => ['object' => 'list', 'data' => $lines, 'has_more' => false],
        ]));
    }
}

test('the owner reads the preview for a channel count', function (): void {
    fakeChannelPrice();
    $account = previewAccount(Slug::Channels);
    $owner = User::factory()->create(['account_id' => $account->id]);
    $account->update(['owner_id' => $owner->id]);
    $workspace = Workspace::factory()->create(['account_id' => $account->id, 'user_id' => $owner->id]);
    $owner->update(['current_workspace_id' => $workspace->id]);

    $this->actingAs($owner->fresh())
        ->getJson(route('app.billing.channels.preview', ['channels' => 7]))
        ->assertOk()
        ->assertExactJson(['due_now' => '$4.50', 'monthly' => '$25.00', 'tiers' => [
            ['from' => 1, 'up_to' => 5, 'price' => '$19.00', 'flat' => true, 'channels' => 5, 'amount' => '$19.00', 'unit_price' => '$3.80'],
            ['from' => 6, 'up_to' => 100, 'price' => '$3.00', 'flat' => false, 'channels' => 2, 'amount' => '$6.00', 'unit_price' => '$3.00'],
            ['from' => 101, 'up_to' => null, 'price' => '$1.00', 'flat' => false, 'channels' => 0, 'amount' => '$0.00', 'unit_price' => '$1.00'],
        ]]);
});

test('the monthly total is the price of the channels after its discount, without the credits of earlier changes', function (): void {
    fakeChannelPrice();
    PreviewingChannelSubscription::$pendingCredit = -1000;
    PreviewingChannelSubscription::$discount = 500;

    $charge = app(PreviewChannelCharge::class)->execute(previewAccount(Slug::Channels), 7);

    expect($charge->monthly)->toBe('$20.00');
});

test('a preview Stripe cannot price is left out instead of failing', function (): void {
    PreviewingChannelSubscription::$fails = true;

    expect(app(PreviewChannelCharge::class)->execute(previewAccount(Slug::Channels), 7))->toBeNull();
});

test('the preview endpoint answers not found when Stripe cannot price it', function (): void {
    PreviewingChannelSubscription::$fails = true;
    $account = previewAccount(Slug::Channels);
    $owner = User::factory()->create(['account_id' => $account->id]);
    $account->update(['owner_id' => $owner->id]);
    $workspace = Workspace::factory()->create(['account_id' => $account->id, 'user_id' => $owner->id]);
    $owner->update(['current_workspace_id' => $workspace->id]);

    $this->actingAs($owner->fresh())
        ->getJson(route('app.billing.channels.preview', ['channels' => 7]))
        ->assertNotFound();
});

test('the billing page still opens without the monthly price when Stripe cannot price it', function (): void {
    PreviewingChannelSubscription::$fails = true;
    $account = previewAccount(Slug::Channels);
    $owner = User::factory()->create(['account_id' => $account->id]);
    $account->update(['owner_id' => $owner->id]);
    $workspace = Workspace::factory()->create(['account_id' => $account->id, 'user_id' => $owner->id]);
    $workspace->members()->attach($owner->id, membershipPivot('admin'));
    $owner->update(['current_workspace_id' => $workspace->id]);
    fakeStripeBilling($account);

    $this->actingAs($owner->fresh())
        ->get(route('app.billing.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->loadDeferredProps(
            fn (AssertableInertia $reload) => $reload->where('channelCharge', null),
        ));
});

test('a member cannot read the preview', function (): void {
    $account = previewAccount(Slug::Channels);
    $owner = User::factory()->create(['account_id' => $account->id]);
    $account->update(['owner_id' => $owner->id]);
    $workspace = Workspace::factory()->create(['account_id' => $account->id, 'user_id' => $owner->id]);
    $member = User::factory()->create(['account_id' => $account->id, 'current_workspace_id' => $workspace->id]);

    $this->actingAs($member)
        ->getJson(route('app.billing.channels.preview', ['channels' => 7]))
        ->assertForbidden();
});

test('the preview needs a channel count', function (): void {
    $account = previewAccount(Slug::Channels);
    $owner = User::factory()->create(['account_id' => $account->id]);
    $account->update(['owner_id' => $owner->id]);
    $workspace = Workspace::factory()->create(['account_id' => $account->id, 'user_id' => $owner->id]);
    $owner->update(['current_workspace_id' => $workspace->id]);

    $this->actingAs($owner->fresh())
        ->getJson(route('app.billing.channels.preview', ['channels' => 0]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('channels');
});

test('a self-hosted install has no price to preview, even with a subscription on record', function (): void {
    config(['trypost.self_hosted' => true]);

    expect(app(PreviewChannelCharge::class)->execute(previewAccount(Slug::Channels), 7))->toBeNull()
        ->and(PreviewingChannelSubscription::$previews)->toBe([]);
});
