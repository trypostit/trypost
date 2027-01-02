<?php

declare(strict_types=1);

use App\Actions\Billing\StartSubscriptionCheckout;
use App\Enums\Plan\Slug;
use App\Models\Plan;
use App\Models\Wallet;
use Stripe\ApiRequestor;

beforeEach(function (): void {
    $this->owner = workspaceOwner();
    fakeStripeBilling($this->owner->account);
    connectAiTo($this->owner);
    $this->wallet = Wallet::factory()->withBalance(9_800_000)->withSavedCard()->create(['account_id' => $this->owner->account_id]);
});

afterEach(function (): void {
    ApiRequestor::setHttpClient(null);
});

test('the balance tab shows the balance and not the payments list', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index'));
    waitFor($page, '@billing-tab-balance');

    $page->click('@billing-tab-balance');
    waitFor($page, '@wallet-balance');
    waitForCondition($page, "new URLSearchParams(location.search).get('tab') === 'balance'");

    $page->assertSeeIn('@wallet-balance', '$9.80')
        ->assertMissing('@billing-payments')
        ->assertNoJavaScriptErrors();
});

test('coming back from a top-up checkout shows the balance once the payment is credited', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance', 'topped_up' => 1]));
    waitForText($page, '@wallet-balance', '$9.80');

    setSignedInWalletBalance(34_800_000);

    waitForText($page, '@wallet-balance', '$34.80');

    $page->assertNoJavaScriptErrors();
});

test('the balance tab reached any other way is not read again', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitForText($page, '@wallet-balance', '$9.80');

    setSignedInWalletBalance(34_800_000);
    letPageRun($page, 4000);

    $page->assertSeeIn('@wallet-balance', '$9.80')
        ->assertNoJavaScriptErrors();
});

test('add funds opens a dialog with the preset amounts, Cancel first', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-top-up');

    $page->click('@wallet-top-up');
    waitForOpen($page, '@wallet-top-up-dialog');

    $page->click('@wallet-preset-25');
    waitForState($page, '@wallet-preset-25', "element.getAttribute('aria-pressed') === 'true'");

    $order = elementsMap($page, '@wallet-top-up-dialog [data-testid^="wallet-top-up-"]', 'element.dataset.testid');

    expect(collect($order)->intersect(['wallet-top-up-cancel', 'wallet-top-up-submit'])->values()->all())
        ->toBe(['wallet-top-up-cancel', 'wallet-top-up-submit']);

    $page->assertSeeIn('@wallet-top-up-submit', '$25.00')
        ->assertNoJavaScriptErrors();
});

test('the owner saves auto top-up and sees the rule', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-auto-top-up-enabled');

    $page->click('@wallet-auto-top-up-enabled');
    waitFor($page, '@wallet-auto-top-up-threshold');

    $page->fill('@wallet-auto-top-up-threshold', '5')
        ->fill('@wallet-auto-top-up-amount', '25')
        ->click('@wallet-auto-top-up-save');
    waitForText($page, '@wallet-auto-top-up-rule', 'below $5.00');

    $page->assertSeeIn('@wallet-auto-top-up-rule', '$25.00')
        ->assertNoJavaScriptErrors();

    expect($this->wallet->fresh())
        ->auto_top_up_enabled->toBeTrue()
        ->auto_top_up_threshold_micros->toBe(5_000_000)
        ->auto_top_up_amount_micros->toBe(25_000_000);
});

test('a failed auto top-up shows that auto top-up is off and how to turn it back on', function (): void {
    $this->wallet->update(['auto_top_up_failed_at' => now()->subHour()]);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-auto-top-up-failed');

    $page->assertSeeIn('@wallet-auto-top-up-failed', 'didn\'t go through')
        ->assertAttribute('@wallet-auto-top-up-enabled', 'aria-checked', 'false')
        ->assertMissing('@wallet-auto-top-up-threshold')
        ->assertNoJavaScriptErrors();
});

test('an owner on the trial without a card is asked to subscribe instead of adding funds', function (): void {
    putOnGenericTrial($this->owner->account);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-subscribe');

    $page->assertSeeIn('@wallet-subscription-required', "You don't have a plan yet. To add funds, subscribe first.")
        ->assertSeeIn('@wallet-subscribe', 'Subscribe now')
        ->assertMissing('@wallet-top-up')
        ->assertMissing('@wallet-auto-top-up-enabled')
        ->assertNoJavaScriptErrors();
});

test('a custom amount shows on the button as dollars, without cents', function (string $typed, string $label): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-top-up');
    $page->click('@wallet-top-up');
    waitForOpen($page, '@wallet-top-up-dialog');

    $page->clear('@wallet-top-up-amount')->type('@wallet-top-up-amount', $typed);
    waitForText($page, '@wallet-top-up-submit', $label);

    $page->assertNoJavaScriptErrors();
})->with([
    'thousands' => ['1234', '$1,234.00'],
    'cents dropped' => ['5.50', '$5.00'],
]);

