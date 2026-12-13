<?php

declare(strict_types=1);

use App\Actions\Admin\Wallet\AdjustWallet;
use App\Actions\Wallet\ChargeWallet;
use App\Actions\Wallet\FailWalletAutoTopUp;
use App\Actions\Wallet\ResolveStaleWalletAutoTopUp;
use App\Actions\Wallet\ReverseWalletTopUp;
use App\Enums\Billing\Currency;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Exceptions\Wallet\ExchangeRateUnavailableException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Jobs\PostHog\TrackWalletAutoTopUpFailed;
use App\Jobs\PostHog\TrackWalletChargeBlocked;
use App\Jobs\Wallet\CheckStaleWalletAutoTopUps;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Jobs\Wallet\IssueWalletTopUpInvoice;
use App\Jobs\Wallet\TopUpWalletAutomatically;
use App\Mail\WalletAutoToppedUp;
use App\Mail\WalletAutoTopUpFailed;
use App\Mail\WalletAutoTopUpLimitReached;
use App\Mail\WalletLowBalance;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Workspace;
use App\Support\Wallet\Micros;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiErrorException;
use Stripe\HttpClient\ClientInterface;
use Symfony\Component\HttpFoundation\Response;

function fakeAutoTopUpStripe(string $outcome = 'succeeded', ?Closure $whileCreating = null): object
{
    config(['cashier.secret' => 'sk_test_fake']);

    $client = new class($outcome, $whileCreating) implements ClientInterface
    {
        public string $retrievedIntentStatus = 'succeeded';

        /** @var array<string, mixed> */
        public array $retrievedIntentMetadata = [];

        public ?object $quote = null;

        public bool $isPaymentMethodReadable = true;

        /** @var list<array{method: string, path: string, params: array<string, mixed>, idempotency_key: ?string}> */
        public array $requests = [];

        public function __construct(public string $outcome, public ?Closure $whileCreating) {}

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
        {
            $segments = Uri::of($absUrl)->pathSegments();
            $idempotencyKey = collect($headers)->first(fn (string $header): bool => Str::startsWith($header, 'Idempotency-Key: '));
            $this->requests[] = ['method' => $method, 'path' => $segments->implode('/'), 'params' => $params, 'idempotency_key' => transform($idempotencyKey, fn (string $header): string => Str::after($header, 'Idempotency-Key: '))];

            if ($segments->get(1) === 'payment_methods' && ! $this->isPaymentMethodReadable) {
                return [json_encode(['error' => ['type' => 'api_error', 'message' => 'Stripe is down']]), Response::HTTP_INTERNAL_SERVER_ERROR, []];
            }

            if ($segments->get(1) === 'payment_methods') {
                return [json_encode(['id' => $segments->get(2), 'object' => 'payment_method', 'card' => ['brand' => 'visa', 'last4' => '4242']]), Response::HTTP_OK, []];
            }

            if ($method === 'get' && $segments->get(1) === 'payment_intents' && $this->retrievedIntentStatus === 'missing') {
                return [json_encode(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'intent', 'message' => 'No such payment_intent']]), Response::HTTP_NOT_FOUND, []];
            }

            if ($method === 'get' && $segments->get(1) === 'payment_intents' && $this->retrievedIntentStatus === 'rate_limited') {
                return [json_encode(['error' => ['type' => 'invalid_request_error', 'code' => 'rate_limit', 'message' => 'Too many requests']]), Response::HTTP_TOO_MANY_REQUESTS, []];
            }

            if ($method === 'get' && $segments->get(1) === 'payment_intents' && $this->retrievedIntentStatus === 'unreadable') {
                return [json_encode(['error' => ['type' => 'api_error', 'message' => 'Stripe is down']]), Response::HTTP_INTERNAL_SERVER_ERROR, []];
            }

            if ($method === 'get' && $segments->get(1) === 'payment_intents') {
                return [json_encode(['id' => $segments->get(2), 'object' => 'payment_intent', 'status' => $this->retrievedIntentStatus, 'amount' => 15000, 'currency' => 'usd', 'payment_method' => 'pm_saved_card', 'metadata' => $this->retrievedIntentMetadata]), Response::HTTP_OK, []];
            }

            $intentId = 'pi_auto_'.count($this->paymentIntentRequests());
            $intent = ['id' => $intentId, 'object' => 'payment_intent', 'amount' => data_get($params, 'amount'), 'currency' => data_get($params, 'currency'), 'payment_method' => data_get($params, 'payment_method'), 'metadata' => data_get($params, 'metadata')];

            if ($this->whileCreating !== null) {
                ($this->whileCreating)([...$intent, 'status' => 'succeeded']);
            }

            return match ($this->outcome) {
                'succeeded' => [json_encode([...$intent, 'status' => 'succeeded']), Response::HTTP_OK, []],
                'requires_action' => [json_encode([...$intent, 'status' => 'requires_action']), Response::HTTP_OK, []],
                'processing' => [json_encode([...$intent, 'status' => 'processing']), Response::HTTP_OK, []],
                'declined' => [json_encode(['error' => ['type' => 'card_error', 'code' => 'card_declined', 'message' => 'Your card was declined.', 'payment_intent' => [...$intent, 'status' => 'requires_payment_method']]]), Response::HTTP_PAYMENT_REQUIRED, []],
                'declined_without_intent' => [json_encode(['error' => ['type' => 'card_error', 'code' => 'card_declined', 'message' => 'Your card was declined.']]), Response::HTTP_PAYMENT_REQUIRED, []],
                'detached' => [json_encode(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'payment_method', 'message' => 'No such PaymentMethod']]), Response::HTTP_BAD_REQUEST, []],
                'detached_with_intent' => [json_encode(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'payment_method', 'message' => 'No such PaymentMethod', 'payment_intent' => [...$intent, 'status' => 'requires_payment_method']]]), Response::HTTP_BAD_REQUEST, []],
                'customer_gone' => [json_encode(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'customer', 'message' => 'No such customer']]), Response::HTTP_BAD_REQUEST, []],
                'other_missing' => [json_encode(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'mandate', 'message' => 'No such mandate']]), Response::HTTP_BAD_REQUEST, []],
                'rate_limited' => [json_encode(['error' => ['type' => 'invalid_request_error', 'code' => 'lock_timeout', 'message' => 'Too many requests']]), Response::HTTP_TOO_MANY_REQUESTS, []],
                'down' => [json_encode(['error' => ['type' => 'api_error', 'message' => 'Stripe is down']]), Response::HTTP_INTERNAL_SERVER_ERROR, []],
            };
        }

        /**
         * @return list<array{method: string, path: string, params: array<string, mixed>, idempotency_key: ?string}>
         */
        public function paymentIntentRequests(): array
        {
            return collect($this->requests)->where('method', 'post')->where('path', 'v1/payment_intents')->values()->all();
        }
    };

    $client->quote = fakeStripeFxQuote();
    ApiRequestor::setHttpClient($client);

    return $client;
}

function chargeAutoTopUpWallet(Wallet $wallet, Operation $operation = Operation::XPostCreateWithLink): void
{
    app(ChargeWallet::class)->execute($wallet->account, $operation, 1);
}

function creditAutoTopUpWallet(Wallet $wallet): void
{
    WalletTransaction::factory()->create(['wallet_id' => $wallet->id, 'type' => TransactionType::TopUp, 'operation' => null, 'unit_price_micros' => null, 'amount_micros' => $wallet->balance_micros, 'balance_after_micros' => $wallet->balance_micros]);
}

afterEach(fn () => ApiRequestor::setHttpClient(null));

