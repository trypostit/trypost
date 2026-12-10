<?php

declare(strict_types=1);

use App\Actions\Wallet\CreditWalletTopUp;
use App\Enums\PostHog\WalletEvent;
use App\Enums\Wallet\WalletTransactionType;
use App\Jobs\PostHog\CaptureAccountEvent;
use App\Jobs\Wallet\ProcessWalletStripeEvent;
use App\Listeners\StripeWalletListener;
use App\Mail\WalletToppedUp;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Workspace;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Uri;
use Laravel\Cashier\Events\WebhookReceived;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Symfony\Component\HttpFoundation\Response;

function fakeWalletStripe(array $paymentIntents = [], int $failuresFirst = 0, array $charges = []): object
{
    config(['cashier.secret' => 'sk_test_fake']);

    $client = new class($paymentIntents, $failuresFirst, $charges) implements ClientInterface
    {
        /** @var list<array{method: string, path: string, params: array<string, mixed>}> */
        public array $requests = [];

        public function __construct(public array $paymentIntents, public int $failuresLeft, public array $charges) {}

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
        {
            $segments = Uri::of($absUrl)->pathSegments();
            $this->requests[] = ['method' => $method, 'path' => $segments->implode('/'), 'params' => $params];

            if ($this->failuresLeft > 0) {
                $this->failuresLeft--;

                return [json_encode(['error' => ['type' => 'api_error', 'message' => 'Stripe is down']]), Response::HTTP_BAD_REQUEST, []];
            }

            $body = match ($segments->get(1)) {
                'customers' => ['id' => 'cus_wallet', 'object' => 'customer'],
                'checkout' => ['id' => 'cs_wallet', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.test/cs_wallet'],
                'payment_intents' => data_get($this->paymentIntents, $segments->get(2)),
                'charges' => data_get($this->charges, $segments->get(2)),
            };

            return [json_encode($body), Response::HTTP_OK, []];
        }
    };

    ApiRequestor::setHttpClient($client);

    return $client;
}

function walletMetadata(Wallet $wallet, int $amountMicros = 25_000_000, string $type = 'top_up', ?string $actorId = null): array
{
    return [
        'trypost_wallet_account_id' => $wallet->account_id,
        'trypost_wallet_amount_micros' => (string) $amountMicros,
        'trypost_wallet_type' => $type,
        'trypost_wallet_actor_id' => $actorId ?? $wallet->account->owner_id,
        'trypost_wallet_currency' => 'usd',
    ];
}

function walletPaymentIntent(Wallet $wallet, string $id = 'pi_wallet', array $overrides = []): array
{
    return array_replace([
        'id' => $id,
        'object' => 'payment_intent',
        'status' => 'succeeded',
        'amount' => 2500,
        'currency' => 'usd',
        'payment_method' => 'pm_wallet_card',
        'metadata' => walletMetadata($wallet),
    ], $overrides);
}

function sessionCompleted(Wallet $wallet, array $overrides = []): array
{
    return [
        'id' => 'evt_'.fake()->uuid(),
        'type' => 'checkout.session.completed',
        'data' => ['object' => array_replace([
            'id' => 'cs_wallet',
            'object' => 'checkout.session',
            'mode' => 'payment',
            'payment_status' => 'paid',
            'currency' => 'usd',
            'amount_total' => 2500,
            'payment_intent' => 'pi_wallet',
            'metadata' => walletMetadata($wallet),
        ], $overrides)],
    ];
}

function stripeWebhook(string $type, array $object): void
{
    event(new WebhookReceived(['id' => 'evt_'.fake()->uuid(), 'type' => $type, 'data' => ['object' => $object]]));
}

afterEach(fn () => ApiRequestor::setHttpClient(null));

beforeEach(function (): void {
    config()->set('trypost.self_hosted', false);

    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->workspace->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    $this->account = $this->workspace->account;
    subscribeAccount($this->account);
    $this->wallet = $this->account->walletOrCreate();
});

test('the owner adds funds through a Stripe Checkout for the exact dollars', function () {
    $stripe = fakeWalletStripe();

    $this->actingAs($this->owner)
        ->post(route('app.wallet.top-up.store'), ['amount' => 25])
        ->assertRedirect('https://checkout.stripe.test/cs_wallet');

    $session = collect($stripe->requests)->firstWhere('path', 'v1/checkout/sessions');

    expect(data_get($session, 'params.customer'))->toBe('cus_wallet')
        ->and(data_get($session, 'params.mode'))->toBe('payment')
        ->and(data_get($session, 'params.currency'))->toBe('usd')
        ->and(data_get($session, 'params.line_items'))->toHaveCount(1)
        ->and(data_get($session, 'params.line_items.0.price_data.currency'))->toBe('usd')
        ->and(data_get($session, 'params.line_items.0.price_data.unit_amount'))->toBe(2500)
        ->and(data_get($session, 'params.payment_intent_data.setup_future_usage'))->toBe('off_session')
        ->and(data_get($session, 'params.success_url'))->toBe(route('app.billing.index', ['tab' => 'balance']));

    $metadata = [
        'trypost_wallet_account_id' => $this->account->id,
        'trypost_wallet_amount_micros' => 25_000_000,
        'trypost_wallet_type' => 'top_up',
        'trypost_wallet_actor_id' => $this->owner->id,
        'trypost_wallet_currency' => 'usd',
    ];

    expect(data_get($session, 'params.payment_method_types'))->toBe(['card']);
    expect(data_get($session, 'params.metadata'))->toEqual($metadata)
        ->and(data_get($session, 'params.payment_intent_data.metadata'))->toEqual($metadata);
});

test('a top-up outside whole dollars from 10 to 1000 is refused', function (mixed $amount) {
    $stripe = fakeWalletStripe();

    $this->actingAs($this->owner)
        ->postJson(route('app.wallet.top-up.store'), ['amount' => $amount])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');

    expect($stripe->requests)->toBeEmpty();
})->with([9, 1001, 12.5, null]);

test('only the account owner adds funds', function () {
    $member = User::factory()->create(['account_id' => $this->account->id]);
    $this->workspace->members()->attach($member->id, membershipPivot('admin'));
    $member->update(['current_workspace_id' => $this->workspace->id]);
    $stripe = fakeWalletStripe();

    $this->actingAs($member)
        ->postJson(route('app.wallet.top-up.store'), ['amount' => 25])
        ->assertForbidden();

    expect($stripe->requests)->toBeEmpty();
});

test('an owner working in another account\'s workspace adds funds to their own account', function () {
    $elsewhere = Workspace::factory()->create();
    subscribeAccount($elsewhere->account);
    $elsewhere->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $elsewhere->id]);
    $stripe = fakeWalletStripe();

    $this->actingAs($this->owner->fresh())
        ->post(route('app.wallet.top-up.store'), ['amount' => 25])
        ->assertRedirect('https://checkout.stripe.test/cs_wallet');

    $session = collect($stripe->requests)->firstWhere('path', 'v1/checkout/sessions');

    expect(data_get($session, 'params.metadata.trypost_wallet_account_id'))->toBe($this->account->id);
});

