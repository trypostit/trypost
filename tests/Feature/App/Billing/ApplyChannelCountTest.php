<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyChannelCount;
use App\Enums\Billing\ChannelRefusalReason;
use App\Enums\Plan\Slug;
use App\Enums\PostHog\ChannelBillingEvent;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Jobs\PostHog\CaptureAccountEvent;
use App\Models\Account;
use App\Models\Plan;
use App\Models\SocialAccount;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Bus;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Exceptions\IncompletePayment;
use Laravel\Cashier\Payment;
use Stripe\Exception\CardException;
use Stripe\PaymentIntent as StripePaymentIntent;
use Stripe\Subscription as StripeSubscription;

beforeEach(function (): void {
    config(['trypost.self_hosted' => false]);

    Plan::where('slug', Slug::Channels)->update(['stripe_monthly_price_id' => 'price_channels']);
    Cashier::useSubscriptionModel(RecordingChannelSubscription::class);
    RecordingChannelSubscription::$calls = [];
    RecordingChannelSubscription::$refuses = false;
    RecordingChannelSubscription::$asksForAuthentication = false;
    RecordingChannelSubscription::$earlierInvoiceUnpaid = false;
});

afterEach(function (): void {
    Cashier::useSubscriptionModel(Subscription::class);
});

function accountWithSubscription(Slug $slug, int $quantity): Account
{
    $account = Account::factory()->create(['plan_id' => Plan::where('slug', $slug)->value('id')]);
    subscribeAccount($account, ['quantity' => $quantity, 'stripe_price' => "price_{$slug->value}"]);

    return $account->fresh();
}

test('a growing per-channel subscription is invoiced at once, left pending when the card fails', function (): void {
    app(ApplyChannelCount::class)->execute(accountWithSubscription(Slug::Channels, 5), 6);

    expect(RecordingChannelSubscription::$calls)->toBe([
        ['updateQuantity', 6, 'always_invoice', 'pending_if_incomplete'],
    ]);
});

test('a shrinking per-channel subscription is credited on the next invoice', function (): void {
    app(ApplyChannelCount::class)->execute(accountWithSubscription(Slug::Channels, 7), 6);

    expect(RecordingChannelSubscription::$calls)->toBe([
        ['updateQuantity', 6, 'create_prorations', 'default_incomplete'],
    ]);
});

test('a past due subscription is still lowered when channels go, its earlier unpaid invoice left to Stripe', function (): void {
    RecordingChannelSubscription::$earlierInvoiceUnpaid = true;
    $account = accountWithSubscription(Slug::Channels, 7);
    $account->subscription(Account::SUBSCRIPTION_NAME)->update(['stripe_status' => StripeSubscription::STATUS_PAST_DUE]);

    app(ApplyChannelCount::class)->execute($account->fresh(), 6);

    expect(RecordingChannelSubscription::$calls)->toBe([
        ['updateQuantity', 6, 'create_prorations', 'default_incomplete'],
    ]);
});

test('an incomplete subscription is never lowered, since nothing was billed yet', function (): void {
    $account = accountWithSubscription(Slug::Channels, 7);
    $account->subscription(Account::SUBSCRIPTION_NAME)->update(['stripe_status' => StripeSubscription::STATUS_INCOMPLETE]);

    app(ApplyChannelCount::class)->execute($account->fresh(), 6);

    expect(RecordingChannelSubscription::$calls)->toBe([]);
});

test('nothing reaches Stripe when the quantity already matches', function (int $quantity, int $channels): void {
    app(ApplyChannelCount::class)->execute(accountWithSubscription(Slug::Channels, $quantity), $channels);

    expect(RecordingChannelSubscription::$calls)->toBe([]);
})->with([
    'same count' => [6, 6],
    'no channel keeps one' => [1, 0],
]);

test('removing every channel lowers the subscription to one, never zero', function (): void {
    app(ApplyChannelCount::class)->execute(accountWithSubscription(Slug::Channels, 6), 0);

    expect(RecordingChannelSubscription::$calls)->toBe([
        ['updateQuantity', 1, 'create_prorations', 'default_incomplete'],
    ]);
});

test('a legacy account past its cap moves to the per-channel price for every channel', function (): void {
    $account = accountWithSubscription(Slug::Socials, 1);

    app(ApplyChannelCount::class)->execute($account, 31);

    expect(RecordingChannelSubscription::$calls)->toBe([
        ['swap', ['price_channels' => ['quantity' => 31]], StripeSubscription::PRORATION_BEHAVIOR_ALWAYS_INVOICE, StripeSubscription::PAYMENT_BEHAVIOR_ERROR_IF_INCOMPLETE],
    ])->and($account->fresh()->plan->slug)->toBe(Slug::Channels);
});

