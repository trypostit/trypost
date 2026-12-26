<?php

declare(strict_types=1);

use App\Actions\Admin\Wallet\AdjustWallet;
use App\Actions\Wallet\ChargeWallet;
use App\Actions\Wallet\ChargeWalletAutoTopUp;
use App\Actions\Wallet\RecordWalletEntry;
use App\Actions\Wallet\ReserveWalletAutoTopUp;
use App\Actions\Wallet\ResolveStaleWalletAutoTopUp;
use App\Actions\Wallet\ReverseWalletTopUp;
use App\Actions\Wallet\SettleWalletCharge;
use App\Enums\Billing\Currency;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Exceptions\Wallet\ExchangeRateUnavailableException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Jobs\PostHog\CaptureAccountEvent;
use App\Jobs\PostHog\TrackWalletAutoTopUpFailed;
use App\Jobs\PostHog\TrackWalletChargeBlocked;
use App\Jobs\Wallet\CheckWalletBalance;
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
use App\Support\Wallet\WalletLock;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiErrorException;
use Tests\FakeAutoTopUpStripeClient;

function fakeAutoTopUpStripe(string $outcome = 'succeeded', ?Closure $whileCharging = null): FakeAutoTopUpStripeClient
{
    config(['cashier.secret' => 'sk_test_fake']);

    $client = new FakeAutoTopUpStripeClient($outcome, $whileCharging);
    ApiRequestor::setHttpClient($client);
    $client->quote = fakeStripeFxQuote();

    return $client;
}

function chargeAutoTopUpWallet(Wallet $wallet, Operation $operation = Operation::XPostCreateWithLink): void
{
    app(ChargeWallet::class)->execute($wallet->account, $operation, 1);
}

function recordEarlierAutoTopUp(Wallet $wallet, int $amountMicros, string $paymentIntentId): void
{
    WalletLock::run($wallet->id, fn (Wallet $locked): WalletTransaction => app(RecordWalletEntry::class)->execute($locked, TransactionType::AutoTopUp, $amountMicros, ['stripe_payment_intent_id' => $paymentIntentId]));
}

/**
 * @return array<string, string>
 */
function reversedTopUpMetadata(Wallet $wallet): array
{
    return [
        'trypost_wallet_account_id' => $wallet->account_id,
        'trypost_wallet_amount_micros' => '5000000',
        'trypost_wallet_type' => 'auto_top_up',
        'trypost_wallet_payment_currency' => 'usd',
        'trypost_wallet_payment_amount' => '500',
    ];
}

function runAutoTopUp(TopUpWalletAutomatically $job): void
{
    $job->handle(app(ReserveWalletAutoTopUp::class), app(ChargeWalletAutoTopUp::class));
}

beforeEach(function (): void {
    Cache::flush();
    $this->travelTo(now('UTC')->addMonthNoOverflow()->startOfMonth()->addDays(14)->setTime(12, 0));

    $this->owner = workspaceOwner(['timezone' => 'UTC']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->account = $this->workspace->account;
    subscribeAccount($this->account);
    $this->account->forceFill(['stripe_id' => 'cus_wallet'])->save();
    $this->wallet = $this->account->wallet;
    $this->wallet->update([
        'auto_top_up_enabled' => true,
        'auto_top_up_threshold_micros' => Micros::fromDollars(10),
        'auto_top_up_amount_micros' => Micros::fromDollars(150),
        'auto_top_up_payment_method_id' => 'pm_saved_card',
    ]);
    fundWalletThroughLedger($this->wallet, Micros::fromDollars(10));
});

afterEach(fn () => expect(walletLedgerFailedChecks($this->wallet))->toBe([]));

test('a charge that drops the balance below the threshold charges the saved card once', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();

    chargeAutoTopUpWallet($this->wallet);
    chargeAutoTopUpWallet($this->wallet);

    $requests = $stripe->chargeRequests();
    $wallet = $this->wallet->fresh();

    expect($requests)->toHaveCount(1)
        ->and(data_get($requests, '0.params.amount'))->toBe(15000)
        ->and(data_get($requests, '0.params.currency'))->toBe('usd')
        ->and(data_get($requests, '0.params.customer'))->toBe('cus_wallet')
        ->and(data_get($requests, '0.params.payment_method'))->toBe('pm_saved_card')
        ->and(data_get($requests, '0.params.off_session'))->toBe('true')
        ->and(data_get($requests, '0.invoice'))->toBe('in_auto_1')
        ->and(data_get($stripe->invoices, 'in_auto_1.status'))->toBe('paid')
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

test('an automatic top-up is charged through one invoice, with a single payment and no canceled one', function (): void {
    Mail::fake();
    $this->owner->update(['locale' => 'pt-BR']);
    $stripe = fakeAutoTopUpStripe();

    chargeAutoTopUpWallet($this->wallet);
    sendStripeWebhook('payment_intent.succeeded', $stripe->paidIntent('pi_auto_1'));

    $requests = collect($stripe->requests)->reject(fn (array $request): bool => Str::startsWith($request['path'], 'v1/payment_methods'))->values();
    $metadata = data_get($requests, '0.params.metadata');

    expect($requests->map(fn (array $request): string => "{$request['method']} {$request['path']}")->all())->toBe([
        'post v1/invoices',
        'post v1/invoiceitems',
        'get v1/invoices/in_auto_1',
        'post v1/invoices/in_auto_1/finalize',
        'post v1/payment_intents/pi_auto_1',
        'post v1/invoices/in_auto_1/pay',
    ])
        ->and(data_get($requests, '0.params'))->toMatchArray([
            'customer' => 'cus_wallet',
            'currency' => 'usd',
            'collection_method' => 'charge_automatically',
            'auto_advance' => 'false',
            'pending_invoice_items_behavior' => 'exclude',
            'payment_settings' => ['payment_method_types' => ['card']],
        ])
        ->and($metadata)->toMatchArray(['trypost_wallet_account_id' => $this->account->id, 'trypost_wallet_type' => 'auto_top_up'])
        ->and(data_get($requests, '1.params'))->toBe(['customer' => 'cus_wallet', 'invoice' => 'in_auto_1', 'currency' => 'usd', 'amount' => 15000, 'description' => 'Saldo TryPost: US$ 150,00'])
        ->and(data_get($requests, '3.params.auto_advance'))->toBe('false')
        ->and(data_get($requests, '4.params'))->toBe(['metadata' => $metadata])
        ->and(data_get($requests, '5.params'))->toBe(['payment_method' => 'pm_saved_card', 'off_session' => 'true'])
        ->and($stripe->invoices)->toHaveCount(1)
        ->and(data_get($stripe->invoices, 'in_auto_1.status'))->toBe('paid')
        ->and($this->wallet->fresh()->balance_micros)->toBe(159_800_000)
        ->and($this->wallet->transactions()->where('type', TransactionType::AutoTopUp)->sole()->stripe_payment_intent_id)->toBe('pi_auto_1');
});

test('a top-up Stripe fails at any step is resumed on the same invoice and charges the card once', function (string $failure, string $step): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $stripe->{$failure} = [$step => 1];
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $job = new TopUpWalletAutomatically($this->wallet);

    expect(fn () => runAutoTopUp($job))->toThrow(ApiErrorException::class);
    expect($this->wallet->fresh()->auto_top_up_enabled)->toBeTrue();

    runAutoTopUp($job);

    expect($this->wallet->fresh()->auto_top_up_pending_payment_intent_id)->toBe('pi_auto_1');

    sendStripeWebhook('payment_intent.succeeded', $stripe->paidIntent('pi_auto_1'));

    $wallet = $this->wallet->fresh();

    expect($stripe->chargeRequests())->toHaveCount(1)
        ->and(data_get($stripe->chargeRequests(), '0.params.amount'))->toBe(15000)
        ->and($stripe->invoices)->toHaveCount(1)
        ->and(data_get($stripe->invoices, 'in_auto_1.status'))->toBe('paid')
        ->and($wallet->balance_micros)->toBe(159_000_000)
        ->and($wallet->transactions()->where('type', TransactionType::AutoTopUp)->count())->toBe(1)
        ->and($wallet->auto_top_up_enabled)->toBeTrue()
        ->and($wallet->auto_top_up_pending_at)->toBeNull();
    Mail::assertNotQueued(WalletAutoTopUpFailed::class);
})->with(['refused' => 'refusals', 'answer lost' => 'lostResponses'])
    ->with(['invoices.create', 'item.create', 'invoices.read', 'invoices.finalize', 'payment_intents.update', 'invoices.pay']);

test('a payment whose answer is lost but whose webhook credits it ends the attempt without charging again', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe(whileCharging: fn (array $intent) => sendStripeWebhook('payment_intent.succeeded', $intent));
    $stripe->lostResponses = ['invoices.pay' => 1];
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $job = new TopUpWalletAutomatically($this->wallet);

    expect(fn () => runAutoTopUp($job))->toThrow(ApiErrorException::class);

    runAutoTopUp($job);

    $wallet = $this->wallet->fresh();

    expect($stripe->chargeRequests())->toHaveCount(1)
        ->and($wallet->balance_micros)->toBe(159_000_000)
        ->and($wallet->transactions()->where('type', TransactionType::AutoTopUp)->count())->toBe(1)
        ->and($wallet->auto_top_up_pending_at)->toBeNull()
        ->and($wallet->auto_top_up_pending_payment_intent_id)->toBeNull();
    Mail::assertQueued(WalletAutoToppedUp::class, 1);
});