test('a self-hosted install has no top-up', function () {
    config()->set('trypost.self_hosted', true);

    $this->actingAs($this->owner)
        ->postJson(route('app.wallet.top-up.store'), ['amount' => 25])
        ->assertNotFound();
});

test('a paid Checkout credits the wallet, saves the card and emails the owner', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    event(new WebhookReceived(sessionCompleted($this->wallet)));

    $wallet = $this->wallet->fresh();
    $transaction = WalletTransaction::query()->sole();

    expect($wallet->balance_micros)->toBe(25_000_000)
        ->and($wallet->auto_top_up_payment_method_id)->toBe('pm_wallet_card')
        ->and($transaction->type)->toBe(WalletTransactionType::TopUp)
        ->and($transaction->amount_micros)->toBe(25_000_000)
        ->and($transaction->stripe_payment_intent_id)->toBe('pi_wallet')
        ->and($transaction->actor_id)->toBe($this->owner->id);

    Mail::assertQueued(WalletToppedUp::class, fn (WalletToppedUp $mail): bool => $mail->hasTo($this->owner->email)
        && $mail->amountMicros === 25_000_000);
    Mail::assertQueuedCount(1);
});

test('a top-up re-arms the low balance email', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);
    $this->wallet->update(['low_balance_notified_at' => now()]);

    event(new WebhookReceived(sessionCompleted($this->wallet)));

    expect($this->wallet->fresh()->low_balance_notified_at)->toBeNull();
});

