<?php

declare(strict_types=1);

use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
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
        'operation' => Operation::XPostCreateWithLink,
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
        'type' => TransactionType::Adjustment,
        'operation' => null,
        'unit_price_micros' => null,
        'amount_micros' => -10_000_000,
        'meta' => [WalletTransaction::REFUNDED_PAYMENT_INTENT => 'pi_refunded'],
        'created_at' => now()->subMinutes(3),
    ]);
    WalletTransaction::factory()->create([
        'wallet_id' => $this->wallet->id,
        'type' => TransactionType::Adjustment,
        'operation' => null,
        'unit_price_micros' => null,
        'amount_micros' => 10_000_000,
        'meta' => [WalletTransaction::REFUNDED_PAYMENT_INTENT => 'pi_refunded'],
        'created_at' => now()->subMinutes(2),
    ]);
    WalletTransaction::factory()->create([
        'wallet_id' => $this->wallet->id,
        'type' => TransactionType::Adjustment,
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

    expect($rows[0])->toContain('Chargeback')->toContain('-$10.00')
        ->and($rows[1])->toContain('Refund canceled')->toContain('+$10.00')
        ->and($rows[2])->toContain('Card refund')->toContain('-$10.00');
    $page->assertDontSee('Adjustment')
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
