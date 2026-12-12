<?php

declare(strict_types=1);

use App\Enums\Wallet\TransactionType;
use App\Models\Wallet;
use App\Models\WalletTransaction;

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
