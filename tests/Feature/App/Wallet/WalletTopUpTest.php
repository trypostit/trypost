<?php

declare(strict_types=1);

use App\Actions\Wallet\ChargeWallet;
use App\Actions\Wallet\CreditWalletTopUp;
use App\Dto\Wallet\TopUpPayment;
use App\Enums\Billing\Currency;
use App\Enums\PostHog\WalletEvent;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Jobs\PostHog\CaptureAccountEvent;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Jobs\Wallet\IssueWalletTopUpInvoice;
use App\Jobs\Wallet\ProcessWalletStripeEvent;
use App\Listeners\StripeWalletListener;
use App\Mail\WalletToppedUp;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Workspace;
use App\Services\Wallet\ExchangeRate;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;
use Laravel\Cashier\Events\WebhookReceived;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiErrorException;
use Stripe\HttpClient\ClientInterface;
use Symfony\Component\HttpFoundation\Response;

function fakeWalletStripe(array $paymentIntents = [], int $failingRequests = 0, array $charges = [], ?string $customerCurrency = null, ?float $exchangeRate = 5.4321): object
{
    config(['cashier.secret' => 'sk_test_fake']);

    fakeStripeFxQuote($exchangeRate);

    $client = new class($paymentIntents, $failingRequests, $charges, $customerCurrency) implements ClientInterface
    {
        /** @var list<array{method: string, path: string, params: array<string, mixed>, headers: list<string>}> */
        public array $requests = [];

        public string $invoiceStatus = 'draft';

        public int $invoicesCreated = 0;

        public int $failingAttachments = 0;

        /** @var array<string, string> */
        public array $invoiceReplays = [];

        public function __construct(public array $paymentIntents, public int $failingRequests, public array $charges, public ?string $customerCurrency) {}

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
        {
            $segments = Uri::of($absUrl)->pathSegments();
            $this->requests[] = ['method' => $method, 'path' => $segments->implode('/'), 'params' => $params, 'headers' => $headers];

            if ($this->failingRequests > 0) {
                $this->failingRequests--;

                return [json_encode(['error' => ['type' => 'api_error', 'message' => 'Stripe is down']]), Response::HTTP_BAD_REQUEST, []];
            }

            if ($segments->get(1) === 'invoices') {
                return $this->invoice($method, $segments->get(3), $headers);
            }

            $body = match ($segments->get(1)) {
                'customers' => ['id' => 'cus_wallet', 'object' => 'customer', 'currency' => $this->customerCurrency],
                'checkout' => ['id' => 'cs_wallet', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.test/cs_wallet'],
                'payment_intents' => data_get($this->paymentIntents, $segments->get(2)),
                'charges' => data_get($this->charges, $segments->get(2)),
                'invoiceitems' => ['id' => 'ii_wallet', 'object' => 'invoiceitem'],
            };

            return [json_encode($body), Response::HTTP_OK, []];
        }

        public function issuedInvoice(string $paymentIntentId, string $status): void
        {
            $this->invoiceReplays["wallet-top-up-invoice:{$paymentIntentId}"] = $this->invoiceBody('draft');
            $this->invoicesCreated = 1;
            $this->invoiceStatus = $status;
        }

        /**
         * @param  list<string>  $headers
         * @return array{0: string, 1: int, 2: array<string, string>}
         */
        private function invoice(string $method, ?string $action, array $headers): array
        {
            if ($method === 'post' && blank($action)) {
                return [$this->createInvoice($this->idempotencyKey($headers)), Response::HTTP_OK, []];
            }

            if ($action === 'finalize' && $this->invoiceStatus !== 'draft') {
                return [json_encode(['error' => ['type' => 'invalid_request_error', 'message' => 'This invoice is already finalized.']]), Response::HTTP_BAD_REQUEST, []];
            }

            if ($action === 'attach_payment' && $this->failingAttachments > 0) {
                $this->failingAttachments--;

                return [json_encode(['error' => ['type' => 'api_error', 'message' => 'Stripe is down']]), Response::HTTP_INTERNAL_SERVER_ERROR, []];
            }

            $this->invoiceStatus = match ($action) {
                null => $this->invoiceStatus,
                'finalize' => 'open',
                'attach_payment' => 'paid',
            };

            return [$this->invoiceBody($this->invoiceStatus), Response::HTTP_OK, []];
        }

        private function createInvoice(string $idempotencyKey): string
        {
            if (filled(data_get($this->invoiceReplays, $idempotencyKey))) {
                return $this->invoiceReplays[$idempotencyKey];
            }

            $this->invoicesCreated++;

            return $this->invoiceReplays[$idempotencyKey] = $this->invoiceBody($this->invoiceStatus);
        }

        private function invoiceBody(string $status): string
        {
            return json_encode(['id' => 'in_wallet', 'object' => 'invoice', 'status' => $status]);
        }

        /**
         * @param  list<string>  $headers
         */
        private function idempotencyKey(array $headers): string
        {
            return Str::after((string) collect($headers)->first(fn (string $header): bool => Str::startsWith($header, 'Idempotency-Key: ')), 'Idempotency-Key: ');
        }

        /**
         * @return list<array{method: string, path: string, params: array<string, mixed>, headers: list<string>}>
         */
        public function invoiceRequests(): array
        {
            return collect($this->requests)->filter(fn (array $request): bool => Str::startsWith($request['path'], 'v1/invoice'))->values()->all();
        }
    };

    ApiRequestor::setHttpClient($client);

    return $client;
}

function walletMetadata(Wallet $wallet, int $amountMicros = 25_000_000, string $type = 'top_up', ?string $actorId = null, string $paymentCurrency = 'usd', ?int $paymentAmountMinorUnits = null, ?string $rate = null): array
{
    return Arr::whereNotNull([
        'trypost_wallet_account_id' => $wallet->account_id,
        'trypost_wallet_amount_micros' => (string) $amountMicros,
        'trypost_wallet_type' => $type,
        'trypost_wallet_actor_id' => $actorId ?? $wallet->account->owner_id,
        'trypost_wallet_payment_currency' => $paymentCurrency,
        'trypost_wallet_payment_amount' => (string) ($paymentAmountMinorUnits ?? intdiv($amountMicros, 10_000)),
        'trypost_wallet_rate' => $rate,
    ]);
}

function brlWalletMetadata(Wallet $wallet): array
{
    return walletMetadata($wallet, paymentCurrency: 'brl', paymentAmountMinorUnits: 13_581, rate: '5.4321');
}

function walletPaymentIntent(Wallet $wallet, string $id = 'pi_wallet', array $overrides = []): array
{
    return array_replace([
        'id' => $id,
        'object' => 'payment_intent',
        'status' => 'succeeded',
        'amount' => 2500,
        'currency' => 'usd',
        'customer' => 'cus_wallet',
        'payment_method' => 'pm_wallet_card',
        'metadata' => walletMetadata($wallet),
    ], $overrides);
}

function checkoutSessionCompletedEvent(Wallet $wallet, array $overrides = []): array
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

afterEach(fn () => ApiRequestor::setHttpClient(null));

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->workspace->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    $this->account = $this->workspace->account;
    subscribeAccount($this->account);
    $this->wallet = $this->account->wallet;
});