test('a decline whose webhook arrives before its answer is acted on once', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe('declined', whileCharging: fn (array $intent) => sendStripeWebhook('payment_intent.payment_failed', [...$intent, 'status' => 'requires_payment_method']));

    chargeAutoTopUpWallet($this->wallet);

    expect($this->wallet->fresh()->auto_top_up_enabled)->toBeFalse()
        ->and($this->wallet->fresh()->auto_top_up_pending_at)->toBeNull()
        ->and(data_get($stripe->invoices, 'in_auto_1.status'))->toBe('void');
    Mail::assertQueued(WalletAutoTopUpFailed::class, 1);
});

test('a top-up whose card is refused voids its invoice', function (string $outcome): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe($outcome);

    chargeAutoTopUpWallet($this->wallet);

    $wallet = $this->wallet->fresh();

    expect(collect($stripe->invoices)->pluck('status')->all())->toBe(['void'])
        ->and($wallet->auto_top_up_enabled)->toBeFalse()
        ->and($wallet->auto_top_up_pending_at)->toBeNull()
        ->and($wallet->balance_micros)->toBe(9_800_000)
        ->and($wallet->transactions()->where('type', TransactionType::AutoTopUp)->count())->toBe(0);
    Mail::assertQueued(WalletAutoTopUpFailed::class, 1);
})->with(['declined' => 'declined', 'needs authentication' => 'requires_action', 'card gone' => 'detached']);

test('a refused top-up whose invoice Stripe cannot void now is still failed and never charged again', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe('declined');
    $stripe->refusals = ['invoices.void' => 1];

    chargeAutoTopUpWallet($this->wallet);

    expect($stripe->chargeRequests())->toHaveCount(1)
        ->and($this->wallet->fresh()->auto_top_up_enabled)->toBeFalse()
        ->and($this->wallet->fresh()->auto_top_up_pending_at)->toBeNull();
    Mail::assertQueued(WalletAutoTopUpFailed::class, 1);
});

test('a customer with a subscription credit or debt on Stripe is charged exactly the top-up, without an invoice', function (int $credit): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $stripe->subscriptionCreditMinorUnits = $credit;

    chargeAutoTopUpWallet($this->wallet);

    expect($this->wallet->fresh()->auto_top_up_pending_payment_intent_id)->toBe('pi_auto_1');

    sendStripeWebhook('payment_intent.succeeded', $stripe->paidIntent('pi_auto_1'));

    $charges = $stripe->chargeRequests();

    expect($charges)->toHaveCount(1)
        ->and(data_get($charges, '0.invoice'))->toBeNull()
        ->and(data_get($charges, '0.params'))->toMatchArray([
            'amount' => 15000,
            'currency' => 'usd',
            'customer' => 'cus_wallet',
            'payment_method' => 'pm_saved_card',
            'payment_method_types' => ['card'],
            'off_session' => 'true',
            'confirm' => 'true',
        ])
        ->and(collect($stripe->invoices)->pluck('status')->all())->toBe(['deleted'])
        ->and($this->wallet->fresh()->balance_micros)->toBe(159_800_000);
})->with(['credit under the top-up' => 400, 'credit over the top-up' => 50_000, 'a debt' => -300]);

test('a top-up of a customer with a subscription credit that Stripe fails midway charges the card once', function (string $failure, string $step): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $stripe->subscriptionCreditMinorUnits = 400;
    $stripe->{$failure} = [$step => 1];
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $job = new TopUpWalletAutomatically($this->wallet);

    expect(fn () => runAutoTopUp($job))->toThrow(ApiErrorException::class);

    runAutoTopUp($job);
    sendStripeWebhook('payment_intent.succeeded', $stripe->paidIntent('pi_auto_1'));

    expect(collect($stripe->chargeRequests())->pluck('idempotency_key')->unique())->toHaveCount(1)
        ->and(collect($stripe->invoices)->pluck('status')->all())->toBe(['deleted'])
        ->and($this->wallet->fresh()->balance_micros)->toBe(159_000_000)
        ->and($this->wallet->transactions()->where('type', TransactionType::AutoTopUp)->count())->toBe(1);
})->with(['refused' => 'refusals', 'answer lost' => 'lostResponses'])
    ->with(['invoices.delete', 'payment_intents.create']);

test('a customer with a subscription credit whose card is refused has auto top-up turned off', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe('declined');
    $stripe->subscriptionCreditMinorUnits = 400;

    chargeAutoTopUpWallet($this->wallet);

    expect($this->wallet->fresh()->auto_top_up_enabled)->toBeFalse()
        ->and($this->wallet->fresh()->auto_top_up_pending_at)->toBeNull();
    Mail::assertQueued(WalletAutoTopUpFailed::class, 1);
});

test('a card that paid in reais is charged in reais for the dollars of the top-up, at the rate stored with the reservation', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_currency' => Currency::Brl]);

    chargeAutoTopUpWallet($this->wallet);
    sendStripeWebhook('payment_intent.succeeded', $stripe->paidIntent('pi_auto_1'));

    $request = data_get($stripe->chargeRequests(), 0);

    expect(data_get($request, 'params.amount'))->toBe(81_482)
        ->and(data_get($request, 'params.currency'))->toBe('brl')
        ->and(data_get($request, 'params.metadata'))->toMatchArray([
            'trypost_wallet_amount_micros' => 150_000_000,
            'trypost_wallet_payment_currency' => 'brl',
            'trypost_wallet_payment_amount' => 81_482,
            'trypost_wallet_rate' => '5.4321',
        ])
        ->and(data_get($request, 'params'))->not->toHaveKey('payment_method_options')
        ->and($this->wallet->fresh()->balance_micros)->toBe(159_800_000)
        ->and($stripe->invoices)->toHaveCount(1)
        ->and(data_get($stripe->invoices, 'in_auto_1.status'))->toBe('paid')
        ->and(data_get($stripe->invoices, 'in_auto_1.currency'))->toBe('brl')
        ->and(data_get($stripe->invoices, 'in_auto_1.metadata.trypost_wallet_type'))->toBe('auto_top_up')
        ->and(collect($stripe->requests)->firstWhere('path', 'v1/invoiceitems'))->toMatchArray(['params' => [
            'customer' => 'cus_wallet',
            'invoice' => 'in_auto_1',
            'currency' => 'brl',
            'amount' => 81_482,
            'description' => data_get(collect($stripe->requests)->firstWhere('path', 'v1/invoiceitems'), 'params.description'),
        ]]);
});

