<?php

declare(strict_types=1);

use App\Enums\Wallet\TransactionType;
use App\Models\Account;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function chargeFor(Wallet $wallet, array $attributes = []): WalletTransaction
{
    return WalletTransaction::factory()->create(['wallet_id' => $wallet->id, ...$attributes]);
}

test('walletOrCreate returns the same wallet on every call', function () {
    $account = Account::factory()->create();

    $first = $account->walletOrCreate();
    $second = $account->fresh()->walletOrCreate();

    expect($second->id)->toBe($first->id)
        ->and($first->balance_micros)->toBe(0)
        ->and(Wallet::query()->where('account_id', $account->id)->count())->toBe(1);
});

test('walletOrCreate returns the wallet a concurrent first write created', function () {
    $account = Account::factory()->create();
    $competing = null;
    DB::listen(function (QueryExecuted $query) use ($account, &$competing): void {
        if (blank($competing) && Str::startsWith(Str::lower($query->sql), 'select') && Str::contains($query->sql, 'wallets')) {
            $competing = Wallet::query()->create(['account_id' => $account->id]);
        }
    });

    $wallet = $account->walletOrCreate();

    expect($wallet->id)->toBe($competing->id)
        ->and(Wallet::query()->where('account_id', $account->id)->count())->toBe(1);
});

test('a ledger row cannot change its amount', function () {
    $transaction = chargeFor(Wallet::factory()->create());

    $transaction->amount_micros = 1;
    $transaction->save();
})->throws(LogicException::class);

test('settled_at can be set once and not again', function () {
    $transaction = chargeFor(Wallet::factory()->create(), ['settled_at' => null]);

    $transaction->update(['settled_at' => now(), 'meta' => ['segment' => 0, 'x_post_id' => '123']]);

    expect($transaction->fresh()->settled_at)->not->toBeNull();

    $transaction->update(['settled_at' => now()->addMinute()]);
})->throws(LogicException::class);

test('settling cannot change anything else in meta', function () {
    $transaction = chargeFor(Wallet::factory()->create(), ['settled_at' => null, 'meta' => ['segment' => 0]]);

    $transaction->update(['settled_at' => now(), 'meta' => ['segment' => 1]]);
})->throws(LogicException::class);

test('an unsettled charge may be stamped unconfirmed or confirmed missing, and keeps the stamps when it settles', function () {
    $transaction = chargeFor(Wallet::factory()->create(), ['meta' => ['segment' => 0]]);

    $transaction->update(['meta' => ['segment' => 0, 'unconfirmed' => true]]);
    $transaction->update(['meta' => ['segment' => 0, 'unconfirmed' => true, 'confirmed_missing' => true]]);
    $transaction->update(['settled_at' => now(), 'meta' => ['segment' => 0, 'unconfirmed' => true, 'confirmed_missing' => true, 'x_post_id' => '1']]);

    expect($transaction->fresh()->meta)->toEqual(['segment' => 0, 'unconfirmed' => true, 'confirmed_missing' => true, 'x_post_id' => '1']);
});

test('a stamp cannot change the rest of the meta', function () {
    $transaction = chargeFor(Wallet::factory()->create(), ['meta' => ['segment' => 0]]);

    $transaction->update(['meta' => ['segment' => 1, 'unconfirmed' => true]]);
})->throws(LogicException::class);

test('a stamp cannot be removed', function () {
    $transaction = chargeFor(Wallet::factory()->create(), ['meta' => ['segment' => 0, 'unconfirmed' => true]]);

    $transaction->update(['meta' => ['segment' => 0]]);
})->throws(LogicException::class);

test('a settled charge cannot be stamped', function () {
    $transaction = chargeFor(Wallet::factory()->create(), ['meta' => ['segment' => 0], 'settled_at' => now()]);

    $transaction->update(['meta' => ['segment' => 0, 'confirmed_missing' => true]]);
})->throws(LogicException::class);

test('meta alone cannot gain any other key', function () {
    $transaction = chargeFor(Wallet::factory()->create(), ['meta' => ['segment' => 0]]);

    $transaction->update(['meta' => ['segment' => 0, 'x_post_id' => '1']]);
})->throws(LogicException::class);

test('a ledger row cannot be deleted', function () {
    chargeFor(Wallet::factory()->create())->delete();
})->throws(LogicException::class);

test('deleting the account removes its wallet and transactions', function () {
    $account = Account::factory()->create();
    $wallet = Wallet::factory()->create(['account_id' => $account->id]);
    $transaction = chargeFor($wallet);

    $account->delete();

    $this->assertDatabaseMissing('wallets', ['id' => $wallet->id]);
    $this->assertDatabaseMissing('wallet_transactions', ['id' => $transaction->id]);
});

test('deleting the actor keeps the row with a null actor', function () {
    $admin = User::factory()->create();
    $transaction = chargeFor(Wallet::factory()->create(), [
        'type' => TransactionType::Adjustment,
        'actor_id' => $admin->id,
    ]);

    $admin->delete();

    expect($transaction->fresh()->actor_id)->toBeNull();
});

test('refundedMicros sums the refunds of a charge', function () {
    $wallet = Wallet::factory()->create();
    $charge = chargeFor($wallet, ['amount_micros' => -15_000]);
    chargeFor($wallet, ['type' => TransactionType::Refund, 'refunded_transaction_id' => $charge->id, 'amount_micros' => 5_000]);
    chargeFor($wallet, ['type' => TransactionType::Refund, 'refunded_transaction_id' => $charge->id, 'amount_micros' => 3_000]);

    expect($charge->refundedMicros())->toBe(8_000);
});

test('wallet factory states', function () {
    $wallet = Wallet::factory()->withBalance(5_000_000)->autoTopUp(5_000_000, 10_000_000, 50_000_000)->withSavedCard()->create();

    expect($wallet->balance_micros)->toBe(5_000_000)
        ->and($wallet->auto_top_up_enabled)->toBeTrue()
        ->and($wallet->auto_top_up_monthly_limit_micros)->toBe(50_000_000)
        ->and($wallet->auto_top_up_payment_method_id)->toBe('pm_card_visa');
});