test('an account on the trial without a card cannot add funds', function () {
    putOnGenericTrial($this->owner->account);
    $stripe = fakeWalletStripe();

    $this->actingAs($this->owner)
        ->postJson(route('app.billing.wallet.top-up.store'), ['amount' => 25])
        ->assertJsonValidationErrors(['amount' => 'You don\'t have a plan yet. To add funds, subscribe first.']);

    expect($stripe->requests)->toBeEmpty()
        ->and(stripeFxQuoteRequests())->toBeEmpty();
});

test('an amount out of range from an account that cannot add funds names only the range', function () {
    putOnGenericTrial($this->owner->account);
    fakeWalletStripe();

    $this->actingAs($this->owner)
        ->postJson(route('app.billing.wallet.top-up.store'), ['amount' => 5])
        ->assertUnprocessable()
        ->assertJsonPath('errors.amount', ['Choose an amount from $10.00 to $1,000.00.']);
});

test('an account on a Stripe trial adds funds', function () {
    $this->account->subscriptions()->update(['stripe_status' => 'trialing', 'trial_ends_at' => now()->addDays(7)]);
    $stripe = fakeWalletStripe();

    $this->actingAs($this->owner)
        ->post(route('app.billing.wallet.top-up.store'), ['amount' => 25])
        ->assertRedirect('https://checkout.stripe.test/cs_wallet');

    expect(collect($stripe->requests)->where('path', 'v1/checkout/sessions'))->toHaveCount(1);
});

test('the owner adds funds through a Stripe Checkout for the exact dollars', function () {
    $stripe = fakeWalletStripe();

    $this->actingAs($this->owner)
        ->post(route('app.billing.wallet.top-up.store'), ['amount' => 25])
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
        'trypost_wallet_payment_currency' => 'usd',
        'trypost_wallet_payment_amount' => 2500,
    ];

    expect(data_get($session, 'params.payment_method_types'))->toBe(['card'])
        ->and(data_get($session, 'params.line_items.0.price_data.product_data.name'))->toBe('TryPost balance: US$ 25.00')
        ->and(stripeFxQuoteRequests())->toBeEmpty();
    expect(data_get($session, 'params.metadata'))->toEqual($metadata)
        ->and(data_get($session, 'params.payment_intent_data.metadata'))->toEqual($metadata);
});

test('an account billed in reais pays its dollars of credit in reais at Stripe\'s rate, rounded up to the centavo', function () {
    Invoice::factory()->inBrl(9900, 0.19)->create(['account_id' => $this->account->id]);
    $stripe = fakeWalletStripe();

    $this->actingAs($this->owner)
        ->post(route('app.billing.wallet.top-up.store'), ['amount' => 25])
        ->assertRedirect('https://checkout.stripe.test/cs_wallet');

    $session = collect($stripe->requests)->firstWhere('path', 'v1/checkout/sessions');
    [$quote] = stripeFxQuoteRequests()->sole();
    $metadata = [
        'trypost_wallet_account_id' => $this->account->id,
        'trypost_wallet_amount_micros' => 25_000_000,
        'trypost_wallet_type' => 'top_up',
        'trypost_wallet_actor_id' => $this->owner->id,
        'trypost_wallet_payment_currency' => 'brl',
        'trypost_wallet_payment_amount' => 13_581,
        'trypost_wallet_rate' => '5.4321',
    ];

    expect(data_get($session, 'params.currency'))->toBe('brl')
        ->and(data_get($session, 'params.line_items.0.price_data.currency'))->toBe('brl')
        ->and(data_get($session, 'params.line_items.0.price_data.unit_amount'))->toBe(13_581)
        ->and(data_get($session, 'params.line_items.0.price_data.product_data.name'))->toBe('TryPost balance: US$ 25.00')
        ->and(data_get($session, 'params.metadata'))->toEqual($metadata)
        ->and(data_get($session, 'params.payment_intent_data.metadata'))->toEqual($metadata)
        ->and($quote->method())->toBe('POST')
        ->and($quote->data())->toEqual(['to_currency' => 'brl', 'from_currencies' => ['usd'], 'lock_duration' => 'none'])
        ->and($quote->header('Stripe-Version'))->toBe([ExchangeRate::STRIPE_VERSION])
        ->and($quote->header('Authorization'))->toBe(['Bearer sk_test_fake']);
});

test('a rate whose reais are a whole number of centavos charges exactly that', function () {
    Invoice::factory()->inBrl(9900, 0.19)->create(['account_id' => $this->account->id]);
    $stripe = fakeWalletStripe(exchangeRate: 5.19);

    $this->actingAs($this->owner)
        ->post(route('app.billing.wallet.top-up.store'), ['amount' => 25])
        ->assertRedirect('https://checkout.stripe.test/cs_wallet');

    $session = collect($stripe->requests)->firstWhere('path', 'v1/checkout/sessions');

    expect(data_get($session, 'params.line_items.0.price_data.unit_amount'))->toBe(12_975)
        ->and(data_get($session, 'params.metadata.trypost_wallet_payment_amount'))->toBe(12_975);
});