test('a retried top-up in reais sends the very request it reserved, even after the rate moved', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe('down');
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $this->wallet->update(['auto_top_up_currency' => Currency::Brl]);
    $job = new TopUpWalletAutomatically($this->wallet);

    expect(fn () => runAutoTopUp($job))->toThrow(ApiErrorException::class);

    expect($this->wallet->fresh()->auto_top_up_pending_payment)->toEqual(['currency' => 'brl', 'amount' => 81_482, 'rate' => 5.4321, 'payment_method' => 'pm_saved_card']);

    Cache::flush();
    $stripe->quote->rate = 6.0;
    $stripe->outcome = 'succeeded';
    runAutoTopUp($job);

    $this->travelTo(now()->addMinutes(61));
    $this->wallet->fresh()->update(['auto_top_up_pending_payment_intent_id' => null]);
    CheckWalletBalance::dispatchSync($this->wallet);

    $requests = collect($stripe->chargeRequests());

    expect($requests)->toHaveCount(2)
        ->and($requests->pluck('idempotency_key')->unique())->toHaveCount(1)
        ->and($requests->pluck('params')->unique())->toHaveCount(1)
        ->and($requests->pluck('params.amount')->unique()->all())->toBe([81_482])
        ->and($stripe->invoices)->toHaveCount(1)
        ->and($this->wallet->fresh()->auto_top_up_pending_payment_intent_id)->toBe('pi_auto_1');
});

test('a reserved top-up in reais is resent while Stripe gives no rate', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe('down');
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $this->wallet->update(['auto_top_up_currency' => Currency::Brl]);
    $job = new TopUpWalletAutomatically($this->wallet);

    expect(fn () => runAutoTopUp($job))->toThrow(ApiErrorException::class);

    Cache::flush();
    $stripe->quote->rate = null;
    $stripe->outcome = 'succeeded';
    runAutoTopUp(new TopUpWalletAutomatically($this->wallet->fresh()));

    $requests = collect($stripe->chargeRequests());
    $wallet = $this->wallet->fresh();

    expect($requests)->toHaveCount(2)
        ->and($requests->pluck('idempotency_key')->unique())->toHaveCount(1)
        ->and($requests->pluck('params.amount')->all())->toBe([81_482, 81_482])
        ->and(stripeFxQuoteRequests())->toHaveCount(1)
        ->and($wallet->auto_top_up_pending_payment_intent_id)->toBe('pi_auto_1')
        ->and($wallet->auto_top_up_enabled)->toBeTrue();
    Mail::assertNothingQueued();
});

test('a retried top-up charges the card it reserved, even after another card was saved', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe('down');
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $job = new TopUpWalletAutomatically($this->wallet);

    expect(fn () => runAutoTopUp($job))->toThrow(ApiErrorException::class);

    $this->wallet->fresh()->update(['auto_top_up_payment_method_id' => 'pm_new_card']);
    $stripe->outcome = 'succeeded';
    runAutoTopUp($job);

    $requests = collect($stripe->chargeRequests());

    expect($requests)->toHaveCount(2)
        ->and($requests->pluck('idempotency_key')->unique())->toHaveCount(1)
        ->and($requests->pluck('params.payment_method')->all())->toBe(['pm_saved_card', 'pm_saved_card'])
        ->and($this->wallet->fresh()->auto_top_up_pending_payment_intent_id)->toBe('pi_auto_1');
});

test('a top-up in reais without a rate is retried and leaves auto top-up on', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $stripe->quote->rate = null;
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $this->wallet->update(['auto_top_up_currency' => Currency::Brl]);
    $job = new TopUpWalletAutomatically($this->wallet);

    expect(fn () => runAutoTopUp($job))->toThrow(ExchangeRateUnavailableException::class);

    $wallet = $this->wallet->fresh();

    expect($stripe->chargeRequests())->toBeEmpty()
        ->and($wallet->auto_top_up_enabled)->toBeTrue()
        ->and($wallet->auto_top_up_failed_at)->toBeNull()
        ->and($wallet->auto_top_up_pending_at)->toBeNull();
    Mail::assertNothingQueued();

    $stripe->quote->rate = 5.4321;
    $this->travel(2)->minutes();
    runAutoTopUp($job);

    expect(data_get($stripe->chargeRequests(), '0.params.amount'))->toBe(81_482);
});

test('the rate of a top-up in reais is asked of Stripe before the wallet is locked', function (): void {
    Mail::fake();
    $outsideTransaction = DB::transactionLevel();
    $levels = [];
    $stripe = fakeAutoTopUpStripe();
    $stripe->quote->whileQuoting = function () use (&$levels): void {
        $levels[] = DB::transactionLevel();
    };
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $this->wallet->update(['auto_top_up_currency' => Currency::Brl]);

    runAutoTopUp(new TopUpWalletAutomatically($this->wallet));

    expect($levels)->toBe([$outsideTransaction])
        ->and(data_get($this->wallet->fresh()->auto_top_up_pending_payment, 'amount'))->toBe(81_482);
});

test('a reservation in reais that ends before the wallet is locked is replaced by one at the rate asked once it ended', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $stripe->quote->rate = 6.0;
    $levels = [];
    $outsideTransaction = DB::transactionLevel();
    $stripe->quote->whileQuoting = function () use (&$levels): void {
        $levels[] = DB::transactionLevel();
    };
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $this->wallet->update([
        'auto_top_up_currency' => Currency::Brl,
        'auto_top_up_pending_at' => now()->subMinutes(5),
        'auto_top_up_pending_amount_micros' => 150_000_000,
        'auto_top_up_pending_payment' => ['currency' => 'brl', 'amount' => 81_482, 'rate' => 5.4321, 'payment_method' => 'pm_saved_card'],
    ]);
    $job = new TopUpWalletAutomatically($this->wallet);
    Wallet::query()->whereKey($this->wallet->id)->update(Wallet::NO_PENDING_AUTO_TOP_UP);

    runAutoTopUp($job);

    expect(collect($stripe->chargeRequests())->pluck('params.amount')->all())->toBe([90_000])
        ->and(data_get($this->wallet->fresh()->auto_top_up_pending_payment, 'rate'))->toEqual(6.0)
        ->and($levels)->toBe([$outsideTransaction]);
});

test('an automatic top-up never charges the card once the subscription is gone, and starts again on a new one', function (string $endSubscription): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $endSubscription($this->account);

    chargeAutoTopUpWallet($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($stripe->chargeRequests())->toBeEmpty()
        ->and(stripeFxQuoteRequests())->toBeEmpty()
        ->and($wallet->auto_top_up_pending_at)->toBeNull()
        ->and($wallet->auto_top_up_enabled)->toBeTrue()
        ->and($wallet->auto_top_up_failed_at)->toBeNull();
    Mail::assertNothingQueued();

    $this->account->subscriptions()->delete();
    subscribeAccount($this->account);
    CheckWalletBalance::dispatchSync($this->wallet);

    expect($stripe->chargeRequests())->toHaveCount(1);
})->with(['on the no-card trial' => 'putOnGenericTrial', 'cancelled' => 'cancelStripeSubscription']);

