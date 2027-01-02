<?php

declare(strict_types=1);

use App\Actions\Billing\Invoice\SyncStripeInvoice;
use App\Enums\Billing\Currency;
use App\Enums\Billing\Interval;
use App\Enums\Invoice\BillingReason;
use App\Enums\Invoice\Kind;
use App\Enums\Invoice\Status;
use App\Enums\Plan\Slug;
use App\Jobs\Billing\SyncInvoice;
use App\Jobs\Billing\SyncRefundedInvoice;
use App\Listeners\StripeInvoiceListener;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\Offer;
use App\Models\Plan;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\Worker;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Cashier\Events\WebhookReceived;
use Stripe\ApiRequestor;
use Stripe\Exception\InvalidRequestException;
use Tests\FakeStripeInvoiceClient;

/**
 * @param  array<string, array<string, mixed>>  $invoices
 * @param  array<string, array<string, mixed>>  $paymentIntents
 * @param  array<string, string>  $invoiceByPaymentIntent
 */
function fakeStripeInvoices(array $invoices, array $paymentIntents = [], array $invoiceByPaymentIntent = [], ?string $errorCode = null): FakeStripeInvoiceClient
{
    config(['cashier.secret' => 'sk_test_fake']);

    $client = new FakeStripeInvoiceClient($invoices, $paymentIntents, $invoiceByPaymentIntent, $errorCode);
    ApiRequestor::setHttpClient($client);

    return $client;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function stripeInvoicePayload(array $overrides = []): array
{
    return array_replace_recursive([
        'id' => 'in_usd',
        'object' => 'invoice',
        'customer' => 'cus_invoice',
        'number' => 'ABC-0001',
        'status' => 'paid',
        'billing_reason' => 'subscription_create',
        'currency' => 'usd',
        'subtotal' => 1900,
        'total' => 1900,
        'amount_due' => 1900,
        'amount_paid' => 1900,
        'amount_remaining' => 0,
        'total_discount_amounts' => [],
        'created' => now()->subHour()->timestamp,
        'period_start' => now()->subHour()->timestamp,
        'period_end' => now()->addMonth()->timestamp,
        'status_transitions' => ['finalized_at' => now()->subHour()->timestamp, 'paid_at' => now()->subHour()->timestamp],
        'parent' => ['subscription_details' => ['subscription' => 'sub_invoice', 'metadata' => []]],
        'lines' => ['object' => 'list', 'data' => [['object' => 'line_item', 'amount' => 1900, 'pricing' => ['price_details' => ['price' => 'price_socials_monthly']]]]],
        'payments' => ['object' => 'list', 'data' => [['object' => 'invoice_payment', 'status' => 'paid', 'payment' => ['type' => 'payment_intent', 'payment_intent' => 'pi_usd']]]],
    ], $overrides);
}

/**
 * @return array<string, mixed>
 */
function stripeBrlInvoicePayload(): array
{
    return stripeInvoicePayload(['id' => 'in_brl', 'currency' => 'brl', 'amount_paid' => 9900, 'payments' => ['data' => [['payment' => ['payment_intent' => 'pi_brl']]]]]);
}

/**
 * @param  array<string, mixed>  $charge
 * @return array<string, mixed>
 */
function stripePaymentIntentPayload(string $id, array $charge = []): array
{
    return [
        'id' => $id,
        'object' => 'payment_intent',
        'latest_charge' => array_replace_recursive([
            'id' => "ch_{$id}",
            'object' => 'charge',
            'amount_refunded' => 0,
            'billing_details' => ['address' => ['country' => 'US']],
            'payment_method_details' => ['card' => ['brand' => 'visa', 'country' => 'US']],
            'balance_transaction' => ['object' => 'balance_transaction', 'currency' => 'brl', 'exchange_rate' => 5.5, 'fee' => 600, 'net' => 9850],
            'refunds' => ['object' => 'list', 'data' => []],
        ], $charge),
    ];
}

function invoiceSyncWorker(): Worker
{
    Exceptions::fake();
    Event::fake([JobFailed::class]);
    Queue::swap(Queue::getFacadeRoot()->queue);
    app()->forgetInstance('queue.worker');

    return app('queue.worker')->setCache(app('cache.store'));
}

function runNextInvoiceSync(Worker $worker): void
{
    $worker->runNextJob('database', 'default', new WorkerOptions(sleep: 0, maxTries: 1));
}

beforeEach(function (): void {
    $this->account = Account::factory()->create(['stripe_id' => 'cus_invoice']);
    $this->plan = Plan::query()->where('slug', Slug::Socials)->firstOrFail();
    $this->plan->update(['stripe_monthly_price_id' => 'price_socials_monthly']);
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

test('a paid invoice in dollars is copied with its plan, offer, card and stripe fee in dollars', function (): void {
    $offer = Offer::factory()->create();
    fakeStripeInvoices(
        ['in_usd' => stripeInvoicePayload([
            'total_discount_amounts' => [['amount' => 1800, 'discount' => 'di_1']],
            'parent' => ['subscription_details' => ['metadata' => ['trypost_offer_id' => $offer->id]]],
        ])],
        ['pi_usd' => stripePaymentIntentPayload('pi_usd')],
    );

    $invoice = SyncStripeInvoice::execute('in_usd');

    expect($invoice->only(['account_id', 'stripe_subscription_id', 'status', 'billing_reason', 'plan_id', 'interval', 'offer_id', 'currency', 'amount_paid', 'discount_amount', 'settlement_currency', 'fee', 'net', 'customer_country', 'card_brand', 'card_country']))->toEqual([
        'account_id' => $this->account->id,
        'stripe_subscription_id' => 'sub_invoice',
        'status' => Status::Paid,
        'billing_reason' => BillingReason::SubscriptionCreate,
        'plan_id' => $this->plan->id,
        'interval' => Interval::Monthly,
        'offer_id' => $offer->id,
        'currency' => Currency::Usd,
        'amount_paid' => 1900,
        'discount_amount' => 1800,
        'settlement_currency' => Currency::Brl,
        'fee' => 600,
        'net' => 9850,
        'customer_country' => 'US',
        'card_brand' => 'visa',
        'card_country' => 'US',
    ])->and($invoice->only(['usd_rate', 'amount_paid_usd', 'discount_usd', 'fee_usd', 'net_usd']))->toEqual([
        'usd_rate' => 1.0,
        'amount_paid_usd' => 1900,
        'discount_usd' => 1800,
        'fee_usd' => 109,
        'net_usd' => 1791,
    ]);
});

test('an invoice in reais keeps its own amounts and converts at the rate of the closest dollar charge', function (): void {
    Invoice::factory()->create(['stripe_exchange_rate' => 5.0, 'paid_at' => now()->subDays(10)]);
    Invoice::factory()->create(['stripe_exchange_rate' => 5.5, 'paid_at' => now()->subDay()]);
    Invoice::factory()->create(['stripe_exchange_rate' => 6.0, 'paid_at' => now()->addDays(5)]);
    fakeStripeInvoices(
        ['in_brl' => stripeBrlInvoicePayload()],
        ['pi_brl' => stripePaymentIntentPayload('pi_brl', ['balance_transaction' => ['exchange_rate' => null, 'fee' => 440, 'net' => 9460]])],
    );

    $invoice = SyncStripeInvoice::execute('in_brl');

    expect($invoice->only(['currency', 'amount_paid', 'fee', 'usd_rate', 'amount_paid_usd', 'fee_usd', 'net_usd']))->toEqual([
        'currency' => Currency::Brl,
        'amount_paid' => 9900,
        'fee' => 440,
        'usd_rate' => 1 / 5.5,
        'amount_paid_usd' => 1800,
        'fee_usd' => 80,
        'net_usd' => 1720,
    ]);
});

test('a refunded invoice keeps its paid status and records the refund on the day it was made', function (): void {
    $refundedAt = now()->subMinutes(5)->startOfSecond();
    fakeStripeInvoices(
        ['in_usd' => stripeInvoicePayload()],
        ['pi_usd' => stripePaymentIntentPayload('pi_usd', ['amount_refunded' => 1900, 'refunds' => ['data' => [
            ['object' => 'refund', 'status' => 'succeeded', 'created' => $refundedAt->timestamp],
            ['object' => 'refund', 'status' => 'failed', 'created' => now()->timestamp],
        ]]])],
    );

    $invoice = SyncStripeInvoice::execute('in_usd');

    expect($invoice->status)->toBe(Status::Paid)
        ->and($invoice->amount_refunded)->toBe(1900)
        ->and($invoice->amount_refunded_usd)->toBe(1900)
        ->and($invoice->refunded_at->equalTo($refundedAt))->toBeTrue();
});

test('an open invoice is copied without a charge and syncing it again updates the same row', function (): void {
    fakeStripeInvoices(['in_usd' => stripeInvoicePayload(['status' => 'open', 'amount_paid' => 0, 'amount_remaining' => 1900, 'status_transitions' => ['paid_at' => null], 'payments' => ['data' => []]])]);

    SyncStripeInvoice::execute('in_usd');
    SyncStripeInvoice::execute('in_usd');

    $invoice = Invoice::query()->sole();

    expect($invoice->status)->toBe(Status::Open)
        ->and($invoice->paid_at)->toBeNull()
        ->and($invoice->fee)->toBeNull()
        ->and($invoice->amount_paid_usd)->toBe(0);
});

test('an invoice deleted in stripe is deleted here', function (): void {
    Invoice::factory()->create(['stripe_id' => 'in_gone']);
    fakeStripeInvoices([]);

    expect(SyncStripeInvoice::execute('in_gone'))->toBeNull()
        ->and(Invoice::query()->exists())->toBeFalse();
});

test('invoice and refund webhooks queue a sync of the invoice they name', function (string $type, array $object, string $job): void {
    Queue::fake();

    (new StripeInvoiceListener)->handle(new WebhookReceived(['type' => $type, 'data' => ['object' => $object]]));

    Queue::assertPushed($job);
})->with([
    'paid' => ['invoice.paid', ['id' => 'in_1'], SyncInvoice::class],
    'voided' => ['invoice.voided', ['id' => 'in_1'], SyncInvoice::class],
    'deleted' => ['invoice.deleted', ['id' => 'in_1'], SyncInvoice::class],
    'refunded' => ['charge.refunded', ['id' => 'ch_1', 'payment_intent' => 'pi_1'], SyncRefundedInvoice::class],
    'refund updated' => ['charge.refund.updated', ['id' => 're_1', 'payment_intent' => 'pi_1'], SyncRefundedInvoice::class],
]);

test('other webhooks and a charge without a payment queue nothing', function (string $type, array $object): void {
    Queue::fake();

    (new StripeInvoiceListener)->handle(new WebhookReceived(['type' => $type, 'data' => ['object' => $object]]));

    Queue::assertNothingPushed();
})->with([
    'subscription' => ['customer.subscription.updated', ['id' => 'sub_1']],
    'charge without payment intent' => ['charge.refunded', ['id' => 'ch_1', 'payment_intent' => null]],
]);

test('a refund finds its invoice through the payment and syncs it', function (): void {
    Queue::fake();
    fakeStripeInvoices([], [], ['pi_usd' => 'in_usd']);

    (new SyncRefundedInvoice('pi_usd'))->handle();
    (new SyncRefundedInvoice('pi_other'))->handle();

    Queue::assertPushed(SyncInvoice::class, 1);
    Queue::assertPushed(SyncInvoice::class, fn (SyncInvoice $job): bool => $job->stripeInvoiceId === 'in_usd');
});

test('the import copies every invoice once, however often it runs', function (): void {
    fakeStripeInvoices(
        ['in_usd' => stripeInvoicePayload(), 'in_open' => stripeInvoicePayload(['id' => 'in_open', 'status' => 'open', 'payments' => ['data' => []]])],
        ['pi_usd' => stripePaymentIntentPayload('pi_usd')],
    );

    $this->artisan('billing:import-invoices')->assertSuccessful();
    $this->artisan('billing:import-invoices')->assertSuccessful();

    expect(Invoice::query()->pluck('stripe_id')->sort()->values()->all())->toBe(['in_open', 'in_usd']);
});

test('an invoice in reais synced before any dollar invoice is converted once the import has them all', function (): void {
    fakeStripeInvoices(
        [
            'in_brl' => stripeBrlInvoicePayload(),
            'in_usd' => stripeInvoicePayload(['status_transitions' => ['paid_at' => now()->subDays(2)->timestamp]]),
        ],
        [
            'pi_brl' => stripePaymentIntentPayload('pi_brl', ['balance_transaction' => ['exchange_rate' => null]]),
            'pi_usd' => stripePaymentIntentPayload('pi_usd'),
        ],
    );

    $this->artisan('billing:import-invoices')->assertSuccessful();

    $invoice = Invoice::query()->where('stripe_id', 'in_brl')->sole();

    expect($invoice->usd_rate)->toEqualWithDelta(1 / 5.5, 0.0000001)
        ->and($invoice->amount_paid_usd)->toBe(1800);
});

test('an invoice in reais with no dollar invoice to borrow a rate from has no dollar values', function (): void {
    fakeStripeInvoices(
        ['in_brl' => stripeBrlInvoicePayload()],
        ['pi_brl' => stripePaymentIntentPayload('pi_brl', ['balance_transaction' => ['exchange_rate' => null]])],
    );

    $invoice = SyncStripeInvoice::execute('in_brl');

    expect($invoice->only(['amount_paid', 'usd_rate', 'amount_paid_usd', 'fee_usd', 'net_usd']))->toEqual([
        'amount_paid' => 9900,
        'usd_rate' => null,
        'amount_paid_usd' => null,
        'fee_usd' => null,
        'net_usd' => null,
    ]);
});

test('a plan change takes the plan of the line it charges, not of the credit for the old one', function (): void {
    $workspaces = Plan::query()->where('slug', Slug::Workspaces)->firstOrFail();
    $workspaces->update(['stripe_yearly_price_id' => 'price_workspaces_yearly']);
    fakeStripeInvoices(
        ['in_usd' => stripeInvoicePayload(['billing_reason' => 'subscription_update', 'lines' => ['data' => [
            ['object' => 'line_item', 'amount' => -1900, 'pricing' => ['price_details' => ['price' => 'price_socials_monthly']]],
            ['object' => 'line_item', 'amount' => 99000, 'pricing' => ['price_details' => ['price' => 'price_workspaces_yearly']]],
        ]]])],
        ['pi_usd' => stripePaymentIntentPayload('pi_usd')],
    );

    $invoice = SyncStripeInvoice::execute('in_usd');

    expect($invoice->plan_id)->toBe($workspaces->id)
        ->and($invoice->interval)->toBe(Interval::Yearly);
});

test('an invoice carrying a balance top-up is a top-up, and any other is a subscription', function (): void {
    fakeStripeInvoices(
        [
            'in_top_up' => stripeInvoicePayload([
                'id' => 'in_top_up',
                'billing_reason' => 'manual',
                'parent' => null,
                'metadata' => ['trypost_wallet_account_id' => fake()->uuid(), 'trypost_wallet_type' => 'top_up'],
            ]),
            'in_usd' => stripeInvoicePayload(),
        ],
        ['pi_usd' => stripePaymentIntentPayload('pi_usd')],
    );

    expect(SyncStripeInvoice::execute('in_top_up')->kind)->toBe(Kind::Wallet)
        ->and(SyncStripeInvoice::execute('in_usd')->kind)->toBe(Kind::Subscription)
        ->and(SyncStripeInvoice::execute('in_top_up')->stripe_subscription_id)->toBeNull();
});

test('a stripe error other than a missing invoice is thrown and keeps the invoice', function (): void {
    Invoice::factory()->create(['stripe_id' => 'in_usd']);
    fakeStripeInvoices([], errorCode: 'parameter_invalid');

    expect(fn () => SyncStripeInvoice::execute('in_usd'))->toThrow(InvalidRequestException::class)
        ->and(Invoice::query()->where('stripe_id', 'in_usd')->exists())->toBeTrue();
});

test('an offer id that names no offer is left out', function (string $offerId): void {
    fakeStripeInvoices(
        ['in_usd' => stripeInvoicePayload(['parent' => ['subscription_details' => ['metadata' => ['trypost_offer_id' => $offerId]]]])],
        ['pi_usd' => stripePaymentIntentPayload('pi_usd')],
    );

    expect(SyncStripeInvoice::execute('in_usd')->offer_id)->toBeNull();
})->with([
    'not a uuid' => ['bf26'],
    'unknown uuid' => [(string) Str::uuid()],
]);

test('an invoice paid outside stripe for an unknown customer reads no charge and takes the billing address country', function (): void {
    $client = fakeStripeInvoices(['in_usd' => stripeInvoicePayload([
        'customer' => 'cus_unknown',
        'customer_address' => ['country' => 'BR'],
        'payments' => ['data' => [['status' => 'paid', 'payment' => ['type' => 'out_of_band_payment', 'payment_intent' => null]]]],
    ])]);

    $invoice = SyncStripeInvoice::execute('in_usd');

    expect($invoice->only(['account_id', 'fee', 'customer_country']))->toEqual(['account_id' => null, 'fee' => null, 'customer_country' => 'BR'])
        ->and($client->requests)->not->toContain('payment_intents');
});

test('a dispatched WebhookReceived reaches the invoice listener once', function (): void {
    Queue::fake();

    event(new WebhookReceived(['type' => 'invoice.paid', 'data' => ['object' => ['id' => 'in_usd']]]));

    Queue::assertPushedOnce(SyncInvoice::class);
});

test('a failing dispatch is swallowed and the webhook is still answered', function (): void {
    config(['cashier.webhook.secret' => null]);
    failDispatchOf(SyncInvoice::class);
    Log::spy();

    $this->postJson(route('cashier.webhook'), [
        'id' => 'evt_invoice_paid',
        'type' => 'invoice.paid',
        'data' => ['object' => ['id' => 'in_usd', 'customer' => 'cus_invoice']],
    ])->assertOk();

    Log::shouldHaveReceived('error')->withArgs(fn (string $message): bool => Str::contains($message, 'Stripe invoice sync error'))->once();
});

test('the import goes on past an invoice it cannot store and reports the failure', function (): void {
    fakeStripeInvoices(
        ['in_eur' => stripeInvoicePayload(['id' => 'in_eur', 'currency' => 'eur', 'payments' => ['data' => []]]), 'in_usd' => stripeInvoicePayload()],
        ['pi_usd' => stripePaymentIntentPayload('pi_usd')],
    );

    $this->artisan('billing:import-invoices')->assertFailed();

    expect(Invoice::query()->pluck('stripe_id')->all())->toBe(['in_usd']);
});

test('an invoice in reais borrows the rate of a later dollar charge when it is the closest', function (): void {
    Invoice::factory()->create(['stripe_exchange_rate' => 5.0, 'paid_at' => now()->subDays(10)]);
    Invoice::factory()->create(['stripe_exchange_rate' => 6.0, 'paid_at' => now()->subMinutes(30)]);
    fakeStripeInvoices(['in_brl' => stripeBrlInvoicePayload()], ['pi_brl' => stripePaymentIntentPayload('pi_brl', ['balance_transaction' => ['exchange_rate' => null]])]);

    expect(SyncStripeInvoice::execute('in_brl')->amount_paid_usd)->toBe(1650);
});

test('the country of the card that paid wins over the billing address', function (): void {
    fakeStripeInvoices(
        ['in_usd' => stripeInvoicePayload(['customer_address' => ['country' => 'BR']])],
        ['pi_usd' => stripePaymentIntentPayload('pi_usd')],
    );

    expect(SyncStripeInvoice::execute('in_usd')->customer_country)->toBe('US');
});

test('a sync stripe answers as busy goes back to the queue and leaves the stored invoice alone', function (string $resource, string $code): void {
    $invoice = Invoice::factory()->create(['stripe_id' => 'in_usd', 'status' => Status::Open]);
    $client = fakeStripeInvoices(['in_usd' => stripeInvoicePayload()], ['pi_usd' => stripePaymentIntentPayload('pi_usd')]);
    $client->busyResponses = [$resource => 1];
    $client->busyCode = $code;
    $job = (new SyncInvoice('in_usd'))->withFakeQueueInteractions();

    $job->handle();

    $job->assertReleased(delay: 60);
    $job->assertNotFailed();
    expect($invoice->fresh()->status)->toBe(Status::Open);
})->with([
    'the invoice is locked' => ['invoices', 'lock_timeout'],
    'the payment is locked' => ['payment_intents', 'lock_timeout'],
    'too many requests' => ['invoices', 'rate_limit'],
]);

test('a sync stripe keeps answering as busy waits longer each time, up to ten minutes', function (int $attempt, int $seconds): void {
    fakeStripeInvoices(['in_usd' => stripeInvoicePayload()])->busyResponses = ['invoices' => 1];
    $job = (new SyncInvoice('in_usd'))->withFakeQueueInteractions();
    $job->job->attempts = $attempt;

    $job->handle();

    $job->assertReleased(delay: $seconds);
})->with([
    'first' => [1, 60],
    'second' => [2, 120],
    'third' => [3, 300],
    'fourth' => [4, 600],
    'every later one' => [12, 600],
]);

test('a sync that finds the invoice locked more often than its allowed exceptions still stores it, without reporting', function (): void {
    $worker = invoiceSyncWorker();
    $client = fakeStripeInvoices(['in_usd' => stripeInvoicePayload()], ['pi_usd' => stripePaymentIntentPayload('pi_usd')]);
    $client->busyResponses = ['invoices' => 5];
    SyncInvoice::dispatch('in_usd')->onConnection('database');

    foreach (range(1, 5) as $lockedAttempt) {
        runNextInvoiceSync($worker);
        $this->travel(601)->seconds();
    }

    expect(Invoice::query()->exists())->toBeFalse()
        ->and(DB::table('jobs')->count())->toBe(1);

    runNextInvoiceSync($worker);

    expect(Invoice::query()->where('stripe_id', 'in_usd')->sole()->status)->toBe(Status::Paid)
        ->and(DB::table('jobs')->count())->toBe(0);
    Event::assertNotDispatched(JobFailed::class);
    Exceptions::assertNothingReported();
});

test('a sync whose invoice is still locked after six hours fails and is reported', function (): void {
    $worker = invoiceSyncWorker();
    $client = fakeStripeInvoices(['in_usd' => stripeInvoicePayload()]);
    $client->busyResponses = ['invoices' => 2];
    SyncInvoice::dispatch('in_usd')->onConnection('database');

    runNextInvoiceSync($worker);
    $this->travel(7)->hours();
    runNextInvoiceSync($worker);

    expect(DB::table('jobs')->count())->toBe(0);
    Event::assertDispatchedTimes(JobFailed::class, 1);
    Exceptions::assertReported(MaxAttemptsExceededException::class);
});

test('a sync stripe refuses for any other reason is reported and fails after three exceptions', function (): void {
    $worker = invoiceSyncWorker();
    fakeStripeInvoices([], errorCode: 'parameter_invalid');
    SyncInvoice::dispatch('in_usd')->onConnection('database');

    foreach (range(1, 3) as $refusedAttempt) {
        Event::assertNotDispatched(JobFailed::class);
        runNextInvoiceSync($worker);
        $this->travel(121)->seconds();
    }

    expect(DB::table('jobs')->count())->toBe(0);
    Event::assertDispatchedTimes(JobFailed::class, 1);
    Exceptions::assertReported(InvalidRequestException::class);
    Exceptions::assertReportedCount(3);
});