test('the currency of a top-up is the latest paid invoice\'s, else the Stripe customer\'s, else dollars', function (array $invoices, ?string $stripeId, ?string $customerCurrency, string $expected, int $customerReads) {
    collect($invoices)->each(fn (array $invoice) => Invoice::factory()->create(['account_id' => $this->account->id, ...$invoice]));
    $this->owner->account->forceFill(['stripe_id' => $stripeId])->save();
    $stripe = fakeWalletStripe(customerCurrency: $customerCurrency);

    $this->actingAs($this->owner)->post(route('app.billing.wallet.top-up.store'), ['amount' => 25]);

    $requests = collect($stripe->requests);

    expect(data_get($requests->firstWhere('path', 'v1/checkout/sessions'), 'params.currency'))->toBe($expected)
        ->and($requests->where('method', 'get')->where('path', 'v1/customers/cus_wallet'))->toHaveCount($customerReads);
})->with([
    'latest invoice in reais' => [[['currency' => 'usd', 'paid_at' => now()->subYear()], ['currency' => 'brl', 'paid_at' => now()]], 'cus_wallet', 'usd', 'brl', 1],
    'latest invoice in dollars' => [[['currency' => 'brl', 'paid_at' => now()->subYear()], ['currency' => 'usd', 'paid_at' => now()]], 'cus_wallet', 'brl', 'usd', 1],
    'an unpaid invoice is not read' => [[['currency' => 'usd', 'amount_paid' => 0, 'paid_at' => null]], 'cus_wallet', 'brl', 'brl', 1],
    'no invoice, customer in reais' => [[], 'cus_wallet', 'brl', 'brl', 1],
    'no invoice, customer without a currency' => [[], 'cus_wallet', null, 'usd', 1],
    'no invoice, customer in another currency' => [[], 'cus_wallet', 'eur', 'usd', 1],
    'no customer yet' => [[], null, null, 'usd', 0],
]);

test('a top-up in reais without a rate from Stripe is refused and opens no Checkout', function () {
    Invoice::factory()->inBrl(9900, 0.19)->create(['account_id' => $this->account->id]);
    $stripe = fakeWalletStripe(exchangeRate: null);

    $this->actingAs($this->owner)
        ->postJson(route('app.billing.wallet.top-up.store'), ['amount' => 25])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount' => 'Couldn\'t load the price in your currency. Try again.']);

    expect(collect($stripe->requests)->where('path', 'v1/checkout/sessions'))->toBeEmpty();
});

test('a rate outside what a dollar costs in reais is no rate', function (float $exchangeRate) {
    Invoice::factory()->inBrl(9900, 0.19)->create(['account_id' => $this->account->id]);
    $stripe = fakeWalletStripe(exchangeRate: $exchangeRate);

    $this->actingAs($this->owner)
        ->postJson(route('app.billing.wallet.top-up.store'), ['amount' => 25])
        ->assertJsonValidationErrors(['amount' => 'Couldn\'t load the price in your currency. Try again.']);

    expect(collect($stripe->requests)->where('path', 'v1/checkout/sessions'))->toBeEmpty();
})->with(['the inverse rate' => 0.18, 'far too high' => 25.0]);

test('a rate Stripe failed to give is not asked again for a minute', function () {
    Invoice::factory()->inBrl(9900, 0.19)->create(['account_id' => $this->account->id]);
    $stripe = fakeWalletStripe(exchangeRate: null);

    $this->actingAs($this->owner)->postJson(route('app.billing.wallet.top-up.store'), ['amount' => 25])->assertUnprocessable();
    $this->actingAs($this->owner)->postJson(route('app.billing.wallet.top-up.store'), ['amount' => 25])->assertUnprocessable();

    expect(stripeFxQuoteRequests())->toHaveCount(1);

    $this->travel(2)->minutes();
    $this->actingAs($this->owner)->postJson(route('app.billing.wallet.top-up.store'), ['amount' => 25])->assertUnprocessable();

    expect(stripeFxQuoteRequests())->toHaveCount(2)
        ->and(collect($stripe->requests)->where('path', 'v1/checkout/sessions'))->toBeEmpty();
});

test('the rate is asked of Stripe once and reused for the next top-ups', function () {
    Invoice::factory()->inBrl(9900, 0.19)->create(['account_id' => $this->account->id]);
    $stripe = fakeWalletStripe();

    $this->actingAs($this->owner)->post(route('app.billing.wallet.top-up.store'), ['amount' => 25]);
    $this->actingAs($this->owner)->post(route('app.billing.wallet.top-up.store'), ['amount' => 50]);

    expect(stripeFxQuoteRequests())->toHaveCount(1)
        ->and(collect($stripe->requests)->where('path', 'v1/checkout/sessions')->pluck('params.line_items.0.price_data.unit_amount')->all())->toBe([13_581, 27_161]);
});

test('a top-up of 10 and of 1000 dollars opens a Checkout for that amount', function (int $amount) {
    $stripe = fakeWalletStripe();

    $this->actingAs($this->owner)
        ->post(route('app.billing.wallet.top-up.store'), ['amount' => $amount])
        ->assertRedirect('https://checkout.stripe.test/cs_wallet');

    expect(data_get(collect($stripe->requests)->firstWhere('path', 'v1/checkout/sessions'), 'params.line_items.0.price_data.unit_amount'))->toBe($amount * 100);
})->with([10, 1000]);

test('a top-up outside whole dollars from 10 to 1000 is refused', function (mixed $amount) {
    $stripe = fakeWalletStripe();

    $this->actingAs($this->owner)
        ->postJson(route('app.billing.wallet.top-up.store'), ['amount' => $amount])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount' => 'Choose an amount from $10.00 to $1,000.00.']);

    expect($stripe->requests)->toBeEmpty();
})->with([9, 1001, 12.5, null]);

test('only the account owner adds funds', function () {
    $member = User::factory()->create(['account_id' => $this->account->id]);
    $this->workspace->members()->attach($member->id, membershipPivot('admin'));
    $member->update(['current_workspace_id' => $this->workspace->id]);
    $stripe = fakeWalletStripe();

    $this->actingAs($member)
        ->postJson(route('app.billing.wallet.top-up.store'), ['amount' => 25])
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
        ->post(route('app.billing.wallet.top-up.store'), ['amount' => 25])
        ->assertRedirect('https://checkout.stripe.test/cs_wallet');

    $session = collect($stripe->requests)->firstWhere('path', 'v1/checkout/sessions');

    expect(data_get($session, 'params.metadata.trypost_wallet_account_id'))->toBe($this->account->id);
});

test('with the wallet off there is no top-up', function () {
    config()->set('trypost.wallet.enabled', false);

    $this->actingAs($this->owner)
        ->postJson(route('app.billing.wallet.top-up.store'), ['amount' => 25])
        ->assertNotFound();
});

