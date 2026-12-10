<?php

declare(strict_types=1);

use App\Enums\Billing\Currency;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Uri;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Symfony\Component\HttpFoundation\Response;

function fakeQuoteStripeCustomer(?string $currency): object
{
    config(['cashier.secret' => 'sk_test_fake']);

    $client = new class($currency) implements ClientInterface
    {
        /** @var list<string> */
        public array $paths = [];

        public function __construct(public ?string $currency) {}

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
        {
            $this->paths[] = Uri::of($absUrl)->path();

            return [json_encode(['id' => 'cus_quote', 'object' => 'customer', 'currency' => $this->currency]), Response::HTTP_OK, []];
        }
    };

    ApiRequestor::setHttpClient($client);

    return $client;
}

afterEach(fn () => ApiRequestor::setHttpClient(null));

beforeEach(function (): void {
    config()->set('trypost.self_hosted', false);

    $this->owner = workspaceOwner();
    subscribeAccount($this->owner->account);
});

test('an account billed in reais gets the rate its top-up is charged at', function () {
    Invoice::factory()->inBrl(9900, 0.19)->create(['account_id' => $this->owner->account_id]);
    fakeStripeFxQuote();

    $this->actingAs($this->owner)
        ->getJson(route('app.billing.wallet.top-up.quote.show'))
        ->assertOk()
        ->assertExactJson(['currency' => 'brl', 'rate' => 5.4321]);
});

test('an account billed in dollars gets no rate and Stripe is not asked for one', function () {
    Invoice::factory()->create(['account_id' => $this->owner->account_id, 'currency' => Currency::Usd]);
    fakeStripeFxQuote();

    $this->actingAs($this->owner)
        ->getJson(route('app.billing.wallet.top-up.quote.show'))
        ->assertExactJson(['currency' => 'usd', 'rate' => null]);

    expect(stripeFxQuoteRequests())->toBeEmpty();
});

test('an account billed in reais without a rate from Stripe gets reais and no rate', function () {
    Invoice::factory()->inBrl(9900, 0.19)->create(['account_id' => $this->owner->account_id]);
    fakeStripeFxQuote(null);

    $this->actingAs($this->owner)
        ->getJson(route('app.billing.wallet.top-up.quote.show'))
        ->assertOk()
        ->assertExactJson(['currency' => 'brl', 'rate' => null]);
});

test('the Stripe customer\'s currency is read once and kept for the account', function () {
    $this->owner->account->forceFill(['stripe_id' => 'cus_quote'])->save();
    $stripe = fakeQuoteStripeCustomer('brl');
    fakeStripeFxQuote();

    $this->actingAs($this->owner)->getJson(route('app.billing.wallet.top-up.quote.show'))->assertJsonPath('currency', 'brl');
    $this->actingAs($this->owner)->getJson(route('app.billing.wallet.top-up.quote.show'))->assertJsonPath('currency', 'brl');

    expect($stripe->paths)->toBe(['v1/customers/cus_quote']);
});

test('a Stripe customer that cannot be read leaves the top-up in dollars', function () {
    $this->owner->account->forceFill(['stripe_id' => 'cus_quote'])->save();
    config(['cashier.secret' => 'sk_test_fake']);
    ApiRequestor::setHttpClient(new class implements ClientInterface
    {
        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
        {
            return [json_encode(['error' => ['type' => 'api_error', 'message' => 'Stripe is down']]), Response::HTTP_INTERNAL_SERVER_ERROR, []];
        }
    });

    $this->actingAs($this->owner)
        ->getJson(route('app.billing.wallet.top-up.quote.show'))
        ->assertOk()
        ->assertExactJson(['currency' => 'usd', 'rate' => null]);
});

test('only the account owner gets the quote', function () {
    $member = User::factory()->create(['account_id' => $this->owner->account_id]);
    $member->update(['current_workspace_id' => $this->owner->current_workspace_id]);
    $this->owner->currentWorkspace->members()->attach($member->id, membershipPivot('admin'));

    $this->actingAs($member)
        ->getJson(route('app.billing.wallet.top-up.quote.show'))
        ->assertForbidden();
});

test('a self-hosted install has no quote', function () {
    config()->set('trypost.self_hosted', true);

    $this->actingAs($this->owner)
        ->getJson(route('app.billing.wallet.top-up.quote.show'))
        ->assertNotFound();
});

test('an account on the trial without a card gets no quote', function () {
    Invoice::factory()->inBrl(9900, 0.19)->create(['account_id' => $this->owner->account_id]);
    withoutStripeSubscription($this->owner->account, 'generic_trial');
    fakeStripeFxQuote();

    $this->actingAs($this->owner)
        ->getJson(route('app.billing.wallet.top-up.quote.show'))
        ->assertForbidden();

    expect(stripeFxQuoteRequests())->toBeEmpty();
});