beforeEach(function (): void {
    Cache::flush();
    $this->travelTo(now('UTC')->addMonthNoOverflow()->startOfMonth()->addDays(14)->setTime(12, 0));

    $this->owner = User::factory()->create(['timezone' => 'UTC']);
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->workspace->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    $this->account = $this->workspace->account;
    subscribeAccount($this->account);
    $this->account->forceFill(['stripe_id' => 'cus_wallet'])->save();
    $this->wallet = $this->account->wallet;
    $this->wallet->update([
        'balance_micros' => Micros::fromDollars(10),
        'auto_top_up_enabled' => true,
        'auto_top_up_threshold_micros' => Micros::fromDollars(10),
        'auto_top_up_amount_micros' => Micros::fromDollars(150),
        'auto_top_up_payment_method_id' => 'pm_saved_card',
    ]);
});

test('a charge that drops the balance below the threshold charges the saved card once', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();

    chargeAutoTopUpWallet($this->wallet);
    chargeAutoTopUpWallet($this->wallet);

    $requests = $stripe->paymentIntentRequests();
    $wallet = $this->wallet->fresh();

    expect($requests)->toHaveCount(1)
        ->and(data_get($requests, '0.params.amount'))->toBe(15000)
        ->and(data_get($requests, '0.params.currency'))->toBe('usd')
        ->and(data_get($requests, '0.params.customer'))->toBe('cus_wallet')
        ->and(data_get($requests, '0.params.payment_method'))->toBe('pm_saved_card')
        ->and(data_get($requests, '0.params.off_session'))->toBe('true')
        ->and(data_get($requests, '0.params.confirm'))->toBe('true')
        ->and(data_get($requests, '0.params.metadata'))->toMatchArray([
            'trypost_wallet_account_id' => $this->account->id,
            'trypost_wallet_amount_micros' => 150_000_000,
            'trypost_wallet_type' => 'auto_top_up',
            'trypost_wallet_payment_currency' => 'usd',
            'trypost_wallet_payment_amount' => 15000,
        ])
        ->and(data_get($requests, '0.idempotency_key'))->toStartWith("wallet-auto-top-up:{$this->wallet->id}:")
        ->and($wallet->balance_micros)->toBe(9_600_000)
        ->and($wallet->auto_top_up_pending_payment_intent_id)->toBe('pi_auto_1')
        ->and($wallet->auto_top_up_pending_at)->not->toBeNull();
    Mail::assertNothingQueued();
});

test('a card that paid in reais is charged in reais for the dollars of the top-up, at the rate stored with the reservation', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_currency' => Currency::Brl]);

    chargeAutoTopUpWallet($this->wallet);
    sendStripeWebhook('payment_intent.succeeded', [...data_get($stripe->paymentIntentRequests(), '0.params'), 'id' => 'pi_auto_1', 'status' => 'succeeded']);

    $request = data_get($stripe->paymentIntentRequests(), 0);

    expect(data_get($request, 'params.amount'))->toBe(81_482)
        ->and(data_get($request, 'params.currency'))->toBe('brl')
        ->and(data_get($request, 'params.metadata'))->toMatchArray([
            'trypost_wallet_amount_micros' => 150_000_000,
            'trypost_wallet_payment_currency' => 'brl',
            'trypost_wallet_payment_amount' => 81_482,
            'trypost_wallet_rate' => '5.4321',
        ])
        ->and(data_get($request, 'params'))->not->toHaveKey('payment_method_options')
        ->and($this->wallet->fresh()->balance_micros)->toBe(159_800_000);
});

test('a retried top-up in reais sends the very request it reserved, even after the rate moved', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe('down');
    $this->wallet->update(['balance_micros' => 9_000_000, 'auto_top_up_currency' => Currency::Brl]);
    $job = new TopUpWalletAutomatically($this->wallet);

    expect(fn () => $job->handle(app(FailWalletAutoTopUp::class)))->toThrow(ApiErrorException::class);

    expect($this->wallet->fresh()->auto_top_up_pending_payment)->toEqual(['currency' => 'brl', 'amount' => 81_482, 'rate' => 5.4321, 'payment_method' => 'pm_saved_card']);

    Cache::flush();
    $stripe->quote->usdBrlRate = 6.0;
    $stripe->outcome = 'succeeded';
    $job->handle(app(FailWalletAutoTopUp::class));

    $this->travelTo(now()->addMinutes(61));
    $this->wallet->fresh()->update(['auto_top_up_pending_payment_intent_id' => null]);
    CheckWalletBalance::dispatchSync($this->wallet);

    $requests = collect($stripe->paymentIntentRequests());

    expect($requests)->toHaveCount(3)
        ->and($requests->pluck('idempotency_key')->unique())->toHaveCount(1)
        ->and($requests->pluck('params')->unique())->toHaveCount(1)
        ->and($requests->pluck('params.amount')->unique()->all())->toBe([81_482]);
});

test('a reserved top-up in reais is resent while Stripe gives no rate', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe('down');
    $this->wallet->update(['balance_micros' => 9_000_000, 'auto_top_up_currency' => Currency::Brl]);
    $job = new TopUpWalletAutomatically($this->wallet);

    expect(fn () => $job->handle(app(FailWalletAutoTopUp::class)))->toThrow(ApiErrorException::class);

    Cache::flush();
    $stripe->quote->usdBrlRate = null;
    $stripe->outcome = 'succeeded';
    (new TopUpWalletAutomatically($this->wallet->fresh()))->handle(app(FailWalletAutoTopUp::class));

    $requests = collect($stripe->paymentIntentRequests());
    $wallet = $this->wallet->fresh();

    expect($requests)->toHaveCount(2)
        ->and($requests->pluck('idempotency_key')->unique())->toHaveCount(1)
        ->and($requests->pluck('params.amount')->all())->toBe([81_482, 81_482])
        ->and(stripeFxQuoteRequests())->toHaveCount(1)
        ->and($wallet->auto_top_up_pending_payment_intent_id)->toBe('pi_auto_2')
        ->and($wallet->auto_top_up_enabled)->toBeTrue();
    Mail::assertNothingQueued();
});

test('a retried top-up charges the card it reserved, even after another card was saved', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe('down');
    $this->wallet->update(['balance_micros' => 9_000_000]);
    $job = new TopUpWalletAutomatically($this->wallet);

    expect(fn () => $job->handle(app(FailWalletAutoTopUp::class)))->toThrow(ApiErrorException::class);

    $this->wallet->fresh()->update(['auto_top_up_payment_method_id' => 'pm_new_card']);
    $stripe->outcome = 'succeeded';
    $job->handle(app(FailWalletAutoTopUp::class));

    $requests = collect($stripe->paymentIntentRequests());

    expect($requests)->toHaveCount(2)
        ->and($requests->pluck('idempotency_key')->unique())->toHaveCount(1)
        ->and($requests->pluck('params.payment_method')->all())->toBe(['pm_saved_card', 'pm_saved_card'])
        ->and($this->wallet->fresh()->auto_top_up_pending_payment_intent_id)->toBe('pi_auto_2');
});

test('a top-up in reais without a rate is retried and leaves auto top-up on', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $stripe->quote->usdBrlRate = null;
    $this->wallet->update(['balance_micros' => 9_000_000, 'auto_top_up_currency' => Currency::Brl]);
    $job = new TopUpWalletAutomatically($this->wallet);

    expect(fn () => $job->handle(app(FailWalletAutoTopUp::class)))->toThrow(ExchangeRateUnavailableException::class);

    $wallet = $this->wallet->fresh();

    expect($stripe->paymentIntentRequests())->toBeEmpty()
        ->and($wallet->auto_top_up_enabled)->toBeTrue()
        ->and($wallet->auto_top_up_failed_at)->toBeNull()
        ->and($wallet->auto_top_up_pending_at)->toBeNull();
    Mail::assertNothingQueued();

    $stripe->quote->usdBrlRate = 5.4321;
    $this->travel(2)->minutes();
    $job->handle(app(FailWalletAutoTopUp::class));

    expect(data_get($stripe->paymentIntentRequests(), '0.params.amount'))->toBe(81_482);
});