test('a paid Checkout credits the wallet, saves the card and emails the owner', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));

    $wallet = $this->wallet->fresh();
    $transaction = WalletTransaction::query()->sole();

    expect($wallet->balance_micros)->toBe(25_000_000)
        ->and($wallet->auto_top_up_payment_method_id)->toBe('pm_wallet_card')
        ->and($transaction->type)->toBe(TransactionType::TopUp)
        ->and($transaction->amount_micros)->toBe(25_000_000)
        ->and($transaction->stripe_payment_intent_id)->toBe('pi_wallet')
        ->and($transaction->actor_id)->toBe($this->owner->id);

    Mail::assertQueued(WalletToppedUp::class, fn (WalletToppedUp $mail): bool => $mail->hasTo($this->owner->email)
        && $mail->amountMicros === 25_000_000);
    Mail::assertQueuedCount(1);
});

test('a paid top-up gets a paid Stripe invoice for its payment, issued once per payment', function () {
    Mail::fake();
    $stripe = fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));

    $requests = collect($stripe->invoiceRequests());

    expect($requests->pluck('path')->all())->toBe(['v1/invoices', 'v1/invoices/in_wallet', 'v1/invoiceitems', 'v1/invoices/in_wallet/finalize', 'v1/invoices/in_wallet/attach_payment'])
        ->and($requests->get(0)['params'])->toMatchArray([
            'customer' => 'cus_wallet',
            'currency' => 'usd',
            'collection_method' => 'charge_automatically',
            'auto_advance' => 'false',
            'metadata' => walletMetadata($this->wallet),
        ])
        ->and($requests->get(0)['headers'])->toContain('Idempotency-Key: wallet-top-up-invoice:pi_wallet')
        ->and($requests->get(2)['params'])->toMatchArray(['invoice' => 'in_wallet', 'amount' => 2500, 'currency' => 'usd', 'description' => 'TryPost balance: US$ 25.00'])
        ->and($requests->get(2)['headers'])->toContain('Idempotency-Key: wallet-top-up-invoice-item:pi_wallet')
        ->and($requests->get(4)['params'])->toBe(['payment_intent' => 'pi_wallet']);
});

test('an automatic top-up gets a paid Stripe invoice for its payment', function () {
    Mail::fake();
    $metadata = walletMetadata($this->wallet, 150_000_000, 'auto_top_up');
    $stripe = fakeWalletStripe(['pi_auto' => walletPaymentIntent($this->wallet, 'pi_auto', ['amount' => 15_000, 'metadata' => $metadata])]);

    sendStripeWebhook('payment_intent.succeeded', walletPaymentIntent($this->wallet, 'pi_auto', ['amount' => 15_000, 'metadata' => $metadata]));

    $requests = collect($stripe->invoiceRequests());

    expect($requests->pluck('path')->all())->toBe(['v1/invoices', 'v1/invoices/in_wallet', 'v1/invoiceitems', 'v1/invoices/in_wallet/finalize', 'v1/invoices/in_wallet/attach_payment'])
        ->and($requests->get(0)['params'])->toMatchArray(['currency' => 'usd', 'metadata' => $metadata])
        ->and($requests->get(2)['params'])->toMatchArray(['amount' => 15_000, 'currency' => 'usd'])
        ->and($requests->get(4)['params'])->toBe(['payment_intent' => 'pi_auto'])
        ->and($stripe->invoiceStatus)->toBe('paid');
});

test('a top-up invoice is described in the owner\'s language', function () {
    Mail::fake();
    $this->owner->update(['locale' => 'pt-BR']);
    $stripe = fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    IssueWalletTopUpInvoice::dispatchSync($this->account->fresh(), 'pi_wallet');

    $item = collect($stripe->invoiceRequests())->firstWhere('path', 'v1/invoiceitems');

    expect(data_get($item, 'params.description'))->toBe('Saldo TryPost: US$ 25,00');
});

test('a top-up of an account without an owner is credited without an email', function () {
    Mail::fake();
    Queue::fake([IssueWalletTopUpInvoice::class]);
    $this->account->forceFill(['owner_id' => null])->save();

    app(CreditWalletTopUp::class)->execute($this->account->fresh(), 'pi_wallet', 25_000_000, TransactionType::TopUp, null, null, TopUpPayment::fromMetadata(walletMetadata($this->wallet)));

    expect($this->wallet->fresh()->balance_micros)->toBe(25_000_000);
    Mail::assertNothingQueued();
});

test('a top-up whose invoice cannot be queued keeps its credit', function () {
    Mail::fake();
    Exceptions::fake();
    failDispatchOf(IssueWalletTopUpInvoice::class);

    $transaction = app(CreditWalletTopUp::class)->execute($this->account, 'pi_wallet', 25_000_000, TransactionType::TopUp, $this->owner->id, null, TopUpPayment::fromMetadata(walletMetadata($this->wallet)));

    expect($transaction->amount_micros)->toBe(25_000_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(25_000_000);
    Mail::assertQueued(WalletToppedUp::class, 1);
    Exceptions::assertReported(RuntimeException::class);
});

test('a top-up whose invoice is already paid is not invoiced again', function () {
    $stripe = fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);
    IssueWalletTopUpInvoice::dispatchSync($this->account, 'pi_wallet');
    $stripe->requests = [];

    IssueWalletTopUpInvoice::dispatchSync($this->account, 'pi_wallet');

    expect(collect($stripe->invoiceRequests())->pluck('path')->all())->toBe(['v1/invoices', 'v1/invoices/in_wallet'])
        ->and($stripe->invoicesCreated)->toBe(1)
        ->and($stripe->invoiceStatus)->toBe('paid');
});

test('a retry after the payment failed to attach pays the invoice it already finalized', function () {
    $stripe = fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);
    $stripe->failingAttachments = 1;

    expect(fn () => IssueWalletTopUpInvoice::dispatchSync($this->account, 'pi_wallet'))->toThrow(ApiErrorException::class);

    $stripe->requests = [];
    IssueWalletTopUpInvoice::dispatchSync($this->account, 'pi_wallet');

    $requests = collect($stripe->invoiceRequests());

    expect($requests->pluck('path')->all())->toBe(['v1/invoices', 'v1/invoices/in_wallet', 'v1/invoices/in_wallet/attach_payment'])
        ->and($requests->last()['params'])->toBe(['payment_intent' => 'pi_wallet'])
        ->and($stripe->invoicesCreated)->toBe(1)
        ->and($stripe->invoiceStatus)->toBe('paid');
});