test('a legacy account within its cap is never charged', function (): void {
    app(ApplyChannelCount::class)->execute(accountWithSubscription(Slug::Socials, 1), 30);

    expect(RecordingChannelSubscription::$calls)->toBe([]);
});

test('a card declined on the move keeps the plan and throws', function (): void {
    RecordingChannelSubscription::$refuses = true;
    $account = accountWithSubscription(Slug::Socials, 1);

    expect(fn () => app(ApplyChannelCount::class)->execute($account, 31))->toThrow(ChannelChargeRefused::class)
        ->and($account->fresh()->plan->slug)->toBe(Slug::Socials);
});

test('a card that asks for authentication on the move keeps the plan and throws a refusal', function (): void {
    RecordingChannelSubscription::$asksForAuthentication = true;
    $account = accountWithSubscription(Slug::Socials, 1);
    SocialAccount::factory()->count(31)->create(['workspace_id' => Workspace::factory()->create(['account_id' => $account->id])->id]);

    expect(fn () => app(ApplyChannelCount::class)->movePlan($account))->toThrow(ChannelChargeRefused::class)
        ->and($account->fresh()->plan->slug)->toBe(Slug::Socials);
});

test('the owner moving the plan for the channels they have is charged on every channel', function (): void {
    $account = accountWithSubscription(Slug::Socials, 1);
    SocialAccount::factory()->count(30)->create(['workspace_id' => Workspace::factory()->create(['account_id' => $account->id])->id]);

    app(ApplyChannelCount::class)->movePlan($account);

    expect(RecordingChannelSubscription::$calls)->toBe([
        ['swap', ['price_channels' => ['quantity' => 30]], StripeSubscription::PRORATION_BEHAVIOR_ALWAYS_INVOICE, StripeSubscription::PAYMENT_BEHAVIOR_ERROR_IF_INCOMPLETE],
    ])->and($account->fresh()->plan->slug)->toBe(Slug::Channels);
});

test('moving the plan reaches Stripe only for a legacy subscription', function (Closure $account): void {
    app(ApplyChannelCount::class)->movePlan($account());

    expect(RecordingChannelSubscription::$calls)->toBe([]);
})->with([
    'already per channel' => [fn (): Account => accountWithSubscription(Slug::Channels, 7)],
    'no subscription' => [fn (): Account => Account::factory()->create(['plan_id' => Plan::where('slug', Slug::Socials)->value('id')])],
]);

test('a past due legacy subscription is never moved, so a failed payment is not charged again', function (): void {
    $account = accountWithSubscription(Slug::Socials, 1);
    $account->subscription(Account::SUBSCRIPTION_NAME)->update(['stripe_status' => StripeSubscription::STATUS_PAST_DUE]);
    SocialAccount::factory()->count(31)->create(['workspace_id' => Workspace::factory()->create(['account_id' => $account->id])->id]);

    expect(fn () => app(ApplyChannelCount::class)->movePlan($account->fresh()))
        ->toThrow(fn (ChannelChargeRefused $refusal) => expect($refusal->reason())->toBe(ChannelRefusalReason::PastDue))
        ->and(RecordingChannelSubscription::$calls)->toBe([])
        ->and($account->fresh()->plan->slug)->toBe(Slug::Socials);
});

test('a card declined on moving the plan keeps it and throws', function (): void {
    RecordingChannelSubscription::$refuses = true;
    $account = accountWithSubscription(Slug::Socials, 1);

    expect(fn () => app(ApplyChannelCount::class)->movePlan($account))->toThrow(ChannelChargeRefused::class)
        ->and($account->fresh()->plan->slug)->toBe(Slug::Socials);
});

test('an account without a subscription has nothing to bill', function (): void {
    $account = Account::factory()->create(['plan_id' => Plan::where('slug', Slug::Channels)->value('id')]);

    app(ApplyChannelCount::class)->execute($account, 8);

    expect(RecordingChannelSubscription::$calls)->toBe([]);
});

test('a new channel count is tracked on the account', function (): void {
    enablePostHog();
    Bus::fake([CaptureAccountEvent::class]);
    $account = accountWithSubscription(Slug::Channels, 5);

    app(ApplyChannelCount::class)->execute($account, 6);

    Bus::assertDispatched(CaptureAccountEvent::class, fn (CaptureAccountEvent $job): bool => $job->event === ChannelBillingEvent::ChannelsChanged
        && $job->accountId === $account->id
        && $job->distinctId === (string) $account->owner_id
        && $job->properties === ['from' => 5, 'to' => 6]);
});

