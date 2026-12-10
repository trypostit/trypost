<?php

declare(strict_types=1);

use App\Enums\Wallet\WalletTransactionType;
use App\Models\Wallet;
use App\Models\WalletTransaction;

test('two adjustments in a row each reach the ledger', function () {
    $owner = workspaceOwner();
    $wallet = Wallet::factory()->create(['account_id' => $owner->account_id]);
    $this->actingAs(admin());

    $page = visit(route('admin.users.show', ['user' => $owner, 'tab' => 'billing']));

    waitFor($page, '@admin-user-wallet-adjust');
    $page->click('@admin-user-wallet-adjust');
    waitForOpen($page, '@wallet-adjustment-dialog');
    $page->fill('@wallet-adjustment-amount', '5.00');
    $page->fill('@wallet-adjustment-reason', 'Goodwill after the outage');
    $page->click('@wallet-adjustment-submit');
    waitForGone($page, '@wallet-adjustment-dialog');

    $page->click('@admin-user-wallet-adjust');
    waitForOpen($page, '@wallet-adjustment-dialog');
    $page->click('@wallet-adjustment-debit');
    $page->fill('@wallet-adjustment-amount', '2.00');
    $page->fill('@wallet-adjustment-reason', 'Part of the goodwill was a mistake');
    $page->click('@wallet-adjustment-submit');
    waitForGone($page, '@wallet-adjustment-dialog');

    $adjustments = WalletTransaction::query()->where('wallet_id', $wallet->id)->where('type', WalletTransactionType::Adjustment)->oldest()->orderBy('id')->get();

    expect($adjustments->pluck('amount_micros')->all())->toBe([5_000_000, -2_000_000])
        ->and($adjustments->pluck('idempotency_key')->unique())->toHaveCount(2)
        ->and($wallet->fresh()->balance_micros)->toBe(3_000_000);
    $page->assertNoJavaScriptErrors();
});