test('one payment is credited once however many events report it', function () {
    Log::spy();
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    event(new WebhookReceived(sessionCompleted($this->wallet)));
    event(new WebhookReceived(sessionCompleted($this->wallet)));
    stripeWebhook('payment_intent.succeeded', walletPaymentIntent($this->wallet));

    expect($this->wallet->fresh()->balance_micros)->toBe(25_000_000)
        ->and(WalletTransaction::query()->count())->toBe(1);
    Mail::assertQueuedCount(1);

    Log::shouldNotHaveReceived('error', [Mockery::pattern('/wallet/i'), Mockery::any()]);
});

test('the payment intent arriving first credits the wallet and the session after it does nothing', function () {
    Log::spy();
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    stripeWebhook('payment_intent.succeeded', walletPaymentIntent($this->wallet));
    event(new WebhookReceived(sessionCompleted($this->wallet)));

    expect($this->wallet->fresh()->balance_micros)->toBe(25_000_000)
        ->and($this->wallet->fresh()->auto_top_up_payment_method_id)->toBe('pm_wallet_card')
        ->and(WalletTransaction::query()->count())->toBe(1);

    Log::shouldNotHaveReceived('error', [Mockery::pattern('/wallet/i'), Mockery::any()]);
});

test('the credit is the amount in our metadata, not what the session charged', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    event(new WebhookReceived(sessionCompleted($this->wallet, ['amount_total' => 13_900])));

    expect($this->wallet->fresh()->balance_micros)->toBe(25_000_000);
});

test('a session that did not charge dollars, is unpaid or is not a wallet top-up credits nothing', function (array $overrides) {
    Mail::fake();
    Queue::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    event(new WebhookReceived(sessionCompleted($this->wallet, $overrides)));
    Queue::assertNothingPushed();
})->with([
    'another currency' => [['currency' => 'brl']],
    'converted from another currency' => [['currency' => 'usd', 'currency_conversion' => ['source_currency' => 'brl']]],
    'unpaid' => [['payment_status' => 'unpaid']],
    'no wallet metadata' => [['metadata' => ['trypost_plan' => 'socials']]],
]);

test('a Checkout Adaptive Pricing charged in the customer\'s currency credits the dollars of the top-up', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet, overrides: ['currency' => 'brl', 'amount' => 13_750])]);

    event(new WebhookReceived(sessionCompleted($this->wallet, ['currency' => 'brl', 'amount_total' => 13_750, 'currency_conversion' => ['source_currency' => 'usd', 'amount_total' => 2500]])));

    expect($this->wallet->fresh()->balance_micros)->toBe(25_000_000)
        ->and(WalletTransaction::query()->where('type', WalletTransactionType::TopUp)->sole()->stripe_payment_intent_id)->toBe('pi_wallet');
    Mail::assertQueued(WalletToppedUp::class, 1);
});

test('a refund or a lost dispute of a top-up charged in another currency debits the same share of its dollars', function (string $type, array $object) {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet, overrides: ['currency' => 'brl', 'amount' => 13_750])]);
    event(new WebhookReceived(sessionCompleted($this->wallet, ['currency' => 'brl', 'amount_total' => 13_750, 'currency_conversion' => ['source_currency' => 'usd', 'amount_total' => 2500]])));

    stripeWebhook($type, [...$object, 'metadata' => walletMetadata($this->wallet)]);

    expect(WalletTransaction::query()->where('type', WalletTransactionType::Adjustment)->sole()->amount_micros)->toBe(-12_500_000);
})->with([
    'refund' => ['charge.refunded', ['id' => 'ch_wallet', 'object' => 'charge', 'payment_intent' => 'pi_wallet', 'amount' => 13_750, 'amount_refunded' => 6_875, 'currency' => 'brl']],
    'lost dispute' => ['charge.dispute.closed', ['id' => 'dp_wallet', 'object' => 'dispute', 'charge' => 'ch_wallet', 'payment_intent' => 'pi_wallet', 'amount' => 6_875, 'currency' => 'brl', 'status' => 'lost']],
]);