test('the rate of a top-up in reais is asked of Stripe before the wallet is locked', function () {
    Mail::fake();
    $outsideTransaction = DB::transactionLevel();
    $levels = [];
    $stripe = fakeAutoTopUpStripe();
    $stripe->quote->whileQuoting = function () use (&$levels): void {
        $levels[] = DB::transactionLevel();
    };
    $this->wallet->update(['balance_micros' => 9_000_000, 'auto_top_up_currency' => Currency::Brl]);

    (new TopUpWalletAutomatically($this->wallet))->handle(app(FailWalletAutoTopUp::class));

    expect($levels)->toBe([$outsideTransaction])
        ->and(data_get($this->wallet->fresh()->auto_top_up_pending_payment, 'amount'))->toBe(81_482);
});

test('a reservation in reais that ends before the wallet is locked is replaced by one at the rate asked once it ended', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $stripe->quote->usdBrlRate = 6.0;
    $levels = [];
    $outsideTransaction = DB::transactionLevel();
    $stripe->quote->whileQuoting = function () use (&$levels): void {
        $levels[] = DB::transactionLevel();
    };
    $this->wallet->update([
        'balance_micros' => 9_000_000,
        'auto_top_up_currency' => Currency::Brl,
        'auto_top_up_pending_at' => now()->subMinutes(5),
        'auto_top_up_pending_amount_micros' => 150_000_000,
        'auto_top_up_pending_payment' => ['currency' => 'brl', 'amount' => 81_482, 'rate' => 5.4321, 'payment_method' => 'pm_saved_card'],
    ]);
    $job = new TopUpWalletAutomatically($this->wallet);
    Wallet::query()->whereKey($this->wallet->id)->update(Wallet::NO_PENDING_AUTO_TOP_UP);

    $job->handle(app(FailWalletAutoTopUp::class));

    expect(collect($stripe->paymentIntentRequests())->pluck('params.amount')->all())->toBe([90_000])
        ->and(data_get($this->wallet->fresh()->auto_top_up_pending_payment, 'rate'))->toEqual(6.0)
        ->and($levels)->toBe([$outsideTransaction]);
});

test('an automatic top-up never charges the card once the subscription is gone, and starts again on a new one', function (string $endSubscription) {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $endSubscription($this->account);

    chargeAutoTopUpWallet($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($stripe->paymentIntentRequests())->toBeEmpty()
        ->and(stripeFxQuoteRequests())->toBeEmpty()
        ->and($wallet->auto_top_up_pending_at)->toBeNull()
        ->and($wallet->auto_top_up_enabled)->toBeTrue()
        ->and($wallet->auto_top_up_failed_at)->toBeNull();
    Mail::assertNothingQueued();

    $this->account->subscriptions()->delete();
    subscribeAccount($this->account);
    CheckWalletBalance::dispatchSync($this->wallet);

    expect($stripe->paymentIntentRequests())->toHaveCount(1);
})->with(['on the no-card trial' => 'putOnGenericTrial', 'cancelled' => 'cancelStripeSubscription']);

test('a reservation in flight when the subscription ends is dropped without charging or failing', function (string $pendingFor) {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['balance_micros' => 9_000_000, 'auto_top_up_pending_at' => now()->sub($pendingFor), 'auto_top_up_pending_amount_micros' => 150_000_000, 'auto_top_up_pending_payment' => ['currency' => 'usd', 'amount' => 15000, 'rate' => null]]);
    cancelStripeSubscription($this->account);

    CheckWalletBalance::dispatchSync($this->wallet);
    (new TopUpWalletAutomatically($this->wallet))->handle(app(FailWalletAutoTopUp::class));

    $wallet = $this->wallet->fresh();

    expect($stripe->paymentIntentRequests())->toBeEmpty()
        ->and($wallet->auto_top_up_pending_at)->toBeNull()
        ->and($wallet->auto_top_up_pending_payment)->toBeNull()
        ->and($wallet->auto_top_up_enabled)->toBeTrue()
        ->and($wallet->auto_top_up_failed_at)->toBeNull();
    Mail::assertNothingQueued();
})->with([
    'a few minutes' => ['5 minutes'],
    'over an hour' => ['61 minutes'],
    'nearly a day' => ['23 hours 1 minute'],
]);

test('a stale unsent reservation is kept when a payment intent was recorded meanwhile', function () {
    $pendingAt = now()->subMinutes(61);
    $this->wallet->update(['auto_top_up_pending_at' => $pendingAt, 'auto_top_up_pending_amount_micros' => 150_000_000]);
    cancelStripeSubscription($this->account);
    $staleWallet = Wallet::query()->findOrFail($this->wallet->id);
    Wallet::query()->whereKey($this->wallet->id)->update(['auto_top_up_pending_payment_intent_id' => 'pi_in_flight']);

    app(ResolveStaleWalletAutoTopUp::class)->execute($staleWallet);

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_pending_payment_intent_id)->toBe('pi_in_flight')
        ->and($wallet->auto_top_up_pending_at->getTimestamp())->toBe($pendingAt->getTimestamp())
        ->and($wallet->auto_top_up_pending_amount_micros)->toBe(150_000_000);
});

test('an account on the trial without a card cannot turn auto top-up on, only off', function () {
    putOnGenericTrial($this->owner->account);
    $this->wallet->update(['auto_top_up_enabled' => false]);

    $this->actingAs($this->owner)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => true, 'threshold' => 5, 'amount' => 20, 'monthly_limit' => null])
        ->assertSessionHasErrors(['enabled' => 'You don\'t have a plan yet. To add funds, subscribe first.']);

    $this->actingAs($this->owner)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => false])
        ->assertSessionHasNoErrors();

    expect($this->wallet->fresh()->auto_top_up_enabled)->toBeFalse();
});

test('a Stripe refund, a lost dispute or an admin debit never starts an automatic top-up', function () {
    Bus::fake([CheckWalletBalance::class]);

    app(ReverseWalletTopUp::class)->forCardRefund($this->account, 'pi_refunded', 5_000_000, 500);
    app(ReverseWalletTopUp::class)->forLostDispute($this->account, 'pi_disputed', 'dp_lost', 5_000_000, 500);
    app(AdjustWallet::class)->execute(User::factory()->create(), $this->account, -Micros::fromDollars(5), 'Refund', (string) Str::uuid());

    expect($this->wallet->transactions()->where('type', TransactionType::Adjustment)->count())->toBe(3);
    Bus::assertNotDispatched(CheckWalletBalance::class);
});

test('a lost dispute turns auto top-up off without an email', function () {
    Mail::fake();

    app(ReverseWalletTopUp::class)->forLostDispute($this->account, 'pi_disputed', 'dp_lost', 5_000_000, 500);

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_enabled)->toBeFalse()
        ->and($wallet->auto_top_up_failed_at)->not->toBeNull()
        ->and($wallet->auto_top_up_payment_method_id)->toBe('pm_saved_card');
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

test('a lost dispute sent again after the owner turned auto top-up back on leaves it on', function () {
    fakeAutoTopUpStripe();
    app(ReverseWalletTopUp::class)->forLostDispute($this->account, 'pi_disputed', 'dp_lost', 5_000_000, 500);

    $this->actingAs($this->owner)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => true, 'threshold' => 5, 'amount' => 20, 'monthly_limit' => null])
        ->assertSessionHasNoErrors();
    app(ReverseWalletTopUp::class)->forLostDispute($this->account->fresh(), 'pi_disputed', 'dp_lost', 5_000_000, 500);

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_enabled)->toBeTrue()
        ->and($wallet->auto_top_up_failed_at)->toBeNull()
        ->and($wallet->transactions()->where('idempotency_key', 'card-dispute:dp_lost')->count())->toBe(1);
});

test('a refund leaves auto top-up on', function () {
    app(ReverseWalletTopUp::class)->forCardRefund($this->account, 'pi_refunded', 5_000_000, 500);

    expect($this->wallet->fresh()->auto_top_up_enabled)->toBeTrue();
});