test('a top-up whose invoice is already open is paid without finalizing it again', function () {
    $stripe = fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);
    $stripe->issuedInvoice('pi_wallet', 'open');

    IssueWalletTopUpInvoice::dispatchSync($this->account, 'pi_wallet');

    expect(collect($stripe->invoiceRequests())->pluck('path')->all())->toBe(['v1/invoices', 'v1/invoices/in_wallet', 'v1/invoices/in_wallet/attach_payment'])
        ->and($stripe->invoicesCreated)->toBe(1)
        ->and($stripe->invoiceStatus)->toBe('paid');
});

test('a top-up paid in reais is invoiced in reais for what the card was charged', function () {
    $stripe = fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet, overrides: ['amount' => 13_581, 'currency' => 'brl', 'metadata' => brlWalletMetadata($this->wallet)])]);

    IssueWalletTopUpInvoice::dispatchSync($this->account, 'pi_wallet');

    $requests = collect($stripe->invoiceRequests());

    expect($requests->get(0)['params'])->toMatchArray(['currency' => 'brl', 'metadata' => brlWalletMetadata($this->wallet)])
        ->and($requests->get(2)['params'])->toMatchArray(['invoice' => 'in_wallet', 'amount' => 13_581, 'currency' => 'brl', 'description' => 'TryPost balance: US$ 25.00'])
        ->and($stripe->invoiceStatus)->toBe('paid');
});

test('a payment that did not succeed gets no invoice', function () {
    $stripe = fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet, overrides: ['status' => 'requires_payment_method'])]);

    IssueWalletTopUpInvoice::dispatchSync($this->account, 'pi_wallet');

    expect($stripe->invoiceRequests())->toBeEmpty();
});

test('the top-up email shows the balance the top-up left, even after a charge spends some of it', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));
    $this->wallet->fresh()->update(['balance_micros' => 24_800_000]);

    $mail = unserialize(serialize(Mail::queued(WalletToppedUp::class)->sole()));

    $mail->assertSeeInHtml('$25.00');
    $mail->assertDontSeeInHtml('$24.80');
});

test('a top-up re-arms the low balance email', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);
    $this->wallet->update(['low_balance_notified_at' => now()]);

    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));

    expect($this->wallet->fresh()->low_balance_notified_at)->toBeNull();
});

test('one payment is credited once however many events report it', function () {
    Log::spy();
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));
    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));
    sendStripeWebhook('payment_intent.succeeded', walletPaymentIntent($this->wallet));

    expect($this->wallet->fresh()->balance_micros)->toBe(25_000_000)
        ->and(WalletTransaction::query()->count())->toBe(1);
    Mail::assertQueuedCount(1);

    Log::shouldNotHaveReceived('error', [Mockery::pattern('/wallet/i'), Mockery::any()]);
});

test('the payment intent arriving first credits the wallet and the session after it does nothing', function () {
    Log::spy();
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    sendStripeWebhook('payment_intent.succeeded', walletPaymentIntent($this->wallet));
    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));

    expect($this->wallet->fresh()->balance_micros)->toBe(25_000_000)
        ->and($this->wallet->fresh()->auto_top_up_payment_method_id)->toBe('pm_wallet_card')
        ->and(WalletTransaction::query()->count())->toBe(1);

    Log::shouldNotHaveReceived('error', [Mockery::pattern('/wallet/i'), Mockery::any()]);
});

test('a session not paid as quoted, unpaid or not a wallet top-up credits nothing', function (array $overrides) {
    Mail::fake();
    Queue::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet, $overrides)));
    Queue::assertNothingPushed();
})->with([
    'another currency' => [['currency' => 'brl']],
    'another amount' => [['amount_total' => 2400]],
    'unpaid' => [['payment_status' => 'unpaid']],
    'no wallet metadata' => [['metadata' => ['trypost_plan' => 'socials']]],
]);

test('a session quoted in reais but paid in dollars credits nothing', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet, ['metadata' => brlWalletMetadata($this->wallet)])));

    expect($this->wallet->fresh()->balance_micros)->toBe(0);
});

test('a Checkout paid in reais as quoted credits the dollars of the top-up and remembers the card pays in reais', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet, overrides: ['currency' => 'brl', 'amount' => 13_581, 'metadata' => brlWalletMetadata($this->wallet)])]);

    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet, ['currency' => 'brl', 'amount_total' => 13_581, 'metadata' => brlWalletMetadata($this->wallet)])));

    $wallet = $this->wallet->fresh();
    $transaction = WalletTransaction::query()->where('type', TransactionType::TopUp)->sole();

    expect($wallet->balance_micros)->toBe(25_000_000)
        ->and($wallet->auto_top_up_currency)->toBe(Currency::Brl)
        ->and($transaction->stripe_payment_intent_id)->toBe('pi_wallet')
        ->and($transaction->meta)->toEqual(['payment' => ['currency' => 'brl', 'amount' => 13_581, 'rate' => 5.4321]]);
    Mail::assertQueued(WalletToppedUp::class, 1);
});

test('a Checkout paid in dollars remembers the card pays in dollars', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);
    $this->wallet->update(['auto_top_up_currency' => Currency::Brl]);

    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));

    expect($this->wallet->fresh()->auto_top_up_currency)->toBe(Currency::Usd);
});

test('a payment intent that did not charge what was quoted credits nothing', function (array $overrides) {
    Mail::fake();
    fakeWalletStripe();

    sendStripeWebhook('payment_intent.succeeded', walletPaymentIntent($this->wallet, overrides: ['metadata' => brlWalletMetadata($this->wallet), 'currency' => 'brl', 'amount' => 13_581, ...$overrides]));

    expect($this->wallet->fresh()->balance_micros)->toBe(0)
        ->and(WalletTransaction::query()->count())->toBe(0);
})->with([
    'another currency' => [['currency' => 'usd']],
    'another amount' => [['amount' => 13_000]],
]);