test('a session in another currency reaching the job credits nothing', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    $event = sessionCompleted($this->wallet, ['currency' => 'brl']);
    ProcessWalletStripeEvent::dispatchSync($event['type'], $event['data']['object']);

    expect($this->wallet->fresh()->balance_micros)->toBe(0);
    Mail::assertNothingQueued();
});

test('a declined manual top-up changes nothing', function () {
    Mail::fake();
    $this->wallet->update(['auto_top_up_enabled' => true, 'auto_top_up_payment_method_id' => 'pm_old']);
    fakeWalletStripe();

    stripeWebhook('payment_intent.payment_failed', walletPaymentIntent($this->wallet, overrides: ['status' => 'requires_payment_method']));

    $wallet = $this->wallet->fresh();

    expect($wallet->balance_micros)->toBe(0)
        ->and($wallet->auto_top_up_enabled)->toBeTrue()
        ->and($wallet->auto_top_up_failed_at)->toBeNull()
        ->and(WalletTransaction::query()->count())->toBe(0);
    Mail::assertNothingQueued();
});

test('a refund of a top-up is debited once and may leave the balance negative', function () {
    Log::spy();
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);
    event(new WebhookReceived(sessionCompleted($this->wallet)));
    $this->wallet->forceFill(['balance_micros' => 5_000_000])->save();

    $charge = [
        'id' => 'ch_wallet',
        'object' => 'charge',
        'payment_intent' => 'pi_wallet',
        'amount' => 2500,
        'amount_refunded' => 2500,
        'currency' => 'usd',
        'metadata' => walletMetadata($this->wallet),
    ];

    stripeWebhook('charge.refunded', $charge);
    stripeWebhook('charge.refunded', $charge);

    $adjustment = WalletTransaction::query()->where('type', WalletTransactionType::Adjustment)->sole();

    expect($adjustment->amount_micros)->toBe(-25_000_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(-20_000_000);

    Log::shouldNotHaveReceived('error', [Mockery::pattern('/wallet/i'), Mockery::any()]);
});

test('a second partial refund debits only what was refunded since the first', function () {
    Log::spy();
    fakeWalletStripe();
    $charge = [
        'id' => 'ch_wallet',
        'object' => 'charge',
        'payment_intent' => 'pi_wallet',
        'amount' => 2500,
        'currency' => 'usd',
        'metadata' => walletMetadata($this->wallet),
    ];

    stripeWebhook('charge.refunded', [...$charge, 'amount_refunded' => 1000]);
    stripeWebhook('charge.refunded', [...$charge, 'amount_refunded' => 2500]);
    stripeWebhook('charge.refunded', [...$charge, 'amount_refunded' => 1000]);

    expect(WalletTransaction::query()->where('type', WalletTransactionType::Adjustment)->pluck('amount_micros')->sort()->values()->all())
        ->toBe([-15_000_000, -10_000_000])
        ->and($this->wallet->fresh()->balance_micros)->toBe(-25_000_000);

    Log::shouldNotHaveReceived('error', [Mockery::pattern('/wallet/i'), Mockery::any()]);
});

function walletCharge(Wallet $wallet, int $amountRefunded, ?array $metadata = null): array
{
    return [
        'id' => 'ch_wallet',
        'object' => 'charge',
        'payment_intent' => 'pi_wallet',
        'amount' => 2500,
        'amount_refunded' => $amountRefunded,
        'currency' => 'usd',
        'metadata' => $metadata ?? walletMetadata($wallet),
    ];
}

function refundUpdated(string $id, string $status): void
{
    stripeWebhook('charge.refund.updated', ['id' => $id, 'object' => 'refund', 'charge' => 'ch_wallet', 'payment_intent' => 'pi_wallet', 'amount' => 1500, 'currency' => 'usd', 'status' => $status, 'metadata' => []]);
}

test('a refund that fails gives back what it took once, and a later refund is debited again', function (string $status) {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)], charges: ['ch_wallet' => walletCharge($this->wallet, 0)]);
    event(new WebhookReceived(sessionCompleted($this->wallet)));
    stripeWebhook('charge.refunded', walletCharge($this->wallet, 2500));

    refundUpdated('re_failed', $status);
    refundUpdated('re_failed', $status);

    expect($this->wallet->fresh()->balance_micros)->toBe(25_000_000)
        ->and(WalletTransaction::query()->where('type', WalletTransactionType::Adjustment)->pluck('amount_micros')->sort()->values()->all())
        ->toBe([-25_000_000, 25_000_000]);

    stripeWebhook('charge.refunded', walletCharge($this->wallet, 2500));

    expect($this->wallet->fresh()->balance_micros)->toBe(0);
})->with(['failed', 'canceled']);

