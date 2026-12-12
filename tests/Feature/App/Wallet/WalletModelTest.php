<?php

declare(strict_types=1);

use App\Enums\Wallet\TransactionType;
use App\Models\Account;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;

function transactionFor(Wallet $wallet, array $attributes = []): WalletTransaction
{
    return WalletTransaction::factory()->create(['wallet_id' => $wallet->id, ...$attributes]);
}

test('creating an account creates its empty wallet', function () {
    $account = Account::factory()->create();

    $wallets = Wallet::query()->where('account_id', $account->id)->get();

    expect($wallets)->toHaveCount(1)
        ->and($wallets->first()->balance_micros)->toBe(0)
        ->and($wallets->first()->auto_top_up_enabled)->toBeFalse();
});

test('the wallet factory configures the account wallet instead of adding another', function () {
    $account = Account::factory()->create();
    $existingId = $account->wallet->id;

    $wallet = Wallet::factory()->withBalance(5_000_000)->create(['account_id' => $account->id]);

    expect($wallet->id)->toBe($existingId)
        ->and($wallet->fresh()->balance_micros)->toBe(5_000_000)
        ->and(Wallet::query()->where('account_id', $account->id)->count())->toBe(1);
});

test('a ledger row cannot change its amount', function () {
    $transaction = transactionFor(Wallet::factory()->create());

    $transaction->amount_micros = 1;
    $transaction->save();
})->throws(LogicException::class);

test('settled_at can be set once and not again', function () {
    $transaction = transactionFor(Wallet::factory()->create(), ['settled_at' => null]);

    $transaction->update(['settled_at' => now(), 'meta' => ['segment' => 0, 'x_post_id' => '123']]);

    expect($transaction->fresh()->settled_at)->not->toBeNull();

    $transaction->update(['settled_at' => now()->addMinute()]);
})->throws(LogicException::class);

test('settling cannot change anything else in meta', function () {
    $transaction = transactionFor(Wallet::factory()->create(), ['settled_at' => null, 'meta' => ['segment' => 0]]);

    $transaction->update(['settled_at' => now(), 'meta' => ['segment' => 1]]);
})->throws(LogicException::class);

test('an unsettled charge may be stamped unconfirmed or confirmed missing, and keeps the stamps when it settles', function () {
    $transaction = transactionFor(Wallet::factory()->create(), ['meta' => ['segment' => 0]]);

    $transaction->update(['meta' => ['segment' => 0, 'unconfirmed' => true]]);
    $transaction->update(['meta' => ['segment' => 0, 'unconfirmed' => true, 'confirmed_missing' => true]]);
    $transaction->update(['settled_at' => now(), 'meta' => ['segment' => 0, 'unconfirmed' => true, 'confirmed_missing' => true, 'x_post_id' => '1']]);

    expect($transaction->fresh()->meta)->toEqual(['segment' => 0, 'unconfirmed' => true, 'confirmed_missing' => true, 'x_post_id' => '1']);
});

test('a stamp cannot change the rest of the meta', function () {
    $transaction = transactionFor(Wallet::factory()->create(), ['meta' => ['segment' => 0]]);

    $transaction->update(['meta' => ['segment' => 1, 'unconfirmed' => true]]);
})->throws(LogicException::class);

test('a stamp cannot be removed', function () {
    $transaction = transactionFor(Wallet::factory()->create(), ['meta' => ['segment' => 0, 'unconfirmed' => true]]);

    $transaction->update(['meta' => ['segment' => 0]]);
})->throws(LogicException::class);

test('a settled charge cannot be stamped', function () {
    $transaction = transactionFor(Wallet::factory()->create(), ['meta' => ['segment' => 0], 'settled_at' => now()]);

    $transaction->update(['meta' => ['segment' => 0, 'confirmed_missing' => true]]);
})->throws(LogicException::class);

test('meta cannot gain a key other than a stamp without settling', function () {
    $transaction = transactionFor(Wallet::factory()->create(), ['meta' => ['segment' => 0]]);

    $transaction->update(['meta' => ['segment' => 0, 'x_post_id' => '1']]);
})->throws(LogicException::class);

test('a ledger row cannot be deleted', function () {
    transactionFor(Wallet::factory()->create())->delete();
})->throws(LogicException::class);

test('deleting the account removes its wallet and transactions', function () {
    $account = Account::factory()->create();
    $wallet = Wallet::factory()->create(['account_id' => $account->id]);
    $transaction = transactionFor($wallet);

    $account->delete();

    $this->assertDatabaseMissing('wallets', ['id' => $wallet->id]);
    $this->assertDatabaseMissing('wallet_transactions', ['id' => $transaction->id]);
});

test('deleting the actor keeps the row with a null actor', function () {
    $admin = User::factory()->create();
    $transaction = transactionFor(Wallet::factory()->create(), [
        'type' => TransactionType::Adjustment,
        'actor_id' => $admin->id,
    ]);

    $admin->delete();

    expect($transaction->fresh()->actor_id)->toBeNull();
});

test('refundedMicros sums the refunds of a charge', function () {
    $wallet = Wallet::factory()->create();
    $charge = transactionFor($wallet, ['amount_micros' => -15_000]);
    transactionFor($wallet, ['type' => TransactionType::Refund, 'refunded_transaction_id' => $charge->id, 'amount_micros' => 5_000]);
    transactionFor($wallet, ['type' => TransactionType::Refund, 'refunded_transaction_id' => $charge->id, 'amount_micros' => 3_000]);

    expect($charge->refundedMicros())->toBe(8_000);
});

test('the wallet factory states set the balance, the auto top-up and the saved card', function () {
    $wallet = Wallet::factory()->withBalance(5_000_000)->autoTopUp(5_000_000, 10_000_000, 50_000_000)->withSavedCard()->create();

    expect($wallet->balance_micros)->toBe(5_000_000)
        ->and($wallet->auto_top_up_enabled)->toBeTrue()
        ->and($wallet->auto_top_up_monthly_limit_micros)->toBe(50_000_000)
        ->and($wallet->auto_top_up_payment_method_id)->toBe('pm_card_visa');
});