test('a refund or a lost dispute of a top-up paid in reais debits the same share of its dollars', function (string $type, array $object) {
    Mail::fake();
    $metadata = walletMetadata($this->wallet, paymentCurrency: 'brl', paymentAmountMinorUnits: 13_750, rate: '5.5');
    fakeWalletStripe(
        ['pi_wallet' => walletPaymentIntent($this->wallet, overrides: ['currency' => 'brl', 'amount' => 13_750, 'metadata' => $metadata])],
        charges: ['ch_wallet' => [...stripeChargePayload($this->wallet, 6_875, $metadata), 'amount' => 13_750, 'currency' => 'brl']],
    );
    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet, ['currency' => 'brl', 'amount_total' => 13_750, 'metadata' => walletMetadata($this->wallet, paymentCurrency: 'brl', paymentAmountMinorUnits: 13_750, rate: '5.5')])));

    sendStripeWebhook($type, [...$object, 'metadata' => walletMetadata($this->wallet, paymentCurrency: 'brl', paymentAmountMinorUnits: 13_750, rate: '5.5')]);

    expect(WalletTransaction::query()->where('type', TransactionType::TopUp)->sole()->amount_micros)->toBe(25_000_000)
        ->and(WalletTransaction::query()->where('type', TransactionType::Adjustment)->sole()->amount_micros)->toBe(-12_500_000);
})->with([
    'refund' => ['charge.refunded', ['id' => 'ch_wallet', 'object' => 'charge', 'payment_intent' => 'pi_wallet', 'amount' => 13_750, 'amount_refunded' => 6_875, 'currency' => 'brl']],
    'lost dispute' => ['charge.dispute.closed', ['id' => 'dp_wallet', 'object' => 'dispute', 'charge' => 'ch_wallet', 'payment_intent' => 'pi_wallet', 'amount' => 6_875, 'currency' => 'brl', 'status' => 'lost']],
]);

test('a declined manual top-up changes nothing', function () {
    Mail::fake();
    $this->wallet->update(['auto_top_up_enabled' => true, 'auto_top_up_payment_method_id' => 'pm_old']);
    fakeWalletStripe();

    sendStripeWebhook('payment_intent.payment_failed', walletPaymentIntent($this->wallet, overrides: ['status' => 'requires_payment_method']));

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
    $stripeCharge = stripeChargePayload($this->wallet, 2500);
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)], charges: ['ch_wallet' => $stripeCharge]);
    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));
    $this->wallet->forceFill(['balance_micros' => 5_000_000])->save();

    sendStripeWebhook('charge.refunded', $stripeCharge);
    sendStripeWebhook('charge.refunded', $stripeCharge);

    $adjustment = WalletTransaction::query()->where('type', TransactionType::Adjustment)->sole();

    expect($adjustment->amount_micros)->toBe(-25_000_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(-20_000_000);

    Log::shouldNotHaveReceived('error', [Mockery::pattern('/wallet/i'), Mockery::any()]);
});

test('a second partial refund debits only what was refunded since the first', function () {
    Log::spy();
    $stripe = fakeWalletStripe(charges: ['ch_wallet' => stripeChargePayload($this->wallet, 1000)]);

    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 1000));
    $stripe->charges['ch_wallet'] = stripeChargePayload($this->wallet, 2500);
    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 2500));
    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 1000));

    expect(WalletTransaction::query()->where('type', TransactionType::Adjustment)->pluck('amount_micros')->sort()->values()->all())
        ->toBe([-15_000_000, -10_000_000])
        ->and($this->wallet->fresh()->balance_micros)->toBe(-25_000_000);

    Log::shouldNotHaveReceived('error', [Mockery::pattern('/wallet/i'), Mockery::any()]);
});

function stripeChargePayload(Wallet $wallet, int $refundedMinorUnits, ?array $metadata = null): array
{
    return [
        'id' => 'ch_wallet',
        'object' => 'charge',
        'payment_intent' => 'pi_wallet',
        'amount' => 2500,
        'amount_refunded' => $refundedMinorUnits,
        'currency' => 'usd',
        'metadata' => $metadata ?? walletMetadata($wallet),
    ];
}

function sendRefundUpdatedWebhook(string $id, string $status): void
{
    sendStripeWebhook('charge.refund.updated', ['id' => $id, 'object' => 'refund', 'charge' => 'ch_wallet', 'payment_intent' => 'pi_wallet', 'amount' => 1500, 'currency' => 'usd', 'status' => $status, 'metadata' => []]);
}

test('a refund that fails gives back what it took once, and a later refund is debited again', function (string $status) {
    Mail::fake();
    $stripe = fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)], charges: ['ch_wallet' => stripeChargePayload($this->wallet, 2500)]);
    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));
    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 2500));

    $stripe->charges['ch_wallet'] = stripeChargePayload($this->wallet, 0);
    sendRefundUpdatedWebhook('re_failed', $status);
    sendRefundUpdatedWebhook('re_failed', $status);

    expect($this->wallet->fresh()->balance_micros)->toBe(25_000_000)
        ->and(WalletTransaction::query()->where('type', TransactionType::Adjustment)->pluck('amount_micros')->sort()->values()->all())
        ->toBe([-25_000_000, 25_000_000]);

    $stripe->charges['ch_wallet'] = stripeChargePayload($this->wallet, 2500);
    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 2500));

    expect($this->wallet->fresh()->balance_micros)->toBe(0);
})->with(['failed', 'canceled']);

test('a refund event that arrives again after its refund failed takes nothing back', function () {
    Mail::fake();
    $stripe = fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)], charges: ['ch_wallet' => stripeChargePayload($this->wallet, 2500)]);
    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));
    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 2500));

    $stripe->charges['ch_wallet'] = stripeChargePayload($this->wallet, 0);
    sendRefundUpdatedWebhook('re_failed', 'failed');
    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 2500));

    expect($this->wallet->fresh()->balance_micros)->toBe(25_000_000)
        ->and(WalletTransaction::query()->where('type', TransactionType::Adjustment)->pluck('amount_micros')->sort()->values()->all())
        ->toBe([-25_000_000, 25_000_000]);
});

test('a refund that arrives before its top-up is credited takes the money back once', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)], charges: ['ch_wallet' => stripeChargePayload($this->wallet, 2500)]);

    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 2500));
    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));
    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 2500));

    expect(WalletTransaction::query()->where('type', TransactionType::Adjustment)->sole()->amount_micros)->toBe(-25_000_000)
        ->and(WalletTransaction::query()->where('type', TransactionType::TopUp)->sole()->amount_micros)->toBe(25_000_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(0);
});