test('a reservation in flight when the subscription ends is dropped without charging or failing', function (string $pendingFor): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $this->wallet->update(['auto_top_up_pending_at' => now()->sub($pendingFor), 'auto_top_up_pending_amount_micros' => 150_000_000, 'auto_top_up_pending_payment' => ['currency' => 'usd', 'amount' => 15000, 'rate' => null]]);
    cancelStripeSubscription($this->account);

    CheckWalletBalance::dispatchSync($this->wallet);
    runAutoTopUp(new TopUpWalletAutomatically($this->wallet));

    $wallet = $this->wallet->fresh();

    expect($stripe->chargeRequests())->toBeEmpty()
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

test('a stale unsent reservation is kept when a payment intent was recorded meanwhile', function (): void {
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

test('an account on the trial without a card cannot turn auto top-up on, only off', function (): void {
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

test('a Stripe refund, a lost dispute or an admin debit never starts an automatic top-up', function (): void {
    Bus::fake([CheckWalletBalance::class]);

    app(ReverseWalletTopUp::class)->forCardRefund(reversedTopUpMetadata($this->wallet), 'pi_refunded', 500, 500);
    app(ReverseWalletTopUp::class)->forLostDispute(reversedTopUpMetadata($this->wallet), 'pi_disputed', 'dp_lost', 500, 500);
    app(AdjustWallet::class)->execute(User::factory()->create(), $this->account, -Micros::fromDollars(5), 'Refund', (string) Str::uuid());

    expect($this->wallet->transactions()->where('type', TransactionType::Adjustment)->count())->toBe(3);
    Bus::assertNotDispatched(CheckWalletBalance::class);
});

test('a lost dispute turns auto top-up off without an email', function (): void {
    Mail::fake();

    app(ReverseWalletTopUp::class)->forLostDispute(reversedTopUpMetadata($this->wallet), 'pi_disputed', 'dp_lost', 500, 500);

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_enabled)->toBeFalse()
        ->and($wallet->auto_top_up_failed_at)->not->toBeNull()
        ->and($wallet->auto_top_up_payment_method_id)->toBe('pm_saved_card');
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

test('a lost dispute sent again after the owner turned auto top-up back on leaves it on', function (): void {
    fakeAutoTopUpStripe();
    app(ReverseWalletTopUp::class)->forLostDispute(reversedTopUpMetadata($this->wallet), 'pi_disputed', 'dp_lost', 500, 500);

    $this->actingAs($this->owner)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => true, 'threshold' => 5, 'amount' => 20, 'monthly_limit' => null])
        ->assertSessionHasNoErrors();
    app(ReverseWalletTopUp::class)->forLostDispute(reversedTopUpMetadata($this->wallet), 'pi_disputed', 'dp_lost', 500, 500);

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_enabled)->toBeTrue()
        ->and($wallet->auto_top_up_failed_at)->toBeNull()
        ->and($wallet->transactions()->where('idempotency_key', 'card-dispute:dp_lost')->count())->toBe(1);
});

test('a lost dispute with nothing left to debit is still recorded, so a resent one leaves auto top-up on', function (): void {
    fakeAutoTopUpStripe();
    app(ReverseWalletTopUp::class)->forCardRefund(reversedTopUpMetadata($this->wallet), 'pi_disputed', 500, 500);
    app(ReverseWalletTopUp::class)->forLostDispute(reversedTopUpMetadata($this->wallet), 'pi_disputed', 'dp_lost', 500, 500);

    $this->actingAs($this->owner)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => true, 'threshold' => 5, 'amount' => 20, 'monthly_limit' => null])
        ->assertSessionHasNoErrors();
    app(ReverseWalletTopUp::class)->forLostDispute(reversedTopUpMetadata($this->wallet), 'pi_disputed', 'dp_lost', 500, 500);

    expect($this->wallet->fresh()->auto_top_up_enabled)->toBeTrue()
        ->and($this->wallet->transactions()->where('idempotency_key', 'card-dispute:dp_lost')->value('amount_micros'))->toBe(0);
});

test('a refund leaves auto top-up on', function (): void {
    app(ReverseWalletTopUp::class)->forCardRefund(reversedTopUpMetadata($this->wallet), 'pi_refunded', 500, 500);

    expect($this->wallet->fresh()->auto_top_up_enabled)->toBeTrue();
});

test('a credit does not check the balance', function (): void {
    Bus::fake([CheckWalletBalance::class]);

    app(AdjustWallet::class)->execute(User::factory()->create(), $this->account, Micros::fromDollars(5), 'Goodwill', (string) Str::uuid());

    Bus::assertNotDispatched(CheckWalletBalance::class);
});

test('the webhook credits an automatic top-up, clears it and emails the card and the month total', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();

    chargeAutoTopUpWallet($this->wallet);
    sendStripeWebhook('payment_intent.succeeded', $stripe->paidIntent('pi_auto_1'));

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

test('an automatic top-up whose card Stripe cannot read now still emails the owner, without its last digits', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $stripe->isPaymentMethodReadable = false;

    chargeAutoTopUpWallet($this->wallet);
    sendStripeWebhook('payment_intent.succeeded', $stripe->paidIntent('pi_auto_1'));

    expect($this->wallet->fresh()->balance_micros)->toBe(159_800_000);
    Mail::assertQueued(WalletAutoToppedUp::class, fn (WalletAutoToppedUp $mail): bool => $mail->hasTo($this->owner->email)
        && $mail->cardLast4 === ''
        && $mail->amountMicros === 150_000_000);
});

test('the automatic top-up email shows the balance and limit it was sent with', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_monthly_limit_micros' => Micros::fromDollars(400)]);

    chargeAutoTopUpWallet($this->wallet);
    sendStripeWebhook('payment_intent.succeeded', $stripe->paidIntent('pi_auto_1'));
    setWalletBalanceThroughLedger($this->wallet, 159_600_000);
    $this->wallet->fresh()->update(['auto_top_up_monthly_limit_micros' => Micros::fromDollars(500)]);

    $mail = unserialize(serialize(Mail::queued(WalletAutoToppedUp::class)->sole()));

    $mail->assertSeeInHtml('$159.80');
    $mail->assertSeeInHtml('$400.00');
    $mail->assertDontSeeInHtml('$159.60');
    $mail->assertDontSeeInHtml('$500.00');
});

test('a credit that lands before the job records its payment still clears the top-up in flight', function (): void {
    Mail::fake();
    fakeAutoTopUpStripe(whileCharging: fn (array $intent) => sendStripeWebhook('payment_intent.succeeded', $intent));

    chargeAutoTopUpWallet($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($wallet->balance_micros)->toBe(159_800_000)
        ->and($wallet->auto_top_up_pending_payment_intent_id)->toBeNull()
        ->and($wallet->auto_top_up_pending_at)->toBeNull();
});

test('a top-up that would pass the monthly limit is skipped and the owner told once this month', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_monthly_limit_micros' => Micros::fromDollars(400)]);
    recordEarlierAutoTopUp($this->wallet, Micros::fromDollars(300), 'pi_earlier');
    setWalletBalanceThroughLedger($this->wallet, Micros::fromDollars(10));

    chargeAutoTopUpWallet($this->wallet);
    chargeAutoTopUpWallet($this->wallet);

    expect($stripe->chargeRequests())->toBeEmpty()
        ->and($this->wallet->fresh()->auto_top_up_enabled)->toBeTrue();
    Mail::assertQueuedCount(2);
    Mail::assertQueued(WalletAutoTopUpLimitReached::class, fn (WalletAutoTopUpLimitReached $mail): bool => $mail->monthTotalMicros === Micros::fromDollars(300)
        && $mail->monthlyLimitMicros === Micros::fromDollars(400)
        && $mail->amountMicros === $this->wallet->fresh()->auto_top_up_amount_micros);
    Mail::assertQueued(WalletAutoTopUpLimitReached::class, 1);
    Mail::assertQueued(WalletLowBalance::class, 1);
});