test('a credit does not check the balance', function () {
    Bus::fake([CheckWalletBalance::class]);

    app(AdjustWallet::class)->execute(User::factory()->create(), $this->account, Micros::fromDollars(5), 'Goodwill', (string) Str::uuid());

    Bus::assertNotDispatched(CheckWalletBalance::class);
});

test('the webhook credits an automatic top-up, clears it and emails the card and the month total', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();

    chargeAutoTopUpWallet($this->wallet);
    sendStripeWebhook('payment_intent.succeeded', [...data_get($stripe->paymentIntentRequests(), '0.params'), 'id' => 'pi_auto_1', 'status' => 'succeeded']);

    $wallet = $this->wallet->fresh();

    expect($wallet->balance_micros)->toBe(159_800_000)
        ->and($wallet->transactions()->where('type', TransactionType::AutoTopUp)->sum('amount_micros'))->toEqual(150_000_000)
        ->and($wallet->auto_top_up_pending_payment_intent_id)->toBeNull()
        ->and($wallet->auto_top_up_pending_at)->toBeNull();
    Mail::assertQueued(WalletAutoToppedUp::class, fn (WalletAutoToppedUp $mail): bool => $mail->hasTo($this->owner->email)
        && $mail->amountMicros === 150_000_000
        && $mail->cardLast4 === '4242'
        && $mail->monthTotalMicros === 150_000_000
        && $mail->balanceMicros === 159_800_000);
});

test('an automatic top-up whose card Stripe cannot read now still emails the owner, without its last digits', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $stripe->isPaymentMethodReadable = false;

    chargeAutoTopUpWallet($this->wallet);
    sendStripeWebhook('payment_intent.succeeded', [...data_get($stripe->paymentIntentRequests(), '0.params'), 'id' => 'pi_auto_1', 'status' => 'succeeded']);

    expect($this->wallet->fresh()->balance_micros)->toBe(159_800_000);
    Mail::assertQueued(WalletAutoToppedUp::class, fn (WalletAutoToppedUp $mail): bool => $mail->hasTo($this->owner->email)
        && $mail->cardLast4 === ''
        && $mail->amountMicros === 150_000_000);
});

test('the automatic top-up email shows the balance and limit it was sent with', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_monthly_limit_micros' => Micros::fromDollars(400)]);

    chargeAutoTopUpWallet($this->wallet);
    sendStripeWebhook('payment_intent.succeeded', [...data_get($stripe->paymentIntentRequests(), '0.params'), 'id' => 'pi_auto_1', 'status' => 'succeeded']);
    $this->wallet->fresh()->update(['balance_micros' => 159_600_000, 'auto_top_up_monthly_limit_micros' => Micros::fromDollars(500)]);

    $mail = unserialize(serialize(Mail::queued(WalletAutoToppedUp::class)->sole()));

    $mail->assertSeeInHtml('$159.80');
    $mail->assertSeeInHtml('$400.00');
    $mail->assertDontSeeInHtml('$159.60');
    $mail->assertDontSeeInHtml('$500.00');
});

test('a credit that lands before the job records its payment still clears the top-up in flight', function () {
    Mail::fake();
    fakeAutoTopUpStripe(whileCreating: fn (array $intent) => sendStripeWebhook('payment_intent.succeeded', $intent));

    chargeAutoTopUpWallet($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($wallet->balance_micros)->toBe(159_800_000)
        ->and($wallet->auto_top_up_pending_payment_intent_id)->toBeNull()
        ->and($wallet->auto_top_up_pending_at)->toBeNull();
});

test('a top-up that would pass the monthly limit is skipped and the owner told once this month', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_monthly_limit_micros' => Micros::fromDollars(400)]);
    WalletTransaction::factory()->for($this->wallet)->create(['type' => TransactionType::AutoTopUp, 'operation' => null, 'amount_micros' => Micros::fromDollars(300), 'stripe_payment_intent_id' => 'pi_earlier']);

    chargeAutoTopUpWallet($this->wallet);
    chargeAutoTopUpWallet($this->wallet);

    expect($stripe->paymentIntentRequests())->toBeEmpty()
        ->and($this->wallet->fresh()->auto_top_up_enabled)->toBeTrue();
    Mail::assertQueuedCount(2);
    Mail::assertQueued(WalletAutoTopUpLimitReached::class, fn (WalletAutoTopUpLimitReached $mail): bool => $mail->monthTotalMicros === Micros::fromDollars(300)
        && $mail->monthlyLimitMicros === Micros::fromDollars(400)
        && $mail->amountMicros === $this->wallet->fresh()->auto_top_up_amount_micros);
    Mail::assertQueued(WalletAutoTopUpLimitReached::class, 1);
    Mail::assertQueued(WalletLowBalance::class, 1);
});

test('a top-up that reaches the monthly limit exactly charges the card without a limit email', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_monthly_limit_micros' => Micros::fromDollars(300)]);
    WalletTransaction::factory()->for($this->wallet)->create(['type' => TransactionType::AutoTopUp, 'operation' => null, 'amount_micros' => Micros::fromDollars(150), 'stripe_payment_intent_id' => 'pi_earlier']);

    chargeAutoTopUpWallet($this->wallet);

    expect($stripe->paymentIntentRequests())->toHaveCount(1);
    Mail::assertNotQueued(WalletAutoTopUpLimitReached::class);
});

test('a monthly limit equal to the amount is accepted', function () {
    fakeAutoTopUpStripe();

    $this->actingAs($this->owner)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => true, 'threshold' => 5, 'amount' => 20, 'monthly_limit' => 20])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($this->wallet->fresh()->auto_top_up_monthly_limit_micros)->toBe(20_000_000);
});

test('an amount equal to the threshold is accepted', function () {
    fakeAutoTopUpStripe();

    $this->actingAs($this->owner)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => true, 'threshold' => 20, 'amount' => 20, 'monthly_limit' => null])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($this->wallet->fresh()->auto_top_up_threshold_micros)->toBe(20_000_000);
});

test('the monthly limit warning goes out again the next month', function () {
    Mail::fake();
    fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_monthly_limit_micros' => Micros::fromDollars(100)]);

    chargeAutoTopUpWallet($this->wallet);
    $this->travelTo(now()->addMonthNoOverflow());
    chargeAutoTopUpWallet($this->wallet);

    Mail::assertQueued(WalletAutoTopUpLimitReached::class, 2);
});

test('this month of automatic top-ups follows the owner\'s calendar and counts the one in flight', function () {
    $this->owner->update(['timezone' => 'America/Sao_Paulo']);
    $firstOfMonth = now('UTC')->addMonthNoOverflow()->startOfMonth();
    WalletTransaction::factory()->for($this->wallet)->create(['type' => TransactionType::AutoTopUp, 'operation' => null, 'amount_micros' => Micros::fromDollars(150), 'stripe_payment_intent_id' => 'pi_last_month', 'created_at' => $firstOfMonth->subHours(5)]);
    WalletTransaction::factory()->for($this->wallet)->create(['type' => TransactionType::AutoTopUp, 'operation' => null, 'amount_micros' => Micros::fromDollars(150), 'stripe_payment_intent_id' => 'pi_this_month', 'created_at' => $firstOfMonth->addHours(2)]);
    $this->travelTo($firstOfMonth->addHours(2));

    $wallet = $this->wallet->fresh();

    expect($wallet->autoTopUpMonthTotalMicros())->toBe(Micros::fromDollars(300));

    $wallet->update(['auto_top_up_pending_at' => now(), 'auto_top_up_pending_payment_intent_id' => 'pi_in_flight', 'auto_top_up_pending_amount_micros' => Micros::fromDollars(150)]);

    expect($wallet->fresh()->autoTopUpMonthTotalMicros())->toBe(Micros::fromDollars(450));
});

