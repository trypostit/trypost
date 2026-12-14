<?php

declare(strict_types=1);

use App\Enums\Wallet\TransactionType;
use App\Models\Wallet;
use App\Models\WalletTransaction;

beforeEach(fn () => config()->set('trypost.wallet.enabled', true));

test('two adjustments in a row each reach the ledger', function () {
    $owner = workspaceOwner();
    $wallet = Wallet::factory()->create(['account_id' => $owner->account_id]);
    $this->actingAs(admin());

    $page = visit(route('admin.users.show', ['user' => $owner, 'tab' => 'billing']));

    waitFor($page, '@admin-user-wallet-adjust');
    $page->click('@admin-user-wallet-adjust');
    waitForOpen($page, '@admin-wallet-adjustment-dialog');
    $page->fill('@admin-wallet-adjustment-amount', '5.00');
    $page->fill('@admin-wallet-adjustment-reason', 'Goodwill after the outage');
    $page->click('@admin-wallet-adjustment-submit');
    waitForGone($page, '@admin-wallet-adjustment-dialog');

    $page->click('@admin-user-wallet-adjust');
    waitForOpen($page, '@admin-wallet-adjustment-dialog');
    $page->click('@admin-wallet-adjustment-debit');
    $page->fill('@admin-wallet-adjustment-amount', '2.00');
    $page->fill('@admin-wallet-adjustment-reason', 'Part of the goodwill was a mistake');
    $page->click('@admin-wallet-adjustment-submit');
    waitForGone($page, '@admin-wallet-adjustment-dialog');

    $adjustments = WalletTransaction::query()->where('wallet_id', $wallet->id)->where('type', TransactionType::Adjustment)->oldest()->orderBy('id')->get();

    expect($adjustments->pluck('amount_micros')->all())->toBe([5_000_000, -2_000_000])
        ->and($adjustments->pluck('idempotency_key')->unique())->toHaveCount(2)
        ->and($wallet->fresh()->balance_micros)->toBe(3_000_000);
    $page->assertNoJavaScriptErrors();
});

test('the amount takes dollars and cents with the money mask and sends them as a decimal', function () {
    $owner = workspaceOwner();
    $wallet = Wallet::factory()->create(['account_id' => $owner->account_id]);
    $this->actingAs(admin());

    $page = visit(route('admin.users.show', ['user' => $owner, 'tab' => 'billing']));

    waitFor($page, '@admin-user-wallet-adjust');
    $page->click('@admin-user-wallet-adjust');
    waitForOpen($page, '@admin-wallet-adjustment-dialog');
    $page->type('@admin-wallet-adjustment-amount', '1234.5');
    waitForState($page, '@admin-wallet-adjustment-amount', "element.value === '1,234.5'");
    $page->fill('@admin-wallet-adjustment-reason', 'Credit for the migration');
    $page->click('@admin-wallet-adjustment-submit');
    waitForGone($page, '@admin-wallet-adjustment-dialog');

    expect($wallet->fresh()->balance_micros)->toBe(1_234_500_000);
    $page->assertNoJavaScriptErrors();
});

test('an adjustment the server refuses keeps the dialog open with its errors', function () {
    $owner = workspaceOwner();
    $wallet = Wallet::factory()->create(['account_id' => $owner->account_id]);
    $this->actingAs(admin());

    $page = visit(route('admin.users.show', ['user' => $owner, 'tab' => 'billing']));

    waitFor($page, '@admin-user-wallet-adjust');
    $page->click('@admin-user-wallet-adjust');
    waitForOpen($page, '@admin-wallet-adjustment-dialog');
    $page->fill('@admin-wallet-adjustment-amount', '0');
    $page->click('@admin-wallet-adjustment-submit');
    waitForText($page, '@admin-wallet-adjustment-dialog', 'The amount field must be greater than 0.');

    $page->assertVisible('@admin-wallet-adjustment-reason')->assertNoJavaScriptErrors();
    expect(WalletTransaction::query()->where('wallet_id', $wallet->id)->exists())->toBeFalse();
});

test('an adjustment shows the new balance and its ledger line without a reload', function () {
    $owner = workspaceOwner();
    Wallet::factory()->create(['account_id' => $owner->account_id]);
    $this->actingAs(admin());

    $page = visit(route('admin.users.show', ['user' => $owner, 'tab' => 'billing']));

    waitFor($page, '@admin-user-wallet-adjust');
    $page->assertSeeIn('@admin-user-wallet', '$0.00');
    $page->click('@admin-user-wallet-adjust');
    waitForOpen($page, '@admin-wallet-adjustment-dialog');
    $page->fill('@admin-wallet-adjustment-amount', '7.50');
    $page->fill('@admin-wallet-adjustment-reason', 'Goodwill after the outage');
    $page->click('@admin-wallet-adjustment-submit');
    waitForGone($page, '@admin-wallet-adjustment-dialog');
    waitForText($page, '@admin-user-wallet', '$7.50');
    waitForText($page, '@admin-user-wallet-transactions', 'Goodwill after the outage');

    $page->assertNoJavaScriptErrors();
});

test('a balance that is not the sum of its ledger is flagged on the profile', function () {
    $owner = workspaceOwner();
    $wallet = Wallet::factory()->create(['account_id' => $owner->account_id]);
    $wallet->forceFill(['balance_micros' => 4_000_000])->saveQuietly();
    $this->actingAs(admin());

    $page = visit(route('admin.users.show', ['user' => $owner, 'tab' => 'billing']));

    waitFor($page, '@admin-user-wallet-mismatch');
    $page->assertSeeIn('@admin-user-wallet-mismatch', '$4.00')->assertNoJavaScriptErrors();
});