test('a top-up that reaches the monthly limit exactly charges the card without a limit email', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_monthly_limit_micros' => Micros::fromDollars(300)]);
    recordEarlierAutoTopUp($this->wallet, Micros::fromDollars(150), 'pi_earlier');
    setWalletBalanceThroughLedger($this->wallet, Micros::fromDollars(10));

    chargeAutoTopUpWallet($this->wallet);

    expect($stripe->chargeRequests())->toHaveCount(1);
    Mail::assertNotQueued(WalletAutoTopUpLimitReached::class);
});

test('a monthly limit equal to the amount is accepted', function (): void {
    fakeAutoTopUpStripe();

    $this->actingAs($this->owner)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => true, 'threshold' => 5, 'amount' => 20, 'monthly_limit' => 20])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($this->wallet->fresh()->auto_top_up_monthly_limit_micros)->toBe(20_000_000);
});

test('an amount under the threshold is accepted', function (): void {
    fakeAutoTopUpStripe();

    $this->actingAs($this->owner)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => true, 'threshold' => 100, 'amount' => 10, 'monthly_limit' => null])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($this->wallet->fresh())
        ->auto_top_up_threshold_micros->toBe(100_000_000)
        ->auto_top_up_amount_micros->toBe(10_000_000);
});

test('a top-up that leaves the balance under the threshold is followed by one more at each charge until the balance is over it', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    setWalletBalanceThroughLedger($this->wallet, Micros::fromDollars(30));
    $this->wallet->update(['auto_top_up_threshold_micros' => Micros::fromDollars(45), 'auto_top_up_amount_micros' => Micros::fromDollars(10)]);

    chargeAutoTopUpWallet($this->wallet);
    sendStripeWebhook('payment_intent.succeeded', $stripe->paidIntent('pi_auto_1'));

    expect($stripe->chargeRequests())->toHaveCount(1)
        ->and($this->wallet->fresh()->balance_micros)->toBe(39_800_000);

    $this->travelTo(now()->addSecond());
    chargeAutoTopUpWallet($this->wallet);
    sendStripeWebhook('payment_intent.succeeded', $stripe->paidIntent('pi_auto_2'));

    $this->travelTo(now()->addSecond());
    chargeAutoTopUpWallet($this->wallet);

    expect($stripe->chargeRequests())->toHaveCount(2)
        ->and($this->wallet->fresh()->balance_micros)->toBe(49_400_000)
        ->and($this->wallet->fresh()->auto_top_up_pending_at)->toBeNull();
    Mail::assertQueued(WalletAutoToppedUp::class, 2);
});

test('the monthly limit warning goes out again the next month', function (): void {
    Mail::fake();
    fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_monthly_limit_micros' => Micros::fromDollars(100)]);

    chargeAutoTopUpWallet($this->wallet);
    $this->travelTo(now()->addMonthNoOverflow());
    chargeAutoTopUpWallet($this->wallet);

    Mail::assertQueued(WalletAutoTopUpLimitReached::class, 2);
});

test('this month of automatic top-ups follows the owner\'s calendar and counts the one in flight', function (): void {
    $this->owner->update(['timezone' => 'America/Sao_Paulo']);
    $firstOfMonth = now('UTC')->addMonthNoOverflow()->startOfMonth();
    $this->travelTo($firstOfMonth->subHours(5));
    recordEarlierAutoTopUp($this->wallet, Micros::fromDollars(150), 'pi_last_month');
    $this->travelTo($firstOfMonth->addHours(2));
    recordEarlierAutoTopUp($this->wallet, Micros::fromDollars(150), 'pi_this_month');

    $wallet = $this->wallet->fresh();

    expect($wallet->autoTopUpMonthTotalMicros())->toBe(Micros::fromDollars(300));

    $wallet->update(['auto_top_up_pending_at' => now(), 'auto_top_up_pending_payment_intent_id' => 'pi_in_flight', 'auto_top_up_pending_amount_micros' => Micros::fromDollars(150)]);

    expect($wallet->fresh()->autoTopUpMonthTotalMicros())->toBe(Micros::fromDollars(450));
});