test('a declined card turns auto top-up off, tells the owner and is acted on once', function (string $outcome) {
    Mail::fake();
    enablePostHog();
    Bus::fake([TrackWalletAutoTopUpFailed::class]);
    $stripe = fakeAutoTopUpStripe($outcome);

    chargeAutoTopUpWallet($this->wallet);
    sendStripeWebhook('payment_intent.payment_failed', [...data_get($stripe->paymentIntentRequests(), '0.params'), 'id' => 'pi_auto_1', 'status' => 'requires_payment_method']);

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_enabled)->toBeFalse()
        ->and($wallet->auto_top_up_failed_at)->not->toBeNull()
        ->and($wallet->auto_top_up_pending_payment_intent_id)->toBeNull()
        ->and($wallet->auto_top_up_pending_at)->toBeNull()
        ->and($wallet->balance_micros)->toBe(9_800_000);
    Mail::assertQueued(WalletAutoTopUpFailed::class, 1);
    Bus::assertDispatchedTimes(TrackWalletAutoTopUpFailed::class, 1);
    Bus::assertDispatched(TrackWalletAutoTopUpFailed::class, fn (TrackWalletAutoTopUpFailed $job): bool => $job->accountId === $this->account->id);
})->with(['declined', 'requires_action']);

test('a payment still processing waits for its webhook, which may decline it', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe('processing');

    chargeAutoTopUpWallet($this->wallet);

    expect($this->wallet->fresh()->auto_top_up_pending_payment_intent_id)->toBe('pi_auto_1');
    Mail::assertNothingQueued();

    sendStripeWebhook('payment_intent.payment_failed', [...data_get($stripe->paymentIntentRequests(), '0.params'), 'id' => 'pi_auto_1', 'status' => 'requires_payment_method']);

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_enabled)->toBeFalse()
        ->and($wallet->auto_top_up_pending_payment_intent_id)->toBeNull();
    Mail::assertQueued(WalletAutoTopUpFailed::class, 1);
});

test('a declined manual top-up leaves auto top-up and the one in flight alone', function () {
    Mail::fake();
    $this->wallet->update(['auto_top_up_pending_payment_intent_id' => 'pi_auto_in_flight', 'auto_top_up_pending_at' => now()]);
    fakeAutoTopUpStripe();

    sendStripeWebhook('payment_intent.payment_failed', [
        'id' => 'pi_manual',
        'object' => 'payment_intent',
        'status' => 'requires_payment_method',
        'metadata' => ['trypost_wallet_account_id' => $this->account->id, 'trypost_wallet_amount_micros' => '25000000', 'trypost_wallet_type' => 'top_up'],
    ]);

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_enabled)->toBeTrue()
        ->and($wallet->auto_top_up_failed_at)->toBeNull()
        ->and($wallet->auto_top_up_pending_payment_intent_id)->toBe('pi_auto_in_flight');
    Mail::assertNothingQueued();
});

test('a failure webhook for an earlier automatic top-up changes nothing', function () {
    Mail::fake();
    $this->wallet->update(['auto_top_up_pending_payment_intent_id' => 'pi_auto_in_flight', 'auto_top_up_pending_at' => now()]);
    fakeAutoTopUpStripe();

    sendStripeWebhook('payment_intent.payment_failed', [
        'id' => 'pi_auto_old',
        'object' => 'payment_intent',
        'status' => 'requires_payment_method',
        'metadata' => ['trypost_wallet_account_id' => $this->account->id, 'trypost_wallet_amount_micros' => '150000000', 'trypost_wallet_type' => 'auto_top_up'],
    ]);

    expect($this->wallet->fresh()->auto_top_up_enabled)->toBeTrue();
    Mail::assertNothingQueued();
});

test('a top-up credited for another payment leaves the automatic top-up in flight alone', function (string $type) {
    Mail::fake();
    Queue::fake([IssueWalletTopUpInvoice::class]);
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update([
        'auto_top_up_threshold_micros' => Micros::fromDollars(100),
        'auto_top_up_pending_payment_intent_id' => 'pi_in_flight',
        'auto_top_up_pending_at' => now(),
        'auto_top_up_pending_amount_micros' => Micros::fromDollars(150),
    ]);

    sendStripeWebhook('payment_intent.succeeded', [
        'id' => 'pi_other',
        'object' => 'payment_intent',
        'status' => 'succeeded',
        'amount' => 2500,
        'currency' => 'usd',
        'payment_method' => 'pm_saved_card',
        'metadata' => [
            'trypost_wallet_account_id' => $this->account->id,
            'trypost_wallet_amount_micros' => '25000000',
            'trypost_wallet_type' => $type,
            'trypost_wallet_payment_currency' => 'usd',
            'trypost_wallet_payment_amount' => '2500',
        ],
    ]);
    CheckWalletBalance::dispatchSync($this->wallet->fresh());

    $wallet = $this->wallet->fresh();

    expect($wallet->balance_micros)->toBe(Micros::fromDollars(35))
        ->and($wallet->transactions()->where('stripe_payment_intent_id', 'pi_other')->count())->toBe(1)
        ->and($wallet->auto_top_up_pending_payment_intent_id)->toBe('pi_in_flight')
        ->and($wallet->auto_top_up_pending_at)->not->toBeNull()
        ->and($stripe->paymentIntentRequests())->toBeEmpty();
})->with(['manual top-up' => 'top_up', 'earlier automatic top-up' => 'auto_top_up']);

test('an answer from Stripe for an attempt that was replaced meanwhile leaves the new reservation alone', function (string $outcome) {
    Mail::fake();
    $replacedAt = now()->addSecond();
    fakeAutoTopUpStripe($outcome, whileCreating: fn () => Wallet::query()->whereKey($this->wallet->id)->update([
        'auto_top_up_pending_at' => $replacedAt,
        'auto_top_up_pending_payment_intent_id' => null,
    ]));

    chargeAutoTopUpWallet($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_pending_payment_intent_id)->toBeNull()
        ->and($wallet->auto_top_up_pending_at?->getTimestamp())->toBe($replacedAt->getTimestamp())
        ->and($wallet->auto_top_up_enabled)->toBeTrue()
        ->and($wallet->auto_top_up_failed_at)->toBeNull();
    Mail::assertNotQueued(WalletAutoTopUpFailed::class);
})->with(['succeeded', 'declined', 'declined_without_intent']);

test('a declined automatic top-up on an account without an owner turns auto top-up off and emails no one', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe('declined');
    $this->account->forceFill(['owner_id' => null])->save();

    chargeAutoTopUpWallet($this->wallet->fresh());
    sendStripeWebhook('payment_intent.payment_failed', [...data_get($stripe->paymentIntentRequests(), '0.params'), 'id' => 'pi_auto_1', 'status' => 'requires_payment_method']);

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_enabled)->toBeFalse()
        ->and($wallet->auto_top_up_failed_at)->not->toBeNull();
    Mail::assertNothingQueued();
    Mail::assertNothingSent();
});

test('an automatic top-up over its monthly limit on an account without an owner charges nothing and emails no one', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_monthly_limit_micros' => Micros::fromDollars(100)]);
    $this->account->forceFill(['owner_id' => null])->save();

    chargeAutoTopUpWallet($this->wallet->fresh());

    expect($stripe->paymentIntentRequests())->toBeEmpty();
    Mail::assertNothingQueued();
    Mail::assertNothingSent();
});

test('turning auto top-up on below the threshold starts a top-up and clears an earlier failure', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_enabled' => false, 'auto_top_up_failed_at' => now()->subDay(), 'balance_micros' => Micros::fromDollars(3)]);

    $this->actingAs($this->owner)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => true, 'threshold' => 5, 'amount' => 20, 'monthly_limit' => null])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_enabled)->toBeTrue()
        ->and($wallet->auto_top_up_failed_at)->toBeNull()
        ->and($wallet->auto_top_up_threshold_micros)->toBe(5_000_000)
        ->and($wallet->auto_top_up_amount_micros)->toBe(20_000_000)
        ->and($wallet->auto_top_up_monthly_limit_micros)->toBeNull()
        ->and($stripe->paymentIntentRequests())->toHaveCount(1)
        ->and(data_get($stripe->paymentIntentRequests(), '0.params.amount'))->toBe(2000);
});