test('a failed refund after a second partial refund gives back only its own share', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)], charges: ['ch_wallet' => walletCharge($this->wallet, 1000)]);
    event(new WebhookReceived(sessionCompleted($this->wallet)));
    stripeWebhook('charge.refunded', walletCharge($this->wallet, 1000));
    stripeWebhook('charge.refunded', walletCharge($this->wallet, 2500));

    refundUpdated('re_second', 'failed');

    expect($this->wallet->fresh()->balance_micros)->toBe(15_000_000);
});

test('a failed refund never gives back more than its refunds took', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)], charges: ['ch_wallet' => walletCharge($this->wallet, 0)]);
    event(new WebhookReceived(sessionCompleted($this->wallet)));

    refundUpdated('re_never_debited', 'failed');

    expect($this->wallet->fresh()->balance_micros)->toBe(25_000_000)
        ->and(WalletTransaction::query()->where('type', WalletTransactionType::Adjustment)->count())->toBe(0);
});

test('a refund that is still going or that failed on a payment that is not a top-up changes nothing', function () {
    Queue::fake();
    refundUpdated('re_pending', 'pending');
    refundUpdated('re_succeeded', 'succeeded');
    Queue::assertNotPushed(ProcessWalletStripeEvent::class);

    Queue::fake();
    fakeWalletStripe(charges: ['ch_wallet' => walletCharge($this->wallet, 0, ['plan' => 'socials'])]);
    refundUpdated('re_subscription', 'failed');
    Queue::assertPushed(ProcessWalletStripeEvent::class, function (ProcessWalletStripeEvent $job): bool {
        app()->call([$job, 'handle']);

        return true;
    });

    expect(WalletTransaction::query()->count())->toBe(0);
});

test('a refund of a charge that is not a top-up debits nothing', function () {
    Queue::fake();

    stripeWebhook('charge.refunded', ['id' => 'ch_sub', 'object' => 'charge', 'payment_intent' => 'pi_sub', 'amount' => 1900, 'amount_refunded' => 1900, 'currency' => 'usd', 'metadata' => []]);

    Queue::assertNotPushed(ProcessWalletStripeEvent::class);
});

test('a lost dispute on a top-up is debited once and a won one is not', function () {
    Log::spy();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);
    $dispute = ['id' => 'dp_wallet', 'object' => 'dispute', 'charge' => 'ch_wallet', 'payment_intent' => 'pi_wallet', 'amount' => 2500, 'currency' => 'usd', 'metadata' => []];

    stripeWebhook('charge.dispute.closed', [...$dispute, 'id' => 'dp_won', 'status' => 'won']);
    stripeWebhook('charge.dispute.closed', [...$dispute, 'status' => 'lost']);
    stripeWebhook('charge.dispute.closed', [...$dispute, 'status' => 'lost']);

    expect(WalletTransaction::query()->where('type', WalletTransactionType::Adjustment)->sole()->amount_micros)->toBe(-25_000_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(-25_000_000);

    Log::shouldNotHaveReceived('error', [Mockery::pattern('/wallet/i'), Mockery::any()]);
});

test('a lost dispute on a payment that is not a top-up debits nothing', function () {
    fakeWalletStripe(['pi_sub' => ['id' => 'pi_sub', 'object' => 'payment_intent', 'amount' => 1900, 'currency' => 'usd', 'metadata' => []]]);

    stripeWebhook('charge.dispute.closed', ['id' => 'dp_sub', 'object' => 'dispute', 'charge' => 'ch_sub', 'payment_intent' => 'pi_sub', 'amount' => 1900, 'currency' => 'usd', 'status' => 'lost', 'metadata' => []]);

    expect(WalletTransaction::query()->count())->toBe(0);
});