test('a refund and a lost dispute that arrive before the top-up is credited never take back more than it credits', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)], charges: ['ch_wallet' => stripeChargePayload($this->wallet, 1000)]);

    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 1000));
    sendStripeWebhook('charge.dispute.closed', ['id' => 'dp_wallet', 'object' => 'dispute', 'charge' => 'ch_wallet', 'payment_intent' => 'pi_wallet', 'amount' => 2500, 'currency' => 'usd', 'status' => 'lost', 'metadata' => []]);
    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));

    expect(WalletTransaction::query()->where('type', TransactionType::Adjustment)->pluck('amount_micros')->sort()->values()->all())
        ->toBe([-15_000_000, -10_000_000])
        ->and($this->wallet->fresh()->balance_micros)->toBe(0);
});

test('a failed refund after a second partial refund gives back only its own share', function () {
    Mail::fake();
    $stripe = fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)], charges: ['ch_wallet' => stripeChargePayload($this->wallet, 1000)]);
    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));
    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 1000));
    $stripe->charges['ch_wallet'] = stripeChargePayload($this->wallet, 2500);
    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 2500));

    $stripe->charges['ch_wallet'] = stripeChargePayload($this->wallet, 1000);
    sendRefundUpdatedWebhook('re_second', 'failed');

    expect($this->wallet->fresh()->balance_micros)->toBe(15_000_000);
});

test('a failed refund never gives back more than its refunds took', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)], charges: ['ch_wallet' => stripeChargePayload($this->wallet, 0)]);
    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));

    sendRefundUpdatedWebhook('re_never_debited', 'failed');

    expect($this->wallet->fresh()->balance_micros)->toBe(25_000_000)
        ->and(WalletTransaction::query()->where('type', TransactionType::Adjustment)->count())->toBe(0);
});

test('a failed refund that arrives before its refund event leaves the balance alone', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)], charges: ['ch_wallet' => stripeChargePayload($this->wallet, 0)]);
    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));

    sendRefundUpdatedWebhook('re_failed', 'failed');
    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 2500));

    expect($this->wallet->fresh()->balance_micros)->toBe(25_000_000)
        ->and(WalletTransaction::query()->where('type', TransactionType::Adjustment)->exists())->toBeFalse();
});

test('a refund that is still going or that failed on a payment that is not a top-up changes nothing', function () {
    Queue::fake();
    sendRefundUpdatedWebhook('re_pending', 'pending');
    sendRefundUpdatedWebhook('re_succeeded', 'succeeded');
    Queue::assertNotPushed(ProcessWalletStripeEvent::class);

    Queue::fake();
    fakeWalletStripe(charges: ['ch_wallet' => stripeChargePayload($this->wallet, 0, ['plan' => 'socials'])]);
    sendRefundUpdatedWebhook('re_subscription', 'failed');
    Queue::assertPushed(ProcessWalletStripeEvent::class, function (ProcessWalletStripeEvent $job): bool {
        app()->call([$job, 'handle']);

        return true;
    });

    expect(WalletTransaction::query()->count())->toBe(0);
});

test('a refund of a charge that is not a top-up debits nothing', function () {
    Queue::fake();

    sendStripeWebhook('charge.refunded', ['id' => 'ch_sub', 'object' => 'charge', 'payment_intent' => 'pi_sub', 'amount' => 1900, 'amount_refunded' => 1900, 'currency' => 'usd', 'metadata' => []]);

    Queue::assertNotPushed(ProcessWalletStripeEvent::class);
});

test('a lost dispute on a top-up is debited once and a won one is not', function () {
    Log::spy();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);
    $dispute = ['id' => 'dp_wallet', 'object' => 'dispute', 'charge' => 'ch_wallet', 'payment_intent' => 'pi_wallet', 'amount' => 2500, 'currency' => 'usd', 'metadata' => []];

    sendStripeWebhook('charge.dispute.closed', [...$dispute, 'id' => 'dp_won', 'status' => 'won']);
    sendStripeWebhook('charge.dispute.closed', [...$dispute, 'status' => 'lost']);
    sendStripeWebhook('charge.dispute.closed', [...$dispute, 'status' => 'lost']);

    expect(WalletTransaction::query()->where('type', TransactionType::Adjustment)->sole()->amount_micros)->toBe(-25_000_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(-25_000_000);

    Log::shouldNotHaveReceived('error', [Mockery::pattern('/wallet/i'), Mockery::any()]);
});

test('a lost dispute on a payment that is not a top-up debits nothing', function () {
    fakeWalletStripe(['pi_sub' => ['id' => 'pi_sub', 'object' => 'payment_intent', 'amount' => 1900, 'currency' => 'usd', 'metadata' => []]]);

    sendStripeWebhook('charge.dispute.closed', ['id' => 'dp_sub', 'object' => 'dispute', 'charge' => 'ch_sub', 'payment_intent' => 'pi_sub', 'amount' => 1900, 'currency' => 'usd', 'status' => 'lost', 'metadata' => []]);

    expect(WalletTransaction::query()->count())->toBe(0);
});

test('a payment, a refund or a declined automatic top-up of an account deleted since changes no wallet', function () {
    Mail::fake();
    $metadata = [...walletMetadata($this->wallet), 'trypost_wallet_account_id' => (string) Str::uuid()];
    $autoTopUpMetadata = [...walletMetadata($this->wallet, 150_000_000, 'auto_top_up'), 'trypost_wallet_account_id' => (string) Str::uuid()];
    fakeWalletStripe(charges: ['ch_wallet' => stripeChargePayload($this->wallet, 2500, $metadata)]);

    sendStripeWebhook('payment_intent.succeeded', walletPaymentIntent($this->wallet, overrides: ['metadata' => $metadata]));
    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 2500, $metadata));
    sendStripeWebhook('payment_intent.payment_failed', walletPaymentIntent($this->wallet, 'pi_auto', ['status' => 'requires_payment_method', 'metadata' => $autoTopUpMetadata]));

    expect(WalletTransaction::query()->count())->toBe(0);
    Mail::assertNothingQueued();
});

test('a refund of a charge Stripe reports with no amount takes back the whole top-up', function () {
    Mail::fake();
    $stripe = fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);
    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));
    $stripe->charges['ch_wallet'] = [...stripeChargePayload($this->wallet, 0), 'amount' => 0];

    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 2500));

    expect(WalletTransaction::query()->where('type', TransactionType::Adjustment)->sole()->amount_micros)->toBe(-25_000_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(0);
});