test('an owner working in another account\'s workspace sets auto top-up on their own account', function () {
    fakeAutoTopUpStripe();
    $elsewhere = Workspace::factory()->create();
    subscribeAccount($elsewhere->account);
    $elsewhere->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $elsewhere->id]);

    $this->actingAs($this->owner->fresh())
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => true, 'threshold' => 5, 'amount' => 20])
        ->assertSessionHasNoErrors();

    expect($this->wallet->fresh()->auto_top_up_amount_micros)->toBe(20_000_000)
        ->and(Wallet::query()->where('account_id', $elsewhere->account_id)->sole()->auto_top_up_enabled)->toBeFalse();
});

test('turning auto top-up off keeps the rule for next time', function () {
    $this->actingAs($this->owner)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => false])
        ->assertSessionHasNoErrors();

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_enabled)->toBeFalse()
        ->and($wallet->auto_top_up_threshold_micros)->toBe(10_000_000)
        ->and($wallet->auto_top_up_amount_micros)->toBe(150_000_000);
});

test('a refused charge starts a top-up and is tracked once an hour', function () {
    Mail::fake();
    enablePostHog();
    Bus::fake([TrackWalletChargeBlocked::class]);
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['balance_micros' => 0]);

    expect(fn () => chargeAutoTopUpWallet($this->wallet))->toThrow(InsufficientBalanceException::class)
        ->and(fn () => app(ChargeWallet::class)->assertCovers($this->account, 15_000, Operation::XPostCreate))->toThrow(InsufficientBalanceException::class)
        ->and($stripe->paymentIntentRequests())->toHaveCount(1);
    Bus::assertDispatchedTimes(TrackWalletChargeBlocked::class, 1);
    Bus::assertDispatched(TrackWalletChargeBlocked::class, fn (TrackWalletChargeBlocked $job): bool => $job->accountId === $this->account->id
        && $job->operation === Operation::XPostCreateWithLink);

    $this->travelTo(now()->addHour()->addMinute());

    expect(fn () => chargeAutoTopUpWallet($this->wallet))->toThrow(InsufficientBalanceException::class);
    Bus::assertDispatchedTimes(TrackWalletChargeBlocked::class, 2);
});

test('a low balance without auto top-up emails the owner once until the next credit', function () {
    Mail::fake();
    fakeAutoTopUpStripe();
    creditAutoTopUpWallet($this->wallet);
    $this->wallet->update(['auto_top_up_enabled' => false, 'auto_top_up_threshold_micros' => null, 'balance_micros' => 5_100_000]);

    chargeAutoTopUpWallet($this->wallet);
    chargeAutoTopUpWallet($this->wallet);

    Mail::assertQueued(WalletLowBalance::class, 1);
    Mail::assertQueued(WalletLowBalance::class, fn (WalletLowBalance $mail): bool => $mail->hasTo($this->owner->email));

    sendStripeWebhook('payment_intent.succeeded', [
        'id' => 'pi_manual',
        'object' => 'payment_intent',
        'status' => 'succeeded',
        'amount' => 20,
        'currency' => 'usd',
        'payment_method' => 'pm_saved_card',
        'metadata' => ['trypost_wallet_account_id' => $this->account->id, 'trypost_wallet_amount_micros' => '200000', 'trypost_wallet_type' => 'top_up', 'trypost_wallet_payment_currency' => 'usd', 'trypost_wallet_payment_amount' => '20'],
    ]);
    chargeAutoTopUpWallet($this->wallet);

    Mail::assertQueued(WalletLowBalance::class, 2);
});

test('a balance above five dollars but below the threshold of a switched-off auto top-up is low', function () {
    Mail::fake();
    fakeAutoTopUpStripe();
    creditAutoTopUpWallet($this->wallet);
    $this->wallet->update(['auto_top_up_enabled' => false]);

    chargeAutoTopUpWallet($this->wallet);

    Mail::assertQueued(WalletLowBalance::class, 1);
});

test('a wallet that was never credited is not warned about its low balance', function () {
    Mail::fake();
    $this->wallet->update(['auto_top_up_enabled' => false, 'balance_micros' => 0]);

    CheckWalletBalance::dispatchSync($this->wallet);

    Mail::assertNothingQueued();
    expect($this->wallet->fresh()->low_balance_notified_at)->toBeNull();
});

test('a wallet credited by an admin adjustment is warned about its low balance', function () {
    Mail::fake();
    $this->wallet->update(['auto_top_up_enabled' => false, 'balance_micros' => 0]);
    WalletTransaction::factory()->create(['wallet_id' => $this->wallet->id, 'type' => TransactionType::Adjustment, 'operation' => null, 'unit_price_micros' => null, 'amount_micros' => 1_000_000, 'balance_after_micros' => 1_000_000]);

    CheckWalletBalance::dispatchSync($this->wallet);

    Mail::assertQueued(WalletLowBalance::class, 1);
});

test('a wallet without an owner is not warned about its low balance', function () {
    Mail::fake();
    creditAutoTopUpWallet($this->wallet);
    $this->wallet->update(['auto_top_up_enabled' => false, 'balance_micros' => 0]);
    $this->account->forceFill(['owner_id' => null])->save();

    CheckWalletBalance::dispatchSync($this->wallet);

    Mail::assertNothingQueued();
});

test('a top-up reserved over an hour ago without a payment asks Stripe again under the same key and amount', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe('down');
    $this->wallet->update(['balance_micros' => 9_000_000]);

    expect(fn () => (new TopUpWalletAutomatically($this->wallet))->handle(app(FailWalletAutoTopUp::class)))->toThrow(ApiErrorException::class);

    $this->wallet->update(['auto_top_up_amount_micros' => Micros::fromDollars(40)]);
    $this->travelTo(now()->addMinutes(61));
    $stripe->outcome = 'succeeded';

    CheckWalletBalance::dispatchSync($this->wallet);

    $requests = collect($stripe->paymentIntentRequests());

    expect($requests)->toHaveCount(2)
        ->and($requests->pluck('idempotency_key')->unique())->toHaveCount(1)
        ->and(data_get($requests->last(), 'params.amount'))->toBe(15000)
        ->and($this->wallet->fresh()->auto_top_up_pending_payment_intent_id)->toBe('pi_auto_2');
});

test('a reservation left by a failed attempt is dropped without paying once auto top-up is off', function (array $state) {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe('down');
    $this->wallet->update(['balance_micros' => 9_000_000]);
    expect(fn () => (new TopUpWalletAutomatically($this->wallet))->handle(app(FailWalletAutoTopUp::class)))->toThrow(ApiErrorException::class);

    $this->wallet->update($state);
    $this->travelTo(now()->addMinutes(61));
    $stripe->outcome = 'succeeded';

    CheckWalletBalance::dispatchSync($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($stripe->paymentIntentRequests())->toHaveCount(1)
        ->and($wallet->auto_top_up_pending_at)->toBeNull()
        ->and($wallet->auto_top_up_pending_amount_micros)->toBeNull();
    Mail::assertNotQueued(WalletAutoToppedUp::class);
})->with([
    'switched off' => [['auto_top_up_enabled' => false]],
    'failed' => [['auto_top_up_failed_at' => now()]],
    'no card' => [['auto_top_up_payment_method_id' => null]],
]);

test('a reservation Stripe never answered for a day turns auto top-up off instead of asking again', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['balance_micros' => 9_000_000, 'auto_top_up_pending_at' => now()->subHours(23)->subMinute(), 'auto_top_up_pending_amount_micros' => 150_000_000]);

    CheckWalletBalance::dispatchSync($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($stripe->paymentIntentRequests())->toBeEmpty()
        ->and($wallet->auto_top_up_pending_at)->toBeNull()
        ->and($wallet->auto_top_up_enabled)->toBeFalse()
        ->and($wallet->auto_top_up_failed_at)->not->toBeNull();
    Mail::assertQueued(WalletAutoTopUpFailed::class, 1);
});