test('a failed credit is retried and credits the wallet', function () {
    Mail::fake();
    Queue::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)], failuresFirst: 1);

    event(new WebhookReceived(sessionCompleted($this->wallet)));

    $job = null;
    Queue::assertPushed(ProcessWalletStripeEvent::class, function (ProcessWalletStripeEvent $pushed) use (&$job): bool {
        $job = $pushed;

        return true;
    });

    expect($job->tries)->toBeGreaterThan(1)
        ->and(fn () => app()->call([$job, 'handle']))->toThrow(Exception::class)
        ->and($this->wallet->fresh()->balance_micros)->toBe(0);

    app()->call([$job, 'handle']);

    expect($this->wallet->fresh()->balance_micros)->toBe(25_000_000);
});

test('a top-up is tracked in PostHog without revenue', function () {
    enablePostHog();
    Mail::fake();
    Bus::fake([CaptureAccountEvent::class]);
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    event(new WebhookReceived(sessionCompleted($this->wallet)));

    Bus::assertDispatched(CaptureAccountEvent::class, fn (CaptureAccountEvent $job): bool => $job->distinctId === $this->owner->id
        && $job->accountId === $this->account->id
        && $job->event === WalletEvent::ToppedUp
        && $job->properties === ['amount_usd' => 25, 'type' => WalletTransactionType::TopUp->value]);
});

test('a top-up the queue cannot take fails the webhook so Stripe sends it again', function () {
    failDispatchOf(ProcessWalletStripeEvent::class);

    expect(fn () => event(new WebhookReceived(sessionCompleted($this->wallet))))->toThrow(RuntimeException::class, 'Queue is down.');
});

test('a payment intent whose metadata does not say dollars credits nothing', function () {
    Mail::fake();
    fakeWalletStripe();
    $paymentIntent = walletPaymentIntent($this->wallet);
    unset($paymentIntent['metadata']['trypost_wallet_currency']);

    stripeWebhook('payment_intent.succeeded', $paymentIntent);

    expect($this->wallet->fresh()->balance_micros)->toBe(0)
        ->and(WalletTransaction::query()->count())->toBe(0);
});

test('a refund and a lost dispute together never take back more than the top-up credited', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);
    event(new WebhookReceived(sessionCompleted($this->wallet)));

    stripeWebhook('charge.refunded', ['id' => 'ch_wallet', 'object' => 'charge', 'payment_intent' => 'pi_wallet', 'amount' => 2500, 'amount_refunded' => 1000, 'currency' => 'usd', 'metadata' => walletMetadata($this->wallet)]);
    stripeWebhook('charge.dispute.closed', ['id' => 'dp_wallet', 'object' => 'dispute', 'charge' => 'ch_wallet', 'payment_intent' => 'pi_wallet', 'amount' => 2500, 'currency' => 'usd', 'status' => 'lost', 'metadata' => []]);

    expect(WalletTransaction::query()->where('type', WalletTransactionType::Adjustment)->pluck('amount_micros')->sort()->values()->all())
        ->toBe([-15_000_000, -10_000_000])
        ->and($this->wallet->fresh()->balance_micros)->toBe(0);
});

test('the Stripe webhook endpoint listens to every wallet event', function () {
    $events = config('cashier.webhook.events');

    expect($events)->toContain(...StripeWalletListener::events())
        ->and($events)->toBe(array_values(array_unique($events)));
});

test('the job carries only the fields it reads from the event', function () {
    Queue::fake();
    $event = sessionCompleted($this->wallet, ['customer_details' => ['email' => 'owner@example.com', 'address' => ['line1' => 'Main St']]]);

    event(new WebhookReceived($event));

    Queue::assertPushed(ProcessWalletStripeEvent::class, fn (ProcessWalletStripeEvent $job): bool => $job->type === 'checkout.session.completed'
        && data_get($job->object, 'payment_intent') === 'pi_wallet'
        && blank(data_get($job->object, 'customer_details')));
});

test('the email and the PostHog event go out once the credit commits', function () {
    enablePostHog();
    Mail::fake();
    Bus::fake([CaptureAccountEvent::class]);
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    DB::transaction(function (): void {
        app(CreditWalletTopUp::class)->execute($this->account, 'pi_wallet', 25_000_000, WalletTransactionType::TopUp, $this->owner->id, null);

        Mail::assertNothingQueued();
        Bus::assertNotDispatched(CaptureAccountEvent::class);
    });

    Mail::assertQueued(WalletToppedUp::class);
    Bus::assertDispatched(CaptureAccountEvent::class);
});