test('a new channel count is tracked on the member who connected it', function (): void {
    enablePostHog();
    Bus::fake([CaptureAccountEvent::class]);
    $account = accountWithSubscription(Slug::Channels, 5);
    User::factory()->create(['account_id' => $account->id]);
    $member = User::factory()->create(['account_id' => $account->id]);
    $this->actingAs($member);

    app(ApplyChannelCount::class)->execute($account, 6);

    Bus::assertDispatched(CaptureAccountEvent::class, fn (CaptureAccountEvent $job): bool => $job->event === ChannelBillingEvent::ChannelsChanged
        && $job->distinctId === (string) $member->id);
});

test('a new channel is still charged and counted when tracking it fails', function (): void {
    enablePostHog();
    failDispatchOf(CaptureAccountEvent::class);
    $account = accountWithSubscription(Slug::Channels, 5);

    app(ApplyChannelCount::class)->execute($account, 6);

    expect(RecordingChannelSubscription::$calls)->toBe([['updateQuantity', 6, 'always_invoice', 'pending_if_incomplete']]);
});

test('a legacy account moving to the per-channel plan is tracked', function (): void {
    enablePostHog();
    Bus::fake([CaptureAccountEvent::class]);
    $account = accountWithSubscription(Slug::Socials, 1);

    app(ApplyChannelCount::class)->execute($account, 31);

    Bus::assertDispatched(CaptureAccountEvent::class, fn (CaptureAccountEvent $job): bool => $job->event === ChannelBillingEvent::LegacyMoved
        && $job->properties === ['channels' => 31]);
});

test('a refused card tracks nothing', function (): void {
    enablePostHog();
    Bus::fake([CaptureAccountEvent::class]);
    RecordingChannelSubscription::$refuses = true;

    expect(fn () => app(ApplyChannelCount::class)->execute(accountWithSubscription(Slug::Channels, 5), 6))->toThrow(ChannelChargeRefused::class);

    Bus::assertNotDispatched(CaptureAccountEvent::class);
});

class RecordingChannelSubscription extends Subscription
{
    protected $table = 'subscriptions';

    /**
     * @var list<array<int, mixed>>
     */
    public static array $calls = [];

    public static bool $refuses = false;

    public static bool $earlierInvoiceUnpaid = false;

    public static bool $asksForAuthentication = false;

    public function getForeignKey(): string
    {
        return 'subscription_id';
    }

    public function updateQuantity(int $quantity, ?string $price = null): static
    {
        self::$calls[] = ['updateQuantity', $quantity, $this->prorationBehavior, $this->paymentBehavior];
        $this->refuseWhenAsked();

        if (self::$earlierInvoiceUnpaid && $this->confirmIncompletePayment) {
            self::$refuses = true;
            $this->refuseWhenAsked();
        }

        return $this;
    }

    public function asStripeSubscription(array $expand = []): StripeSubscription
    {
        return StripeSubscription::constructFrom(['id' => $this->stripe_id, 'pending_update' => null]);
    }

    public function swap(string|array $prices, array $options = []): static
    {
        self::$calls[] = ['swap', $prices, $this->prorationBehavior, $this->paymentBehavior];

        if (self::$refuses) {
            throw CardException::factory('Your card was declined.', 402, stripeCode: 'card_declined');
        }

        if (self::$asksForAuthentication) {
            throw IncompletePayment::requiresAction(new Payment(StripePaymentIntent::constructFrom([
                'id' => 'pi_authentication',
                'object' => 'payment_intent',
                'amount' => 7800,
                'currency' => 'usd',
                'status' => StripePaymentIntent::STATUS_REQUIRES_ACTION,
            ])));
        }

        return $this;
    }

    private function refuseWhenAsked(): void
    {
        if (! self::$refuses) {
            return;
        }

        throw IncompletePayment::paymentMethodRequired(new Payment(StripePaymentIntent::constructFrom([
            'id' => 'pi_refused',
            'object' => 'payment_intent',
            'amount' => 7800,
            'currency' => 'usd',
            'status' => StripePaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD,
        ])));
    }
}

test('a self-hosted install never reaches Stripe, even with a subscription on record', function (): void {
    config(['trypost.self_hosted' => true]);
    $perChannel = accountWithSubscription(Slug::Channels, 5);
    $legacy = accountWithSubscription(Slug::Socials, 1);
    SocialAccount::factory()->count(31)->create(['workspace_id' => Workspace::factory()->create(['account_id' => $legacy->id])->id]);

    app(ApplyChannelCount::class)->execute($perChannel, 9);
    app(ApplyChannelCount::class)->execute($legacy, 31);
    app(ApplyChannelCount::class)->movePlan($legacy);

    expect(RecordingChannelSubscription::$calls)->toBe([])
        ->and($legacy->fresh()->plan->slug)->toBe(Slug::Socials);
});