test('a top-up over an hour old that Stripe says succeeded is credited once and no other starts', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['balance_micros' => 9_000_000, 'auto_top_up_pending_payment_intent_id' => 'pi_late', 'auto_top_up_pending_at' => now()->subMinutes(61), 'auto_top_up_pending_amount_micros' => 150_000_000]);
    $stripe->retrievedIntentMetadata = ['trypost_wallet_account_id' => $this->account->id, 'trypost_wallet_amount_micros' => '150000000', 'trypost_wallet_type' => 'auto_top_up', 'trypost_wallet_payment_currency' => 'usd', 'trypost_wallet_payment_amount' => '15000'];

    CheckWalletBalance::dispatchSync($this->wallet);
    sendStripeWebhook('payment_intent.succeeded', ['id' => 'pi_late', 'object' => 'payment_intent', 'status' => 'succeeded', 'payment_method' => 'pm_saved_card', 'metadata' => $stripe->retrievedIntentMetadata]);

    $wallet = $this->wallet->fresh();

    expect($wallet->balance_micros)->toBe(159_000_000)
        ->and($wallet->transactions()->count())->toBe(1)
        ->and($wallet->auto_top_up_pending_at)->toBeNull()
        ->and($stripe->paymentIntentRequests())->toBeEmpty();
    Mail::assertQueued(WalletAutoToppedUp::class, 1);
});

test('a top-up over an hour old that Stripe charged other than quoted credits nothing, keeps its reservation and is logged', function () {
    Mail::fake();
    Log::spy();
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['balance_micros' => 9_000_000, 'auto_top_up_pending_payment_intent_id' => 'pi_late', 'auto_top_up_pending_at' => now()->subMinutes(61), 'auto_top_up_pending_amount_micros' => 150_000_000]);
    $stripe->retrievedIntentMetadata = ['trypost_wallet_account_id' => $this->account->id, 'trypost_wallet_amount_micros' => '150000000', 'trypost_wallet_type' => 'auto_top_up', 'trypost_wallet_payment_currency' => 'usd', 'trypost_wallet_payment_amount' => '14000'];

    CheckWalletBalance::dispatchSync($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($wallet->balance_micros)->toBe(9_000_000)
        ->and($wallet->transactions()->count())->toBe(0)
        ->and($wallet->auto_top_up_pending_payment_intent_id)->toBe('pi_late')
        ->and($stripe->paymentIntentRequests())->toBeEmpty();
    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => data_get($context, 'payment_intent_id') === 'pi_late');
    Mail::assertNotQueued(WalletAutoToppedUp::class);
});

test('a top-up over an hour old that Stripe still processes stays in flight', function () {
    $stripe = fakeAutoTopUpStripe();
    $stripe->retrievedIntentStatus = 'processing';
    $this->wallet->update(['balance_micros' => 9_000_000, 'auto_top_up_pending_payment_intent_id' => 'pi_slow', 'auto_top_up_pending_at' => now()->subMinutes(61), 'auto_top_up_pending_amount_micros' => 150_000_000]);

    CheckWalletBalance::dispatchSync($this->wallet);

    expect($stripe->paymentIntentRequests())->toBeEmpty()
        ->and($this->wallet->fresh()->auto_top_up_pending_payment_intent_id)->toBe('pi_slow');
});

test('a top-up over an hour old that Stripe cancelled turns auto top-up off', function (string $status) {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $stripe->retrievedIntentStatus = $status;
    $this->wallet->update(['balance_micros' => 9_000_000, 'auto_top_up_pending_payment_intent_id' => 'pi_dead', 'auto_top_up_pending_at' => now()->subMinutes(61), 'auto_top_up_pending_amount_micros' => 150_000_000]);

    CheckWalletBalance::dispatchSync($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($stripe->paymentIntentRequests())->toBeEmpty()
        ->and($wallet->auto_top_up_enabled)->toBeFalse()
        ->and($wallet->auto_top_up_pending_payment_intent_id)->toBeNull();
    Mail::assertQueued(WalletAutoTopUpFailed::class, 1);
})->with(['canceled', 'requires_payment_method', 'requires_action']);

test('a card Stripe no longer knows turns auto top-up off', function (string $outcome) {
    Mail::fake();
    fakeAutoTopUpStripe($outcome);

    chargeAutoTopUpWallet($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_enabled)->toBeFalse()
        ->and($wallet->auto_top_up_failed_at)->not->toBeNull()
        ->and($wallet->auto_top_up_pending_at)->toBeNull();
    Mail::assertQueued(WalletAutoTopUpFailed::class, 1);
})->with(['card gone' => 'detached', 'customer gone' => 'customer_gone']);

test('a refusal ends the attempt that sent it, whether or not Stripe names its payment', function (string $outcome) {
    Mail::fake();
    fakeAutoTopUpStripe($outcome);

    chargeAutoTopUpWallet($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_enabled)->toBeFalse()
        ->and($wallet->auto_top_up_failed_at)->not->toBeNull()
        ->and($wallet->auto_top_up_pending_at)->toBeNull()
        ->and($wallet->auto_top_up_pending_amount_micros)->toBeNull()
        ->and($wallet->auto_top_up_pending_payment_intent_id)->toBeNull();
    Mail::assertQueued(WalletAutoTopUpFailed::class, 1);
})->with([
    'declined without its payment' => 'declined_without_intent',
    'card gone with its payment' => 'detached_with_intent',
]);

test('a top-up that runs out of tries on a passing Stripe error keeps auto top-up and its reservation', function (string $outcome) {
    Mail::fake();
    fakeAutoTopUpStripe($outcome);
    $this->wallet->update(['balance_micros' => 9_000_000]);
    $job = new TopUpWalletAutomatically($this->wallet);

    foreach (range(1, $job->tries) as $try) {
        expect(fn () => $job->handle(app(FailWalletAutoTopUp::class)))->toThrow(ApiErrorException::class);
    }

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_enabled)->toBeTrue()
        ->and($wallet->auto_top_up_failed_at)->toBeNull()
        ->and($wallet->auto_top_up_pending_at)->not->toBeNull()
        ->and($wallet->auto_top_up_pending_amount_micros)->toBe(150_000_000);
    Mail::assertNothingQueued();
})->with(['down', 'rate_limited', 'other_missing']);

test('a top-up Stripe no longer knows clears its reservation without failing auto top-up', function () {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $stripe->retrievedIntentStatus = 'missing';
    $this->wallet->update(['balance_micros' => 159_000_000, 'auto_top_up_pending_payment_intent_id' => 'pi_gone', 'auto_top_up_pending_at' => now()->subMinutes(61), 'auto_top_up_pending_amount_micros' => 150_000_000]);

    CheckWalletBalance::dispatchSync($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_pending_payment_intent_id)->toBeNull()
        ->and($wallet->auto_top_up_enabled)->toBeTrue();
    Mail::assertNothingQueued();
});

test('a top-up Stripe cannot be asked about now stays in flight', function (string $status) {
    $stripe = fakeAutoTopUpStripe();
    $stripe->retrievedIntentStatus = $status;
    $this->wallet->update(['balance_micros' => 9_000_000, 'auto_top_up_pending_payment_intent_id' => 'pi_unknown', 'auto_top_up_pending_at' => now()->subMinutes(61), 'auto_top_up_pending_amount_micros' => 150_000_000]);

    CheckWalletBalance::dispatchSync($this->wallet);

    expect($this->wallet->fresh()->auto_top_up_pending_payment_intent_id)->toBe('pi_unknown');
})->with(['Stripe down' => 'unreadable', 'rate limited' => 'rate_limited']);

