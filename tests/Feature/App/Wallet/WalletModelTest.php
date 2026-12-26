<?php

declare(strict_types=1);

use App\Actions\Wallet\RecordWalletEntry;
use App\Enums\Wallet\TransactionType;
use App\Models\Account;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;

function transactionFor(Wallet $wallet, array $attributes = []): WalletTransaction
{
    return WalletTransaction::factory()->create(['wallet_id' => $wallet->id, ...$attributes]);
}

test('creating an account creates its empty wallet', function (bool $walletEnabled): void {
    config()->set('trypost.wallet.enabled', $walletEnabled);

    $account = Account::factory()->create();

    $wallets = Wallet::query()->where('account_id', $account->id)->get();

    expect($wallets)->toHaveCount(1)
        ->and($wallets->first()->balance_micros)->toBe(0)
        ->and($wallets->first()->auto_top_up_enabled)->toBeFalse();
})->with(['wallet on' => true, 'wallet off' => false]);

test('the wallet factory configures the account wallet instead of adding another', function (): void {
    $account = Account::factory()->create();
    $existingId = $account->wallet->id;

    $wallet = Wallet::factory()->withBalance(5_000_000)->create(['account_id' => $account->id]);

    expect($wallet->id)->toBe($existingId)
        ->and($wallet->fresh()->balance_micros)->toBe(5_000_000)
        ->and(Wallet::query()->where('account_id', $account->id)->count())->toBe(1);
});

test('a wallet entry recorded outside a transaction throws and writes nothing', function (): void {
    $wallet = Wallet::factory()->make();
    DB::rollBack();

    $record = fn () => app(RecordWalletEntry::class)->execute($wallet, TransactionType::TopUp, 1_000_000);

    expect($record)->toThrow(LogicException::class, 'Wallet entries are recorded inside a transaction holding the wallet lock.');
    DB::beginTransaction();
    expect(WalletTransaction::query()->count())->toBe(0);
});

test('a ledger row cannot change its amount', function (): void {
    $transaction = transactionFor(Wallet::factory()->create());

    $transaction->amount_micros = 1;
    $transaction->save();
})->throws(LogicException::class);

test('settled_at can be set once and not again', function (): void {
    $transaction = transactionFor(Wallet::factory()->create(), ['settled_at' => null, 'segment' => 0]);

    $transaction->update(['settled_at' => now(), 'x_post_id' => '123']);

    expect($transaction->fresh()->settled_at)->not->toBeNull();

    $transaction->update(['settled_at' => now()->addMinute()]);
})->throws(LogicException::class);

test('settling cannot change anything else', function (array $changes): void {
    $transaction = transactionFor(Wallet::factory()->create(), ['settled_at' => null, 'segment' => 0, 'meta' => ['reason' => 'failed']]);

    $transaction->update(['settled_at' => now(), ...$changes]);
})->with([
    'the segment' => [['segment' => 1]],
    'the meta' => [['meta' => ['reason' => 'partial']]],
    'a stamp' => [['unconfirmed_at' => now()]],
])->throws(LogicException::class);

test('an unsettled charge may be stamped unconfirmed or confirmed missing, and keeps the stamps when it settles', function (): void {
    $transaction = transactionFor(Wallet::factory()->create(), ['segment' => 0]);

    $transaction->markUnanswered();
    $transaction->markConfirmedMissing();
    $transaction->update(['settled_at' => now(), 'x_post_id' => '1']);

    $settled = $transaction->fresh();

    expect($settled->wentUnanswered())->toBeTrue()
        ->and($settled->wasConfirmedMissing())->toBeTrue()
        ->and($settled->wasResent())->toBeFalse()
        ->and($settled->x_post_id)->toBe('1');
});

test('stamping again keeps the first stamp', function (): void {
    $transaction = transactionFor(Wallet::factory()->create(), ['segment' => 0]);
    $transaction->markResent();
    $stampedAt = $transaction->fresh()->resent_at;

    $this->travel(5)->minutes();
    $transaction->markResent();

    expect($transaction->fresh()->resent_at->equalTo($stampedAt))->toBeTrue();
});

test('a stamp cannot change anything else', function (): void {
    $transaction = transactionFor(Wallet::factory()->create(), ['segment' => 0]);

    $transaction->update(['segment' => 1, 'unconfirmed_at' => now()]);
})->throws(LogicException::class);