test('a declined card turns auto top-up off, tells the owner and is acted on once', function (string $outcome): void {
    Mail::fake();
    enablePostHog();
    Bus::fake([TrackWalletAutoTopUpFailed::class]);
    $stripe = fakeAutoTopUpStripe($outcome);

    chargeAutoTopUpWallet($this->wallet);
    sendStripeWebhook('payment_intent.payment_failed', [...data_get($stripe->chargeRequests(), '0.params'), 'id' => 'pi_auto_1', 'status' => 'requires_payment_method']);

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

test('a declined manual top-up leaves auto top-up and the one in flight alone', function (): void {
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

test('a failure webhook for an earlier automatic top-up changes nothing', function (): void {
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

test('a top-up credited for another payment leaves the automatic top-up in flight alone', function (string $type): void {
    Mail::fake();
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
        ->and($stripe->chargeRequests())->toBeEmpty();
})->with(['manual top-up' => 'top_up', 'earlier automatic top-up' => 'auto_top_up']);

test('an answer from Stripe for an attempt that was replaced meanwhile leaves the new reservation alone', function (string $outcome): void {
    Mail::fake();
    $replacedAt = now()->addSecond();
    fakeAutoTopUpStripe($outcome, whileCharging: fn () => Wallet::query()->whereKey($this->wallet->id)->update([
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
})->with(['succeeded', 'declined']);

test('turning auto top-up on below the threshold starts a top-up and clears an earlier failure', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    setWalletBalanceThroughLedger($this->wallet, Micros::fromDollars(3));
    $this->wallet->update(['auto_top_up_enabled' => false, 'auto_top_up_failed_at' => now()->subDay()]);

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
        ->and($stripe->chargeRequests())->toHaveCount(1)
        ->and(data_get($stripe->chargeRequests(), '0.params.amount'))->toBe(2000);
});

test('an owner working in another account\'s workspace sets auto top-up on their own account', function (): void {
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

test('turning auto top-up off keeps the rule for next time', function (): void {
    $this->actingAs($this->owner)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => false])
        ->assertSessionHasNoErrors();

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_enabled)->toBeFalse()
        ->and($wallet->auto_top_up_threshold_micros)->toBe(10_000_000)
        ->and($wallet->auto_top_up_amount_micros)->toBe(150_000_000);
});

test('a refused charge starts a top-up and is tracked once an hour', function (): void {
    Mail::fake();
    enablePostHog();
    Bus::fake([TrackWalletChargeBlocked::class, CaptureAccountEvent::class]);
    $stripe = fakeAutoTopUpStripe();
    setWalletBalanceThroughLedger($this->wallet, 0);

    expect(fn () => chargeAutoTopUpWallet($this->wallet))->toThrow(InsufficientBalanceException::class)
        ->and(fn () => app(ChargeWallet::class)->assertCovers($this->account, 15_000, Operation::XPostCreate))->toThrow(InsufficientBalanceException::class)
        ->and($stripe->chargeRequests())->toHaveCount(1);
    Bus::assertDispatchedTimes(TrackWalletChargeBlocked::class, 1);
    Bus::assertDispatched(TrackWalletChargeBlocked::class, fn (TrackWalletChargeBlocked $job): bool => $job->accountId === $this->account->id
        && $job->operation === Operation::XPostCreateWithLink);

    $this->travelTo(now()->addHour()->addMinute());

    expect(fn () => chargeAutoTopUpWallet($this->wallet))->toThrow(InsufficientBalanceException::class);
    Bus::assertDispatchedTimes(TrackWalletChargeBlocked::class, 2);
});

test('a charge refused while the balance is still above the threshold starts a top-up', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    setWalletBalanceThroughLedger($this->wallet, Micros::fromDollars(11));

    expect(fn () => app(ChargeWallet::class)->assertCovers($this->account, Micros::fromDollars(12), Operation::XPostCreate))->toThrow(InsufficientBalanceException::class)
        ->and($stripe->chargeRequests())->toHaveCount(1)
        ->and(data_get($stripe->chargeRequests(), '0.params.amount'))->toBe(15000);
});

test('a charge refused above the threshold never passes the monthly limit', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_monthly_limit_micros' => Micros::fromDollars(400)]);
    recordEarlierAutoTopUp($this->wallet, Micros::fromDollars(300), 'pi_earlier');
    setWalletBalanceThroughLedger($this->wallet, Micros::fromDollars(11));

    expect(fn () => app(ChargeWallet::class)->assertCovers($this->account, Micros::fromDollars(12), Operation::XPostCreate))->toThrow(InsufficientBalanceException::class)
        ->and($stripe->chargeRequests())->toBeEmpty();
    Mail::assertQueued(WalletAutoTopUpLimitReached::class, 1);
});

test('a charge refused before the balance was refilled starts no top-up once the balance covers it', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    setWalletBalanceThroughLedger($this->wallet, Micros::fromDollars(20));

    CheckWalletBalance::dispatchSync($this->wallet, Micros::fromDollars(12));
    runAutoTopUp(new TopUpWalletAutomatically($this->wallet->fresh(), Micros::fromDollars(12)));

    expect($stripe->chargeRequests())->toBeEmpty()
        ->and($this->wallet->fresh()->auto_top_up_pending_at)->toBeNull();
});

test('a refused charge and a low balance queue one balance check and one top-up per wallet', function (): void {
    Queue::fake([CheckWalletBalance::class, TopUpWalletAutomatically::class]);

    CheckWalletBalance::dispatch($this->wallet);
    CheckWalletBalance::dispatch($this->wallet, Micros::fromDollars(12));
    TopUpWalletAutomatically::dispatch($this->wallet);
    TopUpWalletAutomatically::dispatch($this->wallet, Micros::fromDollars(12));

    Queue::assertPushedTimes(CheckWalletBalance::class, 1);
    Queue::assertPushedTimes(TopUpWalletAutomatically::class, 1);
});

test('a balance above the threshold starts no top-up when nothing was refused', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    setWalletBalanceThroughLedger($this->wallet, Micros::fromDollars(11));

    CheckWalletBalance::dispatchSync($this->wallet);

    expect($stripe->chargeRequests())->toBeEmpty();
});

test('a low balance without auto top-up emails the owner once until the next credit', function (): void {
    Mail::fake();
    fakeAutoTopUpStripe();
    setWalletBalanceThroughLedger($this->wallet, 5_100_000);
    $this->wallet->update(['auto_top_up_enabled' => false, 'auto_top_up_threshold_micros' => null]);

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

test('a credit that lifts the balance back above the low balance line warns the owner again the next time it falls', function (Closure $credit): void {
    Mail::fake();
    fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_enabled' => false, 'auto_top_up_threshold_micros' => null]);
    setWalletBalanceThroughLedger($this->wallet, 5_010_000);
    chargeAutoTopUpWallet($this->wallet, Operation::XPostCreate);

    $credit($this->wallet);

    expect($this->wallet->fresh()->low_balance_notified_at)->toBeNull();

    setWalletBalanceThroughLedger($this->wallet, 5_010_000);
    chargeAutoTopUpWallet($this->wallet, Operation::XPostCreate);

    Mail::assertQueued(WalletLowBalance::class, 2);
})->with([
    'admin credit' => [fn (Wallet $wallet) => app(AdjustWallet::class)->execute(admin(), $wallet->account, Micros::fromDollars(50), 'Goodwill', (string) Str::uuid())],
    'restored credit' => [fn (Wallet $wallet) => WalletLock::run($wallet->id, fn (Wallet $locked): WalletTransaction => app(RecordWalletEntry::class)->execute($locked, TransactionType::Adjustment, Micros::fromDollars(50)))],
]);

test('a refund of a charge that lifts the balance back above the low balance line keeps the owner warned once', function (): void {
    Mail::fake();
    fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_enabled' => false, 'auto_top_up_threshold_micros' => null]);
    setWalletBalanceThroughLedger($this->wallet, 5_010_000);
    $charge = app(ChargeWallet::class)->execute($this->account, Operation::XPostCreate, 1);

    expect($this->wallet->fresh()->low_balance_notified_at)->not->toBeNull();

    app(SettleWalletCharge::class)->execute($charge, ChargeOutcome::Failed);
    chargeAutoTopUpWallet($this->wallet, Operation::XPostCreate);

    expect($this->wallet->fresh()->low_balance_notified_at)->not->toBeNull();
    Mail::assertQueued(WalletLowBalance::class, 1);
});

test('a credit that leaves the balance under the low balance line keeps the owner warned once', function (): void {
    Mail::fake();
    fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_enabled' => false, 'auto_top_up_threshold_micros' => null]);
    setWalletBalanceThroughLedger($this->wallet, 1_000_000);
    chargeAutoTopUpWallet($this->wallet, Operation::XPostCreate);

    app(AdjustWallet::class)->execute(admin(), $this->wallet->account, Micros::fromDollars(1), 'Goodwill', (string) Str::uuid());
    chargeAutoTopUpWallet($this->wallet, Operation::XPostCreate);

    Mail::assertQueued(WalletLowBalance::class, 1);
});

test('a balance above five dollars but below the threshold of a switched-off auto top-up is low', function (): void {
    Mail::fake();
    fakeAutoTopUpStripe();
    $this->wallet->update(['auto_top_up_enabled' => false]);

    chargeAutoTopUpWallet($this->wallet);

    Mail::assertQueued(WalletLowBalance::class, 1);
});

test('a wallet that was never credited is not warned about its low balance', function (): void {
    Mail::fake();
    $wallet = Wallet::factory()->create();
    subscribeAccount($wallet->account);

    CheckWalletBalance::dispatchSync($wallet);

    Mail::assertNothingQueued();
    expect($wallet->fresh()->low_balance_notified_at)->toBeNull();
});

test('a wallet credited by an admin adjustment is warned about its low balance', function (): void {
    Mail::fake();
    $wallet = Wallet::factory()->create();
    subscribeAccount($wallet->account);
    app(AdjustWallet::class)->execute(admin(), $wallet->account, Micros::fromDollars(1), 'Goodwill', (string) Str::uuid());

    CheckWalletBalance::dispatchSync($wallet);

    Mail::assertQueued(WalletLowBalance::class, 1);
    expect(walletLedgerFailedChecks($wallet))->toBe([]);
});

test('a top-up reserved over an hour ago without a payment asks Stripe again under the same key and amount', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe('down');
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);

    expect(fn () => runAutoTopUp(new TopUpWalletAutomatically($this->wallet)))->toThrow(ApiErrorException::class);

    $this->wallet->update(['auto_top_up_amount_micros' => Micros::fromDollars(40)]);
    $this->travelTo(now()->addMinutes(61));
    $stripe->outcome = 'succeeded';

    CheckWalletBalance::dispatchSync($this->wallet);

    $requests = collect($stripe->chargeRequests());

    expect($requests)->toHaveCount(2)
        ->and($requests->pluck('idempotency_key')->unique())->toHaveCount(1)
        ->and(data_get($requests->last(), 'params.amount'))->toBe(15000)
        ->and($this->wallet->fresh()->auto_top_up_pending_payment_intent_id)->toBe('pi_auto_1');
});

test('a reservation left by a failed attempt is dropped without paying once auto top-up is off', function (array $state): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe('down');
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    expect(fn () => runAutoTopUp(new TopUpWalletAutomatically($this->wallet)))->toThrow(ApiErrorException::class);

    $this->wallet->update($state);
    $this->travelTo(now()->addMinutes(61));
    $stripe->outcome = 'succeeded';

    CheckWalletBalance::dispatchSync($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($stripe->chargeRequests())->toHaveCount(1)
        ->and($wallet->auto_top_up_pending_at)->toBeNull()
        ->and($wallet->auto_top_up_pending_amount_micros)->toBeNull();
    Mail::assertNotQueued(WalletAutoToppedUp::class);
})->with([
    'switched off' => [['auto_top_up_enabled' => false]],
    'failed' => [['auto_top_up_failed_at' => now()]],
    'no card' => [['auto_top_up_payment_method_id' => null]],
]);

test('a reservation Stripe never answered for a day turns auto top-up off instead of asking again', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $this->wallet->update(['auto_top_up_pending_at' => now()->subHours(23)->subMinute(), 'auto_top_up_pending_amount_micros' => 150_000_000]);

    CheckWalletBalance::dispatchSync($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($stripe->chargeRequests())->toBeEmpty()
        ->and($wallet->auto_top_up_pending_at)->toBeNull()
        ->and($wallet->auto_top_up_enabled)->toBeFalse()
        ->and($wallet->auto_top_up_failed_at)->not->toBeNull();
    Mail::assertQueued(WalletAutoTopUpFailed::class, 1);
});

test('a top-up over an hour old that Stripe says succeeded is credited once and no other starts', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $this->wallet->update(['auto_top_up_pending_payment_intent_id' => 'pi_late', 'auto_top_up_pending_at' => now()->subMinutes(61), 'auto_top_up_pending_amount_micros' => 150_000_000]);
    $stripe->retrievedIntentMetadata = ['trypost_wallet_account_id' => $this->account->id, 'trypost_wallet_amount_micros' => '150000000', 'trypost_wallet_type' => 'auto_top_up', 'trypost_wallet_payment_currency' => 'usd', 'trypost_wallet_payment_amount' => '15000'];

    $rowsBefore = $this->wallet->transactions()->count();

    CheckWalletBalance::dispatchSync($this->wallet);
    sendStripeWebhook('payment_intent.succeeded', ['id' => 'pi_late', 'object' => 'payment_intent', 'status' => 'succeeded', 'payment_method' => 'pm_saved_card', 'metadata' => $stripe->retrievedIntentMetadata]);

    $wallet = $this->wallet->fresh();

    expect($wallet->balance_micros)->toBe(159_000_000)
        ->and($wallet->transactions()->where('type', TransactionType::AutoTopUp)->count())->toBe(1)
        ->and($wallet->transactions()->count())->toBe($rowsBefore + 1)
        ->and($wallet->auto_top_up_pending_at)->toBeNull()
        ->and($stripe->chargeRequests())->toBeEmpty();
    Mail::assertQueued(WalletAutoToppedUp::class, 1);
});

test('a top-up over an hour old that Stripe charged other than quoted credits nothing, keeps its reservation and is logged', function (): void {
    Mail::fake();
    Log::spy();
    $stripe = fakeAutoTopUpStripe();
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $this->wallet->update(['auto_top_up_pending_payment_intent_id' => 'pi_late', 'auto_top_up_pending_at' => now()->subMinutes(61), 'auto_top_up_pending_amount_micros' => 150_000_000]);
    $stripe->retrievedIntentMetadata = ['trypost_wallet_account_id' => $this->account->id, 'trypost_wallet_amount_micros' => '150000000', 'trypost_wallet_type' => 'auto_top_up', 'trypost_wallet_payment_currency' => 'usd', 'trypost_wallet_payment_amount' => '14000'];
    $transactionIds = $this->wallet->transactions()->orderBy('id')->pluck('id');

    CheckWalletBalance::dispatchSync($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($wallet->balance_micros)->toBe(9_000_000)
        ->and($wallet->transactions()->orderBy('id')->pluck('id'))->toEqual($transactionIds)
        ->and($wallet->auto_top_up_pending_payment_intent_id)->toBe('pi_late')
        ->and($stripe->chargeRequests())->toBeEmpty();
    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => data_get($context, 'payment_intent_id') === 'pi_late');
    Mail::assertNotQueued(WalletAutoToppedUp::class);
});

test('a top-up over an hour old that Stripe still processes stays in flight', function (): void {
    $stripe = fakeAutoTopUpStripe();
    $stripe->retrievedIntentStatus = 'processing';
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $this->wallet->update(['auto_top_up_pending_payment_intent_id' => 'pi_slow', 'auto_top_up_pending_at' => now()->subMinutes(61), 'auto_top_up_pending_amount_micros' => 150_000_000]);

    CheckWalletBalance::dispatchSync($this->wallet);

    expect($stripe->chargeRequests())->toBeEmpty()
        ->and($this->wallet->fresh()->auto_top_up_pending_payment_intent_id)->toBe('pi_slow');
});

test('a top-up over an hour old that Stripe cancelled turns auto top-up off', function (string $status): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $stripe->retrievedIntentStatus = $status;
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $this->wallet->update(['auto_top_up_pending_payment_intent_id' => 'pi_dead', 'auto_top_up_pending_at' => now()->subMinutes(61), 'auto_top_up_pending_amount_micros' => 150_000_000]);

    CheckWalletBalance::dispatchSync($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($stripe->chargeRequests())->toBeEmpty()
        ->and($wallet->auto_top_up_enabled)->toBeFalse()
        ->and($wallet->auto_top_up_pending_payment_intent_id)->toBeNull();
    Mail::assertQueued(WalletAutoTopUpFailed::class, 1);
})->with(['canceled', 'requires_payment_method', 'requires_action']);

test('a card Stripe no longer knows turns auto top-up off', function (string $outcome): void {
    Mail::fake();
    fakeAutoTopUpStripe($outcome);

    chargeAutoTopUpWallet($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_enabled)->toBeFalse()
        ->and($wallet->auto_top_up_failed_at)->not->toBeNull()
        ->and($wallet->auto_top_up_pending_at)->toBeNull();
    Mail::assertQueued(WalletAutoTopUpFailed::class, 1);
})->with(['card gone' => 'detached', 'customer gone' => 'customer_gone']);

test('a top-up that runs out of tries on a passing Stripe error keeps auto top-up and its reservation', function (string $outcome): void {
    Mail::fake();
    fakeAutoTopUpStripe($outcome);
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $job = new TopUpWalletAutomatically($this->wallet);

    foreach (range(1, $job->tries) as $try) {
        expect(fn () => runAutoTopUp($job))->toThrow(ApiErrorException::class);
    }

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_enabled)->toBeTrue()
        ->and($wallet->auto_top_up_failed_at)->toBeNull()
        ->and($wallet->auto_top_up_pending_at)->not->toBeNull()
        ->and($wallet->auto_top_up_pending_amount_micros)->toBe(150_000_000);
    Mail::assertNothingQueued();
})->with(['down', 'rate_limited', 'other_missing']);

test('a top-up Stripe no longer knows clears its reservation without failing auto top-up', function (): void {
    Mail::fake();
    $stripe = fakeAutoTopUpStripe();
    $stripe->retrievedIntentStatus = 'missing';
    setWalletBalanceThroughLedger($this->wallet, 159_000_000);
    $this->wallet->update(['auto_top_up_pending_payment_intent_id' => 'pi_gone', 'auto_top_up_pending_at' => now()->subMinutes(61), 'auto_top_up_pending_amount_micros' => 150_000_000]);

    CheckWalletBalance::dispatchSync($this->wallet);

    $wallet = $this->wallet->fresh();

    expect($wallet->auto_top_up_pending_payment_intent_id)->toBeNull()
        ->and($wallet->auto_top_up_enabled)->toBeTrue();
    Mail::assertNothingQueued();
});

test('a top-up Stripe cannot be asked about now stays in flight', function (string $status): void {
    $stripe = fakeAutoTopUpStripe();
    $stripe->retrievedIntentStatus = $status;
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $this->wallet->update(['auto_top_up_pending_payment_intent_id' => 'pi_unknown', 'auto_top_up_pending_at' => now()->subMinutes(61), 'auto_top_up_pending_amount_micros' => 150_000_000]);

    CheckWalletBalance::dispatchSync($this->wallet);

    expect($this->wallet->fresh()->auto_top_up_pending_payment_intent_id)->toBe('pi_unknown');
})->with(['Stripe down' => 'unreadable', 'rate limited' => 'rate_limited']);

test('every hour each wallet with a top-up in flight over an hour is checked', function (): void {
    Queue::fake([CheckWalletBalance::class]);
    $this->wallet->update(['auto_top_up_pending_payment_intent_id' => 'pi_stale', 'auto_top_up_pending_at' => now()->subMinutes(61)]);
    Wallet::factory()->create(['auto_top_up_pending_payment_intent_id' => 'pi_fresh', 'auto_top_up_pending_at' => now()->subMinutes(30)]);
    Wallet::factory()->create();

    $this->artisan('wallets:check-stale-auto-top-ups')->assertSuccessful();

    Queue::assertPushed(CheckWalletBalance::class, 1);
    Queue::assertPushed(CheckWalletBalance::class, fn (CheckWalletBalance $job): bool => $job->wallet->is($this->wallet));

    $events = scheduledEvents('wallets:check-stale-auto-top-ups');

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe(cronOf(fn (Event $event): Event => $event->hourly()));
});

test('with the wallet off the check for wallets in flight never runs', function (): void {
    $event = scheduledEvent('wallets:check-stale-auto-top-ups');

    expect($event->filtersPass(app()))->toBeTrue();

    config()->set('trypost.wallet.enabled', false);

    expect($event->filtersPass(app()))->toBeFalse();
});

test('an automatic top-up is queued once per wallet for five minutes', function (): void {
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

test('a top-up in flight for under an hour holds the next one back', function (): void {
    $stripe = fakeAutoTopUpStripe();
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $this->wallet->update(['auto_top_up_pending_payment_intent_id' => 'pi_recent', 'auto_top_up_pending_at' => now()->subMinutes(59)]);

    CheckWalletBalance::dispatchSync($this->wallet);

    expect($stripe->chargeRequests())->toBeEmpty()
        ->and($this->wallet->fresh()->auto_top_up_pending_payment_intent_id)->toBe('pi_recent');
});

test('a retried top-up sends the same idempotency key and a new attempt sends another', function (): void {
    $stripe = fakeAutoTopUpStripe('down');
    setWalletBalanceThroughLedger($this->wallet, 9_000_000);
    $job = new TopUpWalletAutomatically($this->wallet);

    expect(fn () => runAutoTopUp($job))->toThrow(ApiErrorException::class);

    $stripe->outcome = 'succeeded';
    runAutoTopUp($job);

    $this->travelTo(now()->addMinutes(61));
    $this->wallet->fresh()->update(['auto_top_up_pending_payment_intent_id' => null, 'auto_top_up_pending_at' => null]);
    $this->travelTo(now()->addSecond());
    runAutoTopUp($job);

    $keys = collect($stripe->chargeRequests())->pluck('idempotency_key');

    expect($keys)->toHaveCount(3)
        ->and($keys->get(0))->toBe($keys->get(1))
        ->and($keys->get(2))->not->toBe($keys->get(1));
});

test('auto top-up never starts without a saved card, switched off, after a failure or above the threshold', function (array $state, int $balanceMicros): void {
    $stripe = fakeAutoTopUpStripe();
    setWalletBalanceThroughLedger($this->wallet, $balanceMicros);
    $this->wallet->update($state);

    CheckWalletBalance::dispatchSync($this->wallet);
    runAutoTopUp(new TopUpWalletAutomatically($this->wallet));

    expect($stripe->chargeRequests())->toBeEmpty();
})->with([
    'no saved card' => [['auto_top_up_payment_method_id' => null], 9_000_000],
    'switched off' => [['auto_top_up_enabled' => false], 9_000_000],
    'failed' => [['auto_top_up_failed_at' => now()], 9_000_000],
    'above the threshold' => [[], 10_000_000],
]);

test('the auto top-up rule is validated', function (array $input, string $field, string $message): void {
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
    'limit under the amount' => [['enabled' => true, 'threshold' => 5, 'amount' => 20, 'monthly_limit' => 19], 'monthly_limit', 'Set a monthly limit at least as high as the amount you add.'],
    'limit over the cap' => [['enabled' => true, 'threshold' => 5, 'amount' => 20, 'monthly_limit' => 100_001], 'monthly_limit', 'Enter a monthly limit of up to $100,000.00.'],
    'limit not whole' => [['enabled' => true, 'threshold' => 5, 'amount' => 20, 'monthly_limit' => 25.5], 'monthly_limit', 'Enter a monthly limit of up to $100,000.00.'],
]);

test('turning auto top-up on without a saved card asks for a top-up first', function (): void {
    $this->wallet->update(['auto_top_up_enabled' => false, 'auto_top_up_payment_method_id' => null]);

    $this->actingAs($this->owner)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => true, 'threshold' => 5, 'amount' => 10])
        ->assertSessionHasErrors(['enabled' => __('billing.wallet.auto_top_up.needs_card')]);

    expect($this->wallet->fresh()->auto_top_up_enabled)->toBeFalse();
});

test('only the account owner changes auto top-up', function (): void {
    $member = workspaceMember($this->workspace, 'admin');

    $this->actingAs($member)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => false])
        ->assertForbidden();

    expect($this->wallet->fresh()->auto_top_up_enabled)->toBeTrue();
});

