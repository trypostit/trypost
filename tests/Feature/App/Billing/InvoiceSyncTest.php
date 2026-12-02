<?php

declare(strict_types=1);

use App\Actions\Billing\Invoice\SyncStripeInvoice;
use App\Enums\Billing\Currency;
use App\Enums\Billing\Interval;
use App\Enums\Invoice\BillingReason;
use App\Enums\Invoice\Status;
use App\Enums\Plan\Slug;
use App\Jobs\Billing\SyncInvoice;
use App\Jobs\Billing\SyncRefundedInvoice;
use App\Listeners\StripeInvoiceListener;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\Offer;
use App\Models\Plan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Cashier\Events\WebhookReceived;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * @param  array<string, array<string, mixed>>  $invoices
 * @param  array<string, array<string, mixed>>  $paymentIntents
 * @param  array<string, string>  $invoiceByPaymentIntent
 */
function fakeStripeInvoices(array $invoices, array $paymentIntents = [], array $invoiceByPaymentIntent = []): ClientInterface
{
    config(['cashier.secret' => 'sk_test_fake']);

    $client = new class($invoices, $paymentIntents, $invoiceByPaymentIntent) implements ClientInterface
    {
        /** @var list<string> */
        public array $requests = [];

        public function __construct(private array $invoices, private array $paymentIntents, private array $invoiceByPaymentIntent) {}

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
        {
            $path = Str::before(Str::after($absUrl, '/v1/'), '?');
            $this->requests[] = $path;

            if ($path === 'invoices') {
                return $this->json(['object' => 'list', 'data' => array_values($this->invoices), 'has_more' => false, 'url' => '/v1/invoices']);
            }

            if ($path === 'invoice_payments') {
                $invoiceId = data_get($this->invoiceByPaymentIntent, data_get($params, 'payment.payment_intent'));
                $data = blank($invoiceId) ? [] : [['object' => 'invoice_payment', 'invoice' => $invoiceId]];

                return $this->json(['object' => 'list', 'data' => $data, 'has_more' => false, 'url' => '/v1/invoice_payments']);
            }

            $found = data_get($this->invoices, Str::after($path, 'invoices/')) ?? data_get($this->paymentIntents, Str::after($path, 'payment_intents/'));

            if (blank($found)) {
                return [json_encode(['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => 'No such object']]), Response::HTTP_NOT_FOUND, []];
            }

            return $this->json($found);
        }

        private function json(array $body): array
        {
            return [json_encode($body), Response::HTTP_OK, []];
        }
    };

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
        'hosted_invoice_url' => 'https://invoice.stripe.test/in_usd',
        'invoice_pdf' => 'https://invoice.stripe.test/in_usd.pdf',
    ], $overrides);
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

beforeEach(function () {
    $this->account = Account::factory()->create(['stripe_id' => 'cus_invoice']);
    $this->plan = Plan::query()->where('slug', Slug::Socials)->firstOrFail();
    $this->plan->update(['stripe_monthly_price_id' => 'price_socials_monthly']);
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

test('a paid invoice in dollars is copied with its plan, offer, card and stripe fee in dollars', function () {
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

test('an invoice in reais keeps its own amounts and converts at the rate of the closest dollar charge', function () {
    Invoice::factory()->create(['stripe_exchange_rate' => 5.0, 'paid_at' => now()->subDays(10)]);
    Invoice::factory()->create(['stripe_exchange_rate' => 5.5, 'paid_at' => now()->subDay()]);
    Invoice::factory()->create(['stripe_exchange_rate' => 6.0, 'paid_at' => now()->addDays(5)]);
    fakeStripeInvoices(
        ['in_brl' => stripeInvoicePayload(['id' => 'in_brl', 'currency' => 'brl', 'amount_paid' => 9900, 'payments' => ['data' => [['payment' => ['payment_intent' => 'pi_brl']]]]])],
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

test('a refunded invoice keeps its paid status and records the refund on the day it was made', function () {
    $refundedAt = now()->subMinutes(5)->startOfSecond();
    fakeStripeInvoices(
        ['in_usd' => stripeInvoicePayload()],
        ['pi_usd' => stripePaymentIntentPayload('pi_usd', ['amount_refunded' => 1900, 'refunds' => ['data' => [['object' => 'refund', 'created' => $refundedAt->timestamp]]]])],
    );

    $invoice = SyncStripeInvoice::execute('in_usd');

    expect($invoice->status)->toBe(Status::Paid)
        ->and($invoice->amount_refunded)->toBe(1900)
        ->and($invoice->amount_refunded_usd)->toBe(1900)
        ->and($invoice->refunded_at->equalTo($refundedAt))->toBeTrue();
});

test('an open invoice is copied without a charge and syncing it again updates the same row', function () {
    fakeStripeInvoices(['in_usd' => stripeInvoicePayload(['status' => 'open', 'amount_paid' => 0, 'amount_remaining' => 1900, 'status_transitions' => ['paid_at' => null], 'payments' => ['data' => []]])]);

    SyncStripeInvoice::execute('in_usd');
    SyncStripeInvoice::execute('in_usd');

    $invoice = Invoice::query()->sole();

    expect($invoice->status)->toBe(Status::Open)
        ->and($invoice->paid_at)->toBeNull()
        ->and($invoice->fee)->toBeNull()
        ->and($invoice->amount_paid_usd)->toBe(0);
});

test('an invoice deleted in stripe is deleted here', function () {
    Invoice::factory()->create(['stripe_id' => 'in_gone']);
    fakeStripeInvoices([]);

    expect(SyncStripeInvoice::execute('in_gone'))->toBeNull()
        ->and(Invoice::query()->exists())->toBeFalse();
});

test('invoice and refund webhooks queue a sync of the invoice they name', function (string $type, array $object, string $job) {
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

test('other webhooks and a charge without a payment queue nothing', function (string $type, array $object) {
    Queue::fake();

    (new StripeInvoiceListener)->handle(new WebhookReceived(['type' => $type, 'data' => ['object' => $object]]));

    Queue::assertNothingPushed();
})->with([
    'subscription' => ['customer.subscription.updated', ['id' => 'sub_1']],
    'charge without payment intent' => ['charge.refunded', ['id' => 'ch_1', 'payment_intent' => null]],
]);

test('a refund finds its invoice through the payment and syncs it', function () {
    Queue::fake();
    fakeStripeInvoices([], [], ['pi_usd' => 'in_usd']);

    (new SyncRefundedInvoice('pi_usd'))->handle();
    (new SyncRefundedInvoice('pi_other'))->handle();

    Queue::assertPushed(SyncInvoice::class, 1);
    Queue::assertPushed(SyncInvoice::class, fn (SyncInvoice $job): bool => $job->stripeInvoiceId === 'in_usd');
});

test('the import copies every invoice once, however often it runs', function () {
    fakeStripeInvoices(
        ['in_usd' => stripeInvoicePayload(), 'in_open' => stripeInvoicePayload(['id' => 'in_open', 'status' => 'open', 'payments' => ['data' => []]])],
        ['pi_usd' => stripePaymentIntentPayload('pi_usd')],
    );

    $this->artisan('billing:import-invoices')->assertSuccessful();
    $this->artisan('billing:import-invoices')->assertSuccessful();

    expect(Invoice::query()->pluck('stripe_id')->sort()->values()->all())->toBe(['in_open', 'in_usd']);
});