test('a cleared amount turns the add funds button off', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-top-up');
    $page->click('@wallet-top-up');
    waitForOpen($page, '@wallet-top-up-dialog');

    $page->clear('@wallet-top-up-amount');
    waitForState($page, '@wallet-top-up-submit', 'element.disabled');

    $page->assertNoJavaScriptErrors();
});

test('an amount the server refuses shows its error in the dialog, which stays open', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-top-up');
    $page->click('@wallet-top-up');
    waitForOpen($page, '@wallet-top-up-dialog');

    $page->clear('@wallet-top-up-amount')
        ->type('@wallet-top-up-amount', '1')
        ->click('@wallet-top-up-submit');
    waitForText($page, '@wallet-top-up-dialog', 'Choose an amount from $10.00 to $1,000.00.');

    $page->assertVisible('@wallet-top-up-submit')->assertNoJavaScriptErrors();
});

test('the dialog opens again on the first preset, whatever was typed before', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-top-up');
    $page->click('@wallet-top-up');
    waitForOpen($page, '@wallet-top-up-dialog');
    $page->clear('@wallet-top-up-amount')->type('@wallet-top-up-amount', '345');
    waitForText($page, '@wallet-top-up-submit', '$345.00');

    $page->click('@wallet-top-up-cancel');
    waitForGone($page, '@wallet-top-up-dialog');
    $page->click('@wallet-top-up');
    waitForOpen($page, '@wallet-top-up-dialog');
    waitForState($page, '@wallet-preset-10', "element.getAttribute('aria-pressed') === 'true'");

    $page->assertSeeIn('@wallet-top-up-submit', '$10.00')->assertNoJavaScriptErrors();
});

test('without a saved card auto top-up cannot be turned on, but can be turned off', function (bool $isEnabled): void {
    $this->wallet->update(['auto_top_up_payment_method_id' => null, 'auto_top_up_enabled' => $isEnabled, 'auto_top_up_threshold_micros' => 5_000_000, 'auto_top_up_amount_micros' => 25_000_000]);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-auto-top-up-needs-card');

    if ($isEnabled) {
        waitForState($page, '@wallet-auto-top-up-enabled', '!element.disabled');
        $page->click('@wallet-auto-top-up-enabled');
        waitForState($page, '@wallet-auto-top-up-enabled', "element.getAttribute('aria-checked') === 'false'");
    } else {
        waitForState($page, '@wallet-auto-top-up-enabled', 'element.disabled');
    }

    $page->assertNoJavaScriptErrors();
})->with([
    'off' => [false],
    'on' => [true],
]);

test('the balance card says auto top-up is off, or its rule with the monthly limit', function (): void {
    $this->actingAs($this->owner->fresh());

    $off = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($off, '@wallet-auto-top-up-rule');
    $off->assertSeeIn('@wallet-auto-top-up-rule', 'Auto top-up is off.')->assertNoJavaScriptErrors();

    $this->wallet->update(['auto_top_up_enabled' => true, 'auto_top_up_threshold_micros' => 5_000_000, 'auto_top_up_amount_micros' => 25_000_000, 'auto_top_up_monthly_limit_micros' => 100_000_000]);
    $this->actingAs($this->owner->fresh());

    $on = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($on, '@wallet-auto-top-up-rule');
    $on->assertSeeIn('@wallet-auto-top-up-rule', 'When your balance falls below $5.00, we add $25.00 from your card. Up to $100.00 a month.')
        ->assertNoJavaScriptErrors();
});

test('auto top-up saved without a threshold says what is missing', function (): void {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-auto-top-up-enabled');
    $page->click('@wallet-auto-top-up-enabled');
    waitFor($page, '@wallet-auto-top-up-threshold');

    $page->fill('@wallet-auto-top-up-amount', '25')
        ->click('@wallet-auto-top-up-save');
    waitForText($page, '@wallet-auto-top-up-form', 'Enter the balance to top up at.');

    expect($this->wallet->fresh()->auto_top_up_enabled)->toBeFalse();
    $page->assertNoJavaScriptErrors();
});

test('subscribe on the balance tab opens the Stripe Checkout of the plan', function (): void {
    putOnGenericTrial($this->owner->account);
    $channels = Plan::where('slug', Slug::Channels)->firstOrFail();
    $channels->update(['stripe_monthly_price_id' => 'price_channels_monthly']);
    $this->owner->account->update(['plan_id' => $channels->id]);
    $this->mock(StartSubscriptionCheckout::class)
        ->shouldReceive('redirect')
        ->once()
        ->andReturn(redirect()->route('app.billing.index', ['tab' => 'balance', 'checkout' => 'stripe']));
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-subscribe');

    $page->click('@wallet-subscribe');
    waitForCondition($page, "new URLSearchParams(location.search).get('checkout') === 'stripe'");

    $page->assertNoJavaScriptErrors();
});
