<?php

declare(strict_types=1);

use App\Models\Wallet;
use Stripe\ApiRequestor;

beforeEach(function (): void {
    config()->set('trypost.self_hosted', false);

    $this->owner = workspaceOwner();
    fakeStripeBilling($this->owner->account);
    connectAiTo($this->owner);
    $this->wallet = Wallet::factory()->withBalance(9_800_000)->withSavedCard()->create(['account_id' => $this->owner->account_id]);
});

afterEach(function (): void {
    ApiRequestor::setHttpClient(null);
});

test('the balance tab shows the balance without the activity of the account', function () {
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

test('add funds opens a dialog with the preset amounts, Cancel first', function () {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-top-up');

    $page->click('@wallet-top-up');
    waitForOpen($page, '@wallet-top-up-dialog');

    $page->click('@wallet-preset-25');
    waitForState($page, '@wallet-preset-25', "element.getAttribute('aria-pressed') === 'true'");

    $order = elementsMap($page, '@wallet-top-up-dialog [data-testid^="wallet-top-up-"]', 'element.dataset.testid');

    expect(array_values(array_filter($order, fn (string $id): bool => in_array($id, ['wallet-top-up-cancel', 'wallet-top-up-submit'], true))))
        ->toBe(['wallet-top-up-cancel', 'wallet-top-up-submit']);

    $page->assertSeeIn('@wallet-top-up-submit', '$25.00')
        ->assertNoJavaScriptErrors();
});

test('the owner saves auto top-up and sees the rule', function () {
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

test('a failed auto top-up shows that auto top-up is off and how to turn it back on', function () {
    $this->wallet->update(['auto_top_up_failed_at' => now()->subHour()]);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-auto-top-up-failed');

    $page->assertSeeIn('@wallet-auto-top-up-failed', 'didn\'t go through')
        ->assertNoJavaScriptErrors();
});

test('an owner on the trial without a card is asked to subscribe instead of adding funds', function () {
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
