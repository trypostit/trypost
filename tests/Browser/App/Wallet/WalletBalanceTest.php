<?php

declare(strict_types=1);

use App\Enums\Wallet\WalletOperation;
use App\Enums\Wallet\WalletTransactionType;
use App\Models\Invoice;
use App\Models\Post;
use App\Models\Wallet;
use App\Models\WalletTransaction;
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

test('the balance tab shows the balance and the ledger, each charge linking to its post', function () {
    $post = Post::factory()->create(['workspace_id' => $this->owner->current_workspace_id]);
    WalletTransaction::factory()->create([
        'wallet_id' => $this->wallet->id,
        'operation' => WalletOperation::XPostCreateWithUrl,
        'amount_micros' => -200_000,
        'balance_after_micros' => 9_800_000,
        'chargeable_type' => 'post',
        'chargeable_id' => $post->id,
    ]);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index'));
    waitFor($page, '@billing-tab-balance');

    $page->click('@billing-tab-balance');
    waitFor($page, '@wallet-ledger-row');
    waitForCondition($page, "new URLSearchParams(location.search).get('tab') === 'balance'");

    $page->assertSeeIn('@wallet-balance', '$9.80')
        ->assertSeeIn('@wallet-ledger-row', 'Post with link')
        ->assertSeeIn('@wallet-ledger-row', '-$0.20')
        ->assertAttributeContains('@wallet-ledger-post-link', 'href', route('app.posts.edit', $post, absolute: false))
        ->assertNoJavaScriptErrors();
});

test('the ledger names card refunds, undone refunds and chargebacks', function () {
    WalletTransaction::factory()->create([
        'wallet_id' => $this->wallet->id,
        'type' => WalletTransactionType::Adjustment,
        'operation' => null,
        'unit_price_micros' => null,
        'amount_micros' => -10_000_000,
        'meta' => [WalletTransaction::REFUNDED_PAYMENT_INTENT => 'pi_refunded'],
        'created_at' => now()->subMinutes(3),
    ]);
    WalletTransaction::factory()->create([
        'wallet_id' => $this->wallet->id,
        'type' => WalletTransactionType::Adjustment,
        'operation' => null,
        'unit_price_micros' => null,
        'amount_micros' => 10_000_000,
        'meta' => [WalletTransaction::REFUNDED_PAYMENT_INTENT => 'pi_refunded'],
        'created_at' => now()->subMinutes(2),
    ]);
    WalletTransaction::factory()->create([
        'wallet_id' => $this->wallet->id,
        'type' => WalletTransactionType::Adjustment,
        'operation' => null,
        'unit_price_micros' => null,
        'amount_micros' => -10_000_000,
        'meta' => [WalletTransaction::DISPUTED_PAYMENT_INTENT => 'pi_disputed'],
        'created_at' => now()->subMinute(),
    ]);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitForCount($page, '@wallet-ledger-row', 3);

    $rows = elementsMap($page, '@wallet-ledger-row', 'element.innerText');

    expect($rows[0])->toContain('Chargeback')
        ->and($rows[1])->toContain('Refund canceled')
        ->and($rows[2])->toContain('Card refund');
    $page->assertDontSee('Adjustment')
        ->assertNoJavaScriptErrors();
});

test('add funds opens a dialog with the preset amounts, Cancel first', function () {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-add-funds');

    $page->click('@wallet-add-funds');
    waitForOpen($page, '@wallet-add-funds-dialog');

    $page->click('@wallet-preset-25');
    waitForState($page, '@wallet-preset-25', "element.getAttribute('aria-pressed') === 'true'");

    $order = elementsMap($page, '@wallet-add-funds-dialog [data-testid^="wallet-add-funds-"]', 'element.dataset.testid');

    expect(array_values(array_filter($order, fn (string $id): bool => in_array($id, ['wallet-add-funds-cancel', 'wallet-add-funds-submit'], true))))
        ->toBe(['wallet-add-funds-cancel', 'wallet-add-funds-submit']);

    $page->assertSeeIn('@wallet-add-funds-submit', '$25.00')
        ->assertNoJavaScriptErrors();
});

test('an account billed in reais sees in the add funds dialog the reais it will pay for the dollars it picks', function () {
    Invoice::factory()->inBrl(9900, 0.19)->create(['account_id' => $this->owner->account_id]);
    fakeStripeFxQuote();
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-add-funds');

    $page->click('@wallet-add-funds');
    waitForOpen($page, '@wallet-add-funds-dialog');
    waitForText($page, '@wallet-add-funds-charge', 'R$54.33');

    $page->click('@wallet-preset-25');
    waitForText($page, '@wallet-add-funds-charge', 'R$135.81');

    $page->fill('@wallet-add-funds-amount', '100');
    waitForText($page, '@wallet-add-funds-charge', 'R$543.21');

    $page->assertSeeIn('@wallet-add-funds-charge', "You'll pay")
        ->assertNoJavaScriptErrors();
});

test('an account billed in dollars sees no other currency in the add funds dialog', function () {
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-add-funds');

    $page->click('@wallet-add-funds');
    waitForOpen($page, '@wallet-add-funds-dialog');
    waitForState($page, '@wallet-add-funds-dialog', "element.dataset.quoteLoaded === 'true'");

    $page->assertMissing('@wallet-add-funds-charge')
        ->assertMissing('@wallet-add-funds-charge-unavailable')
        ->assertSeeIn('@wallet-add-funds-submit', '$10.00')
        ->assertNoJavaScriptErrors();
});

test('an account billed in reais is told once in the add funds dialog when there is no rate, and cannot add funds', function () {
    Invoice::factory()->inBrl(9900, 0.19)->create(['account_id' => $this->owner->account_id]);
    fakeStripeFxQuote(null);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-add-funds');

    $page->click('@wallet-add-funds');
    waitForOpen($page, '@wallet-add-funds-dialog');
    waitForText($page, '@wallet-add-funds-charge-unavailable', "Couldn't get the exchange rate to charge in reais. Try again.");
    waitForState($page, '@wallet-add-funds-submit', 'element.disabled');

    $page->assertMissing('@wallet-add-funds-charge')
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

test('the ledger loads older entries as it scrolls', function () {
    config()->set('app.pagination.default', 10);
    WalletTransaction::factory()->count(12)->sequence(fn ($sequence) => ['created_at' => now()->subMinutes($sequence->index)])->create(['wallet_id' => $this->wallet->id]);
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitForCount($page, '@wallet-ledger-row', 10);

    elementsMap($page, '@wallet-ledger-row:last-child', 'element.scrollIntoView()');
    waitForCount($page, '@wallet-ledger-row', 12);

    $page->assertNoJavaScriptErrors();
});

test('an owner on the trial without a card is asked to subscribe instead of adding funds', function () {
    withoutStripeSubscription($this->owner->account, 'generic_trial');
    $this->actingAs($this->owner->fresh());

    $page = visit(route('app.billing.index', ['tab' => 'balance']));
    waitFor($page, '@wallet-subscribe');

    $page->assertSeeIn('@wallet-subscription-required', "You don't have an active subscription yet. To add funds for your posts on X, subscribe to your plan.")
        ->assertSeeIn('@wallet-subscribe', 'Subscribe now')
        ->assertMissing('@wallet-add-funds')
        ->assertMissing('@wallet-auto-top-up-enabled')
        ->assertNoJavaScriptErrors();
});