test('a top-up whose actor was deleted since is credited without an actor', function () {
    Mail::fake();
    $metadata = walletMetadata($this->wallet, actorId: (string) Str::uuid());
    fakeWalletStripe();

    sendStripeWebhook('payment_intent.succeeded', walletPaymentIntent($this->wallet, overrides: ['metadata' => $metadata]));

    $topUp = WalletTransaction::query()->sole();

    expect($topUp->amount_micros)->toBe(25_000_000)
        ->and($topUp->actor_id)->toBeNull();
});

test('a lost dispute without a payment is not a wallet event', function () {
    Queue::fake([ProcessWalletStripeEvent::class]);

    sendStripeWebhook('charge.dispute.closed', ['id' => 'dp_wallet', 'object' => 'dispute', 'charge' => 'ch_wallet', 'amount' => 2500, 'currency' => 'usd', 'status' => 'lost', 'metadata' => []]);

    Queue::assertNotPushed(ProcessWalletStripeEvent::class);
});

test('a failed credit is retried and credits the wallet', function () {
    Mail::fake();
    Queue::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)], failingRequests: 1);

    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));

    $job = null;
    Queue::assertPushed(ProcessWalletStripeEvent::class, function (ProcessWalletStripeEvent $pushed) use (&$job): bool {
        $job = $pushed;

        return true;
    });

    expect($job->tries)->toBeGreaterThan(1)
        ->and(fn () => app()->call([$job, 'handle']))->toThrow(ApiErrorException::class)
        ->and($this->wallet->fresh()->balance_micros)->toBe(0);

    app()->call([$job, 'handle']);

    expect($this->wallet->fresh()->balance_micros)->toBe(25_000_000);
});

test('a top-up is tracked in PostHog without revenue', function () {
    enablePostHog();
    Mail::fake();
    Bus::fake([CaptureAccountEvent::class]);
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)]);

    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));

    Bus::assertDispatched(CaptureAccountEvent::class, fn (CaptureAccountEvent $job): bool => $job->distinctId === $this->owner->id
        && $job->accountId === $this->account->id
        && $job->event === WalletEvent::ToppedUp
        && $job->properties === ['amount_usd' => 25, 'type' => TransactionType::TopUp->value]);
});

test('a top-up the queue cannot take fails the webhook so Stripe sends it again', function () {
    failDispatchOf(ProcessWalletStripeEvent::class);

    expect(fn () => event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet))))->toThrow(RuntimeException::class, 'Queue is down.');
});

test('reversals are found by their payment intent column', function () {
    Mail::fake();
    fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)], charges: ['ch_wallet' => stripeChargePayload($this->wallet, 1000)]);
    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));

    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 1000));
    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 1000));
    sendStripeWebhook('charge.dispute.closed', ['id' => 'dp_wallet', 'object' => 'dispute', 'charge' => 'ch_wallet', 'payment_intent' => 'pi_wallet', 'amount' => 2500, 'currency' => 'usd', 'status' => 'lost', 'metadata' => []]);

    $reversals = WalletTransaction::query()->where('type', TransactionType::Adjustment)->orderBy('amount_micros')->get();

    expect($reversals->pluck('amount_micros')->all())->toBe([-15_000_000, -10_000_000])
        ->and($reversals->pluck('idempotency_key')->all())->toBe(['card-dispute:dp_wallet', 'card-refund:pi_wallet:1000'])
        ->and($reversals->pluck('reversed_payment_intent_id')->unique()->all())->toBe(['pi_wallet'])
        ->and($reversals->pluck('meta')->filter()->all())->toBe([])
        ->and($this->wallet->fresh()->balance_micros)->toBe(0);
});

test('the Stripe webhook endpoint listens to every wallet event', function () {
    $events = config('cashier.webhook.events');

    expect($events)->toContain(...StripeWalletListener::events())
        ->and($events)->toBe(array_values(array_unique($events)));
});

test('the job carries only the fields it reads from the event', function () {
    Queue::fake();
    $event = checkoutSessionCompletedEvent($this->wallet, ['customer_details' => ['email' => 'owner@example.com', 'address' => ['line1' => 'Main St']]]);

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
        app(CreditWalletTopUp::class)->execute($this->account, 'pi_wallet', 25_000_000, TransactionType::TopUp, $this->owner->id, null, new TopUpPayment(Currency::Usd, 2500));

        Mail::assertNothingQueued();
        Bus::assertNotDispatched(CaptureAccountEvent::class);
    });

    Mail::assertQueued(WalletToppedUp::class);
    Bus::assertDispatched(CaptureAccountEvent::class);
});

test('a top-up reported twice, spent, refunded in part, given back by a failed refund, refunded in full and lost in a dispute keeps a ledger that adds up', function () {
    Mail::fake();
    Queue::fake([CheckWalletBalance::class]);
    $stripe = fakeWalletStripe(['pi_wallet' => walletPaymentIntent($this->wallet)], charges: ['ch_wallet' => stripeChargePayload($this->wallet, 1000)]);
    event(new WebhookReceived(checkoutSessionCompletedEvent($this->wallet)));
    sendStripeWebhook('payment_intent.succeeded', walletPaymentIntent($this->wallet));
    app(ChargeWallet::class)->execute($this->account, Operation::XPostRead, 3);

    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 1000));
    $stripe->charges['ch_wallet'] = stripeChargePayload($this->wallet, 0);
    sendRefundUpdatedWebhook('re_first', 'failed');
    $stripe->charges['ch_wallet'] = stripeChargePayload($this->wallet, 2500);
    sendStripeWebhook('charge.refunded', stripeChargePayload($this->wallet, 2500));
    sendStripeWebhook('charge.dispute.closed', ['id' => 'dp_wallet', 'object' => 'dispute', 'charge' => 'ch_wallet', 'payment_intent' => 'pi_wallet', 'amount' => 2500, 'currency' => 'usd', 'status' => 'lost', 'metadata' => []]);

    expect(WalletTransaction::query()->where('type', TransactionType::TopUp)->sole()->amount_micros)->toBe(25_000_000)
        ->and(WalletTransaction::query()->where('type', TransactionType::Adjustment)->pluck('amount_micros')->sort()->values()->all())->toBe([-25_000_000, -10_000_000, 10_000_000])
        ->and($this->wallet->fresh()->balance_micros)->toBe(-15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});
