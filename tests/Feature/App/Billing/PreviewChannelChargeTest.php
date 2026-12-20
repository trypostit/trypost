<?php

declare(strict_types=1);

use App\Actions\Billing\PreviewChannelCharge;
use App\Dto\Billing\ChannelCharge;
use App\Enums\Plan\Slug;
use App\Models\Account;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Invoice;
use Stripe\Invoice as StripeInvoice;

beforeEach(function () {
    config(['trypost.self_hosted' => false]);

    Plan::where('slug', Slug::Channels)->update(['stripe_monthly_price_id' => 'price_channels']);
    Cashier::useSubscriptionModel(PreviewingChannelSubscription::class);
    PreviewingChannelSubscription::$previews = [];
});

afterEach(function () {
    Cashier::useSubscriptionModel(Subscription::class);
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

test('the preview reads what is due now and the next monthly total from Stripe', function () {
    $charge = app(PreviewChannelCharge::class)->execute(previewAccount(Slug::Channels), 7);

    expect($charge)->toEqual(new ChannelCharge(dueNow: '$4.50', monthly: '$25.00'))
        ->and(PreviewingChannelSubscription::$previews)->toBe([
            [['price_channels' => ['quantity' => 7]], 'always_invoice'],
            [['price_channels' => ['quantity' => 7]], 'none'],
        ]);
});

test('a legacy account previews the move to the per-channel price', function () {
    app(PreviewChannelCharge::class)->execute(previewAccount(Slug::Socials), 31);

    expect(PreviewingChannelSubscription::$previews[0][0])->toBe(['price_channels' => ['quantity' => 31]]);
});

test('an account without a subscription has no preview', function () {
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

    public function getForeignKey(): string
    {
        return 'subscription_id';
    }

    public function previewInvoice(string|array $prices, array $options = []): ?Invoice
    {
        self::$previews[] = [$prices, $this->prorationBehavior];

        $amountDue = $this->prorationBehavior === 'none' ? 2500 : 450;

        return new Invoice($this->owner, StripeInvoice::constructFrom([
            'id' => 'in_preview',
            'customer' => $this->owner->stripe_id,
            'currency' => 'usd',
            'amount_due' => $amountDue,
            'total' => $amountDue,
        ]));
    }
}

test('the owner reads the preview for a channel count', function () {
    $account = previewAccount(Slug::Channels);
    $owner = User::factory()->create(['account_id' => $account->id]);
    $account->update(['owner_id' => $owner->id]);
    $workspace = Workspace::factory()->create(['account_id' => $account->id, 'user_id' => $owner->id]);
    $owner->update(['current_workspace_id' => $workspace->id]);

    $this->actingAs($owner->fresh())
        ->getJson(route('app.billing.channels.preview', ['channels' => 7]))
        ->assertOk()
        ->assertExactJson(['due_now' => '$4.50', 'monthly' => '$25.00']);
});

test('a member cannot read the preview', function () {
    $account = previewAccount(Slug::Channels);
    $owner = User::factory()->create(['account_id' => $account->id]);
    $account->update(['owner_id' => $owner->id]);
    $workspace = Workspace::factory()->create(['account_id' => $account->id, 'user_id' => $owner->id]);
    $member = User::factory()->create(['account_id' => $account->id, 'current_workspace_id' => $workspace->id]);

    $this->actingAs($member)
        ->getJson(route('app.billing.channels.preview', ['channels' => 7]))
        ->assertForbidden();
});

test('the preview needs a channel count', function () {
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