test('with the wallet off there is no auto top-up', function (): void {
    config()->set('trypost.wallet.enabled', false);

    $this->actingAs($this->owner)
        ->put(route('app.billing.wallet.auto-top-up.update'), ['enabled' => false])
        ->assertNotFound();
});

test('a wallet above its threshold asks Stripe for no exchange rate', function (): void {
    $stripe = fakeAutoTopUpStripe();
    setWalletBalanceThroughLedger($this->wallet, Micros::fromDollars(50));
    $this->wallet->update(['auto_top_up_currency' => Currency::Brl]);

    runAutoTopUp(new TopUpWalletAutomatically($this->wallet));

    expect($stripe->requests)->toBe([])
        ->and($stripe->quote->requests)->toBe([]);
});

test('a read holding more than it will cost charges the card only when its real cost crosses the threshold', function (int $returnedPosts, int $topUps): void {
    Queue::fake([TopUpWalletAutomatically::class]);
    setWalletBalanceThroughLedger($this->wallet, Micros::fromDollars(10) + Operation::XPostRead->costMicros(60));

    $charge = app(ChargeWallet::class)->execute($this->account, Operation::XPostRead, 100);

    expect($this->wallet->fresh()->balance_micros)->toBeLessThan(Micros::fromDollars(10));
    Queue::assertNotPushed(TopUpWalletAutomatically::class);

    app(SettleWalletCharge::class)->execute($charge, ChargeOutcome::Partial, $returnedPosts);

    Queue::assertPushedTimes(TopUpWalletAutomatically::class, $topUps);
})->with([
    'nothing new to read' => [0, 0],
    'still above the threshold' => [60, 0],
    'below the threshold' => [61, 1],
]);

test('a read holding more than it will cost sends no low balance email', function (): void {
    Mail::fake();
    $this->wallet->update(['auto_top_up_enabled' => false, 'low_balance_notified_at' => null]);
    setWalletBalanceThroughLedger($this->wallet->refresh(), Micros::fromDollars(10) + Operation::XPostRead->costMicros(60));

    $charge = app(ChargeWallet::class)->execute($this->account, Operation::XPostRead, 100);
    app(SettleWalletCharge::class)->execute($charge, ChargeOutcome::Partial, 0);

    Mail::assertNothingOutgoing();
});