test('every hour each wallet with a top-up in flight over an hour is checked', function () {
    Queue::fake([CheckWalletBalance::class]);
    $this->wallet->update(['auto_top_up_pending_payment_intent_id' => 'pi_stale', 'auto_top_up_pending_at' => now()->subMinutes(61)]);
    Wallet::factory()->create(['auto_top_up_pending_payment_intent_id' => 'pi_fresh', 'auto_top_up_pending_at' => now()->subMinutes(30)]);
    Wallet::factory()->create();

    (new CheckStaleWalletAutoTopUps)->handle();

    Queue::assertPushed(CheckWalletBalance::class, 1);
    Queue::assertPushed(CheckWalletBalance::class, fn (CheckWalletBalance $job): bool => $job->wallet->is($this->wallet));

    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event): bool => str_contains((string) $event->description, CheckStaleWalletAutoTopUps::class));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('0 * * * *');
});

test('a self-hosted install never runs the check for wallets in flight', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->description, CheckStaleWalletAutoTopUps::class));

    expect($event->filtersPass(app()))->toBeTrue();

    config()->set('trypost.self_hosted', true);

    expect($event->filtersPass(app()))->toBeFalse();
});

test('the month total of a wallet whose owner is gone falls back to the default time zone instead of failing', function () {
    $this->account->forceFill(['owner_id' => null])->save();

    expect(Wallet::query()->find($this->wallet->id)->autoTopUpMonthTotalMicros())->toBe(0);
});

test('an automatic top-up is queued once per wallet for five minutes', function () {
    Queue::fake([TopUpWalletAutomatically::class]);
    $other = Wallet::factory()->create();

    TopUpWalletAutomatically::dispatch($this->wallet);
    TopUpWalletAutomatically::dispatch($this->wallet);
    TopUpWalletAutomatically::dispatch($other);

    Queue::assertPushedTimes(TopUpWalletAutomatically::class, 2);

    $this->travel(301)->seconds();
    TopUpWalletAutomatically::dispatch($this->wallet);

    Queue::assertPushedTimes(TopUpWalletAutomatically::class, 3);
});

test('a top-up in flight for under an hour holds the next one back', function () {
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['balance_micros' => 9_000_000, 'auto_top_up_pending_payment_intent_id' => 'pi_recent', 'auto_top_up_pending_at' => now()->subMinutes(59)]);

    CheckWalletBalance::dispatchSync($this->wallet);

    expect($stripe->paymentIntentRequests())->toBeEmpty()
        ->and($this->wallet->fresh()->auto_top_up_pending_payment_intent_id)->toBe('pi_recent');
});

test('a retried top-up sends the same idempotency key and a new attempt sends another', function () {
    $stripe = fakeAutoTopUpStripe('down');
    $this->wallet->update(['balance_micros' => 9_000_000]);
    $job = new TopUpWalletAutomatically($this->wallet);

    expect(fn () => $job->handle(app(FailWalletAutoTopUp::class)))->toThrow(ApiErrorException::class);

    $stripe->outcome = 'succeeded';
    $job->handle(app(FailWalletAutoTopUp::class));

    $this->travelTo(now()->addMinutes(61));
    $this->wallet->fresh()->update(['auto_top_up_pending_payment_intent_id' => null, 'auto_top_up_pending_at' => null]);
    $this->travelTo(now()->addSecond());
    $job->handle(app(FailWalletAutoTopUp::class));

    $keys = collect($stripe->paymentIntentRequests())->pluck('idempotency_key');

    expect($keys)->toHaveCount(3)
        ->and($keys->get(0))->toBe($keys->get(1))
        ->and($keys->get(2))->not->toBe($keys->get(1));
});

test('auto top-up never starts without a saved card, switched off, after a failure or above the threshold', function (array $state) {
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['balance_micros' => 9_000_000, ...$state]);

    CheckWalletBalance::dispatchSync($this->wallet);
    (new TopUpWalletAutomatically($this->wallet))->handle(app(FailWalletAutoTopUp::class));

    expect($stripe->paymentIntentRequests())->toBeEmpty();
})->with([
    'no saved card' => [['auto_top_up_payment_method_id' => null]],
    'switched off' => [['auto_top_up_enabled' => false]],
    'failed' => [['auto_top_up_failed_at' => now()]],
    'above the threshold' => [['balance_micros' => 10_000_000]],
]);

test('the auto top-up rule is validated', function (array $input, string $field, string $message) {
    $this->actingAs($this->owner)
        ->putJson(route('app.billing.wallet.auto-top-up.update'), $input)
        ->assertOnlyJsonValidationErrors([$field])
        ->assertJsonValidationErrors([$field => $message]);
})->with([
    'enabled missing' => [[], 'enabled', 'The enabled field is required.'],
    'threshold missing' => [['enabled' => true, 'amount' => 10], 'threshold', 'Enter the balance to top up at.'],
    'threshold under five' => [['enabled' => true, 'threshold' => 4, 'amount' => 10], 'threshold', 'Enter a balance from $5.00 to $1,000.00.'],
    'threshold over a thousand' => [['enabled' => true, 'threshold' => 1001, 'amount' => 10], 'threshold', 'Enter a balance from $5.00 to $1,000.00.'],
    'threshold not whole' => [['enabled' => true, 'threshold' => 5.5, 'amount' => 10], 'threshold', 'Enter a balance from $5.00 to $1,000.00.'],
    'amount missing' => [['enabled' => true, 'threshold' => 5], 'amount', 'Choose an amount from $10.00 to $1,000.00.'],
    'amount under ten' => [['enabled' => true, 'threshold' => 5, 'amount' => 9], 'amount', 'Choose an amount from $10.00 to $1,000.00.'],
    'amount over a thousand' => [['enabled' => true, 'threshold' => 5, 'amount' => 1001], 'amount', 'Choose an amount from $10.00 to $1,000.00.'],
    'amount under the threshold' => [['enabled' => true, 'threshold' => 100, 'amount' => 20], 'amount', 'Add at least $100.00 each time, so one top-up brings your balance back to $100.00.'],
    'limit under the amount' => [['enabled' => true, 'threshold' => 5, 'amount' => 20, 'monthly_limit' => 19], 'monthly_limit', 'Set a monthly limit at least as high as the amount you add.'],
    'limit over the cap' => [['enabled' => true, 'threshold' => 5, 'amount' => 20, 'monthly_limit' => 100_001], 'monthly_limit', 'Enter a monthly limit of up to $100,000.00.'],
    'limit not whole' => [['enabled' => true, 'threshold' => 5, 'amount' => 20, 'monthly_limit' => 25.5], 'monthly_limit', 'Enter a monthly limit of up to $100,000.00.'],
]);

test('turning auto top-up on without a saved card asks for a top-up first', function () {
    $this->wallet->update(['auto_top_up_enabled' => false, 'auto_top_up_payment_method_id' => null]);

    $this->actingAs($this->owner)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => true, 'threshold' => 5, 'amount' => 10])
        ->assertSessionHasErrors(['enabled' => __('billing.wallet.auto_top_up.needs_card')]);

    expect($this->wallet->fresh()->auto_top_up_enabled)->toBeFalse();
});

test('only the account owner changes auto top-up', function () {
    $member = User::factory()->create(['account_id' => $this->account->id]);
    $this->workspace->members()->attach($member->id, membershipPivot('admin'));
    $member->update(['current_workspace_id' => $this->workspace->id]);

    $this->actingAs($member)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => false])
        ->assertForbidden();

    expect($this->wallet->fresh()->auto_top_up_enabled)->toBeTrue();
});

test('a self-hosted install has no auto top-up', function () {
    config()->set('trypost.self_hosted', true);

    $this->actingAs($this->owner)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => false])
        ->assertNotFound();
});