test('a stamp cannot be changed or removed', function (?string $stampedAt): void {
    $transaction = transactionFor(Wallet::factory()->create(), ['segment' => 0, 'unconfirmed_at' => now()->subHour()]);

    $transaction->update(['unconfirmed_at' => $stampedAt]);
})->with([
    'changed' => [now()->toIso8601String()],
    'removed' => [null],
])->throws(LogicException::class);

test('a confirmation or a resend stamp never moves back', function (string $stamp): void {
    $transaction = transactionFor(Wallet::factory()->create(), ['segment' => 0, $stamp => now()]);

    $transaction->update([$stamp => now()->subMinute()]);
})->with(['confirmed_missing_at', 'resent_at'])->throws(LogicException::class);

test('a confirmation after a resend in the same second reads as the later of the two', function (): void {
    $this->freezeTime();
    $transaction = transactionFor(Wallet::factory()->create(), ['segment' => 0]);

    $transaction->markConfirmedMissing();
    $transaction->markResent();

    expect($transaction->fresh()->wasResent())->toBeTrue();

    $transaction->markConfirmedMissing();

    expect($transaction->fresh()->wasResent())->toBeFalse();

    $transaction->markResent();

    expect($transaction->fresh()->wasResent())->toBeTrue();
});

test('a settled charge cannot be stamped', function (): void {
    $transaction = transactionFor(Wallet::factory()->create(), ['segment' => 0, 'settled_at' => now()]);

    $transaction->markConfirmedMissing();
})->throws(LogicException::class);

test('the X post id is only written when the charge settles', function (): void {
    $transaction = transactionFor(Wallet::factory()->create(), ['segment' => 0]);

    $transaction->update(['x_post_id' => '1']);
})->throws(LogicException::class);

test('the meta cannot change after insert', function (): void {
    $transaction = transactionFor(Wallet::factory()->create(), ['meta' => ['reason' => 'failed']]);

    $transaction->update(['meta' => ['reason' => 'failed', 'unconfirmed' => true]]);
})->throws(LogicException::class);

test('a ledger row cannot be deleted', function (): void {
    transactionFor(Wallet::factory()->create())->delete();
})->throws(LogicException::class);

test('deleting the account removes its wallet and transactions', function (): void {
    $account = Account::factory()->create();
    $wallet = Wallet::factory()->create(['account_id' => $account->id]);
    $transaction = transactionFor($wallet);

    $account->delete();

    $this->assertDatabaseMissing('wallets', ['id' => $wallet->id]);
    $this->assertDatabaseMissing('wallet_transactions', ['id' => $transaction->id]);
});

test('deleting the actor keeps the row with a null actor', function (): void {
    $admin = User::factory()->create();
    $transaction = transactionFor(Wallet::factory()->create(), [
        'type' => TransactionType::Adjustment,
        'actor_id' => $admin->id,
    ]);

    $admin->delete();

    expect($transaction->fresh()->actor_id)->toBeNull();
});

test('refundedMicros sums the refunds of a charge', function (): void {
    $wallet = Wallet::factory()->create();
    $charge = transactionFor($wallet, ['amount_micros' => -15_000]);
    transactionFor($wallet, ['type' => TransactionType::Refund, 'refunded_transaction_id' => $charge->id, 'amount_micros' => 5_000]);
    transactionFor($wallet, ['type' => TransactionType::Refund, 'refunded_transaction_id' => $charge->id, 'amount_micros' => 3_000]);

    expect($charge->refundedMicros())->toBe(8_000);
});

test('a charge loaded with its refund sum reads it without another query', function (): void {
    $wallet = Wallet::factory()->create();
    $charge = transactionFor($wallet, ['amount_micros' => -15_000]);
    transactionFor($wallet, ['type' => TransactionType::Refund, 'refunded_transaction_id' => $charge->id, 'amount_micros' => 5_000]);
    $loaded = WalletTransaction::query()->withSum('refunds as refunded_micros', 'amount_micros')->findOrFail($charge->id);
    DB::enableQueryLog();

    expect($loaded->refundedMicros())->toBe(5_000)
        ->and($loaded->hasUnrefundedAmount())->toBeTrue()
        ->and(DB::getQueryLog())->toBeEmpty();
});

test('a charge refunded in full has nothing left to refund', function (): void {
    $wallet = Wallet::factory()->create();
    $charge = transactionFor($wallet, ['amount_micros' => -15_000]);
    transactionFor($wallet, ['type' => TransactionType::Refund, 'refunded_transaction_id' => $charge->id, 'amount_micros' => 15_000]);

    expect($charge->hasUnrefundedAmount())->toBeFalse();
});
