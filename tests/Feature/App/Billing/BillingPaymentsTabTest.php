<?php

declare(strict_types=1);

use App\Enums\Billing\Currency;
use App\Enums\Invoice\BillingReason;
use App\Enums\Invoice\Kind;
use App\Models\Invoice;
use Inertia\Testing\AssertableInertia;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function (): void {
    config()->set('trypost.self_hosted', false);

    $this->owner = workspaceOwner();
    subscribeAccount($this->owner->account);
});

afterEach(function (): void {
    ApiRequestor::setHttpClient(null);
});

test('the payments tab lists the plan and balance payments of the account a page at a time, newest first', function (): void {
    config()->set('app.pagination.default', 2);
    $topUp = Invoice::factory()->for($this->owner->account)->wallet()->create(['paid_at' => now()->subDay()]);
    $renewal = Invoice::factory()->for($this->owner->account)->create(['paid_at' => now()->subMonth(), 'amount_paid' => 1900]);
    $first = Invoice::factory()->for($this->owner->account)->create(['paid_at' => now()->subMonths(2)]);
    Invoice::factory()->for($this->owner->account)->create(['amount_paid' => 0, 'paid_at' => now()]);
    Invoice::factory()->create(['paid_at' => now()]);

    $firstPage = $this->actingAs($this->owner)
        ->get(route('app.billing.index', ['tab' => 'payments']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('payments.data', 2)
            ->where('payments.data.0.id', $topUp->id)
            ->where('payments.data.0.kind', 'wallet')
            ->where('payments.data.0.total', '$25.00')
            ->where('payments.data.0.invoice_url', route('app.billing.invoices.show', $topUp))
            ->where('payments.data.1.id', $renewal->id)
            ->where('payments.data.1.kind', 'subscription')
            ->where('payments.data.1.total', '$19.00')
        )
        ->viewData('page');

    expect(data_get($firstPage, 'matchPropsOn'))->toContain('payments.data.id');

    $this->get(route('app.billing.index', ['tab' => 'payments', 'page' => 2]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('payments.data', 1)
            ->where('payments.data.0.id', $first->id)
        );
});

test('each payment says what it paid for, with its invoice number', function (array $attributes, string $description): void {
    Invoice::factory()->for($this->owner->account)->create(['number' => 'TP-0042', ...$attributes]);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index', ['tab' => 'payments']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('payments.data.0.description', $description)
            ->where('payments.data.0.number', 'TP-0042')
            ->where('payments.data.0.refunded', false));
})->with([
    'first payment' => [['billing_reason' => BillingReason::SubscriptionCreate], 'started'],
    'monthly renewal' => [['billing_reason' => BillingReason::SubscriptionCycle], 'renewal'],
    'plan change' => [['billing_reason' => BillingReason::SubscriptionUpdate], 'plan_change'],
    'balance top-up' => [['kind' => Kind::Wallet, 'billing_reason' => BillingReason::Manual], 'top_up'],
    'anything else' => [['billing_reason' => BillingReason::Manual], 'subscription'],
]);

test('a refunded payment says so', function (): void {
    Invoice::factory()->for($this->owner->account)->create(['refunded_at' => now()]);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index', ['tab' => 'payments']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('payments.data.0.refunded', true));
});

test('a payment in reais shows its amount in reais', function (): void {
    Invoice::factory()->for($this->owner->account)->create(['currency' => Currency::Brl, 'amount_paid' => 9900]);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index', ['tab' => 'payments']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('payments.data.0.total', 'R$99.00'));
});

test('the payments tab is loaded only when it is opened', function (): void {
    Invoice::factory()->for($this->owner->account)->create();

    $page = $this->actingAs($this->owner)
        ->get(route('app.billing.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->missing('payments'))
        ->viewData('page');

    expect(data_get($page, 'deferredProps'))->toBeNull();
});

test('opening an invoice goes to its page on Stripe', function (): void {
    $invoice = Invoice::factory()->for($this->owner->account)->create(['stripe_id' => 'in_download']);
    fakeStripeHostedInvoice('https://invoice.stripe.com/i/in_download');

    $this->actingAs($this->owner)
        ->get(route('app.billing.invoices.show', $invoice))
        ->assertRedirect('https://invoice.stripe.com/i/in_download');
});

test('an invoice Stripe has no page for is not found', function (): void {
    $invoice = Invoice::factory()->for($this->owner->account)->create();
    fakeStripeHostedInvoice(null);

    $this->actingAs($this->owner)
        ->get(route('app.billing.invoices.show', $invoice))
        ->assertNotFound();
});

test('an invoice Stripe no longer has is not found', function (): void {
    $invoice = Invoice::factory()->for($this->owner->account)->create();
    fakeStripeHostedInvoice(null, Response::HTTP_NOT_FOUND);

    $this->actingAs($this->owner)
        ->get(route('app.billing.invoices.show', $invoice))
        ->assertNotFound();
});

test('an invoice Stripe cannot give now sends the owner back to the payments with an error', function (): void {
    $invoice = Invoice::factory()->for($this->owner->account)->create();
    fakeStripeHostedInvoice(null, Response::HTTP_INTERNAL_SERVER_ERROR);

    $this->actingAs($this->owner)
        ->get(route('app.billing.invoices.show', $invoice))
        ->assertRedirect(route('app.billing.index', ['tab' => 'payments']))
        ->assertSessionHas('flash.error', __('billing.payments.invoice_unavailable'));
});

test('another account\'s invoice is not found', function (): void {
    $invoice = Invoice::factory()->create();
    fakeStripeHostedInvoice('https://invoice.stripe.com/i/in_other');

    $this->actingAs($this->owner)
        ->get(route('app.billing.invoices.show', $invoice))
        ->assertNotFound();
});

test('only the account owner opens an invoice', function (): void {
    $invoice = Invoice::factory()->for($this->owner->account)->create();
    $admin = workspaceMember($this->owner->currentWorkspace, 'admin');

    $this->actingAs($admin)
        ->get(route('app.billing.invoices.show', $invoice))
        ->assertForbidden();
});

function fakeStripeHostedInvoice(?string $url, int $status = Response::HTTP_OK): void
{
    config(['cashier.secret' => 'sk_test_fake']);

    ApiRequestor::setHttpClient(new class($url, $status) implements ClientInterface
    {
        public function __construct(private ?string $url, private int $status) {}

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
        {
            return [json_encode($this->body()), $this->status, []];
        }

        /**
         * @return array<string, mixed>
         */
        private function body(): array
        {
            if ($this->status === Response::HTTP_NOT_FOUND) {
                return ['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'invoice', 'message' => 'No such invoice']];
            }

            if ($this->status !== Response::HTTP_OK) {
                return ['error' => ['type' => 'api_error', 'message' => 'Stripe is down']];
            }

            return ['id' => 'in_download', 'object' => 'invoice', 'hosted_invoice_url' => $this->url];
        }
    });
}
