<?php

declare(strict_types=1);

use App\Actions\Wallet\ChargeWallet;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Jobs\Wallet\SettleWalletCharge;
use App\Models\Account;
use App\Models\Post;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

function walletWithBalance(int $balanceMicros): Wallet
{
    return Wallet::factory()->withBalance($balanceMicros)->create();
}

function chargeWallet(Wallet $wallet, Operation $operation = Operation::XPostCreateWithLink, int $quantity = 1, ?string $idempotencyKey = null, bool $reusesUnrefundedCharge = false): ?WalletTransaction
{
    return app(ChargeWallet::class)->execute($wallet->account, $operation, $quantity, idempotencyKey: $idempotencyKey, reusesUnrefundedCharge: $reusesUnrefundedCharge);
}

test('a charge takes the price from the balance and records the post', function () {
    $post = Post::factory()->create();
    $wallet = Wallet::factory()->withBalance(10_000_000)->create(['account_id' => $post->workspace->account_id]);

    $charge = app(ChargeWallet::class)->execute(
        $wallet->account,
        Operation::XPostCreateWithLink,
        1,
        $post,
        $post->workspace,
        segment: 0,
    );

    expect($wallet->fresh()->balance_micros)->toBe(9_800_000)
        ->and($charge->type)->toBe(TransactionType::Charge)
        ->and($charge->operation)->toBe(Operation::XPostCreateWithLink)
        ->and($charge->quantity)->toBe(1)
        ->and($charge->unit_price_micros)->toBe(200_000)
        ->and($charge->amount_micros)->toBe(-200_000)
        ->and($charge->balance_after_micros)->toBe(9_800_000)
        ->and($charge->chargeable->is($post))->toBeTrue()
        ->and($charge->workspace_id)->toBe($post->workspace_id)
        ->and($charge->segment)->toBe(0)
        ->and($charge->meta)->toBeNull()
        ->and($charge->settled_at)->toBeNull();

    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Succeeded, 0, '1890000000000000000');

    expect($charge->fresh()->x_post_id)->toBe('1890000000000000000')
        ->and($charge->fresh()->settled_at)->not->toBeNull();
});

test('a charge the balance cannot cover throws without writing and checks the balance', function () {
    Bus::fake([CheckWalletBalance::class]);
    $wallet = walletWithBalance(150_000);

    expect(fn () => chargeWallet($wallet))->toThrow(function (InsufficientBalanceException $exception): void {
        expect($exception->costMicros)->toBe(200_000)
            ->and($exception->balanceMicros)->toBe(150_000);
    });

    expect($wallet->transactions()->count())->toBe(0)
        ->and($wallet->fresh()->balance_micros)->toBe(150_000);
    Bus::assertDispatched(CheckWalletBalance::class, fn (CheckWalletBalance $job) => $job->wallet->is($wallet));
});

test('a charge may take the whole balance', function () {
    $wallet = walletWithBalance(200_000);

    chargeWallet($wallet);

    expect($wallet->fresh()->balance_micros)->toBe(0);
});

test('a successful charge checks the balance once it commits', function () {
    Bus::fake([CheckWalletBalance::class]);
    $wallet = walletWithBalance(1_000_000);

    chargeWallet($wallet);

    Bus::assertDispatched(CheckWalletBalance::class, fn (CheckWalletBalance $job) => $job->wallet->is($wallet) && $job->afterCommit === true);
});

test('a key that may be reused charges once while the charge is unrefunded', function () {
    $wallet = walletWithBalance(1_000_000);

    $first = chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc');
    $second = chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc', reusesUnrefundedCharge: true);

    expect($second->id)->toBe($first->id)
        ->and($wallet->transactions()->count())->toBe(1)
        ->and($wallet->fresh()->balance_micros)->toBe(800_000);
});

test('a settled charge reused for its idempotency key is not stamped resent', function () {
    $wallet = walletWithBalance(1_000_000);
    $first = chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc');
    SettleWalletCharge::dispatchSync($first, ChargeOutcome::Succeeded, 0, '1900');

    $second = chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc', reusesUnrefundedCharge: true);

    expect($second->id)->toBe($first->id)
        ->and($second->fresh()->wasResent())->toBeFalse();
});

test('the same idempotency key charges again once the charge was fully refunded', function () {
    $wallet = walletWithBalance(1_000_000);
    $first = chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc');
    refundWalletCharge($first, 200_000, ChargeOutcome::Failed);

    $second = chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc', reusesUnrefundedCharge: true);
    $repeated = chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc', reusesUnrefundedCharge: true);
    refundWalletCharge($second, 200_000, ChargeOutcome::Failed);
    $third = chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc', reusesUnrefundedCharge: true);

    expect($second->id)->not->toBe($first->id)
        ->and($repeated->id)->toBe($second->id)
        ->and($third->id)->not->toBe($second->id)
        ->and($wallet->transactions()->where('type', TransactionType::Charge)->count())->toBe(3)
        ->and($wallet->fresh()->balance_micros)->toBe(800_000);
});

test('a repeated key is charged again by default', function () {
    $wallet = walletWithBalance(1_000_000);

    $first = app(ChargeWallet::class)->execute($wallet->account, Operation::XPostCreateWithLink, 1, idempotencyKey: 'x-post:1:0:abc');
    $second = app(ChargeWallet::class)->execute($wallet->account, Operation::XPostCreateWithLink, 1, idempotencyKey: 'x-post:1:0:abc');

    expect($second->id)->not->toBe($first->id)
        ->and($second->idempotency_key)->toBe('x-post:1:0:abc')
        ->and($first->attempt)->toBe(1)
        ->and($second->attempt)->toBe(2)
        ->and($wallet->fresh()->balance_micros)->toBe(600_000);
});

test('a partly refunded charge is still returned for its idempotency key', function () {
    $wallet = walletWithBalance(1_000_000);
    $first = chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc');
    refundWalletCharge($first, 100_000, ChargeOutcome::Partial);

    expect(chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc', reusesUnrefundedCharge: true)->id)->toBe($first->id);
});

test('with the wallet off nothing is charged', function () {
    config()->set('trypost.wallet.enabled', false);
    $account = Account::factory()->create();

    $charge = app(ChargeWallet::class)->execute($account, Operation::XPostCreate, 1);

    expect($charge)->toBeNull()
        ->and($account->wallet->transactions()->exists())->toBeFalse();
});

test('a charge of nothing writes nothing', function () {
    $wallet = walletWithBalance(1_000_000);

    expect(chargeWallet($wallet, quantity: 0))->toBeNull()
        ->and($wallet->transactions()->count())->toBe(0);
});

test('a balance check that refuses names the shortfall and asks the wallet to top up', function () {
    Queue::fake([CheckWalletBalance::class]);
    $wallet = walletWithBalance(100_000);
    $chargeWallet = app(ChargeWallet::class);

    $chargeWallet->assertCovers($wallet->account, 100_000, Operation::XPostCreate);
    Queue::assertNothingPushed();

    expect(fn () => $chargeWallet->assertCovers($wallet->account, 100_001, Operation::XPostCreate))
        ->toThrow(fn (InsufficientBalanceException $exception) => expect([$exception->costMicros, $exception->balanceMicros])->toBe([100_001, 100_000]));
    Queue::assertPushed(CheckWalletBalance::class, fn (CheckWalletBalance $job): bool => $job->wallet->is($wallet));

    expect(fn () => $chargeWallet->assertCovers(Account::factory()->create(), 1, Operation::XPostCreate))->toThrow(InsufficientBalanceException::class);

    config()->set('trypost.wallet.enabled', false);

    $chargeWallet->assertCovers($wallet->account, 100_001, Operation::XPostCreate);
});

test('a burst of balance checks on one wallet queues one', function () {
    Queue::fake([CheckWalletBalance::class]);
    $wallet = walletWithBalance(0);

    CheckWalletBalance::dispatch($wallet);
    CheckWalletBalance::dispatch($wallet);
    CheckWalletBalance::dispatch(walletWithBalance(0));

    Queue::assertPushedTimes(CheckWalletBalance::class, 2);
});

test('a balance check is unique only until it starts running', function () {
    expect(new CheckWalletBalance(walletWithBalance(0)))->toBeInstanceOf(ShouldBeUniqueUntilProcessing::class);
});

test('an idempotency key is stored once per attempt', function () {
    $wallet = walletWithBalance(0);
    $record = fn (int $attempt): WalletTransaction => WalletTransaction::factory()->create(['wallet_id' => $wallet->id, 'idempotency_key' => 'x-post:1:0:abc', 'attempt' => $attempt]);

    $record(1);
    $record(2);

    expect(fn () => $record(2))->toThrow(UniqueConstraintViolationException::class);
});

test('a settlement refunds only what is left of the charge', function () {
    $wallet = walletWithBalance(1_000_000);
    $post = Post::factory()->create();
    $charge = app(ChargeWallet::class)->execute($wallet->account, Operation::XPostCreate, 1, $post, $post->workspace);
    refundWalletCharge($charge, 10_000, ChargeOutcome::Partial);

    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Failed);

    $refund = $charge->refunds()->orderByDesc('balance_after_micros')->first();

    expect($charge->refunds()->count())->toBe(2)
        ->and($refund->amount_micros)->toBe(5_000)
        ->and($refund->type)->toBe(TransactionType::Refund)
        ->and($refund->refunded_transaction_id)->toBe($charge->id)
        ->and($refund->operation)->toBe(Operation::XPostCreate)
        ->and($refund->chargeable->is($post))->toBeTrue()
        ->and($refund->workspace_id)->toBe($post->workspace_id)
        ->and($refund->meta)->toEqual(['reason' => 'failed'])
        ->and($refund->balance_after_micros)->toBe(1_000_000)
        ->and($wallet->fresh()->balance_micros)->toBe(1_000_000);
});

test('a settlement of a charge already refunded in full refunds nothing more', function () {
    $wallet = walletWithBalance(1_000_000);
    $charge = chargeWallet($wallet, Operation::XPostCreate);
    refundWalletCharge($charge, 15_000, ChargeOutcome::Partial);

    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Failed);

    expect($charge->refunds()->count())->toBe(1)
        ->and($charge->fresh()->settled_at)->not->toBeNull()
        ->and($wallet->fresh()->balance_micros)->toBe(1_000_000);
});

test('what is left of a charge is read from the ledger instead of the refund sum it was loaded with', function () {
    $wallet = walletWithBalance(1_000_000);
    $charge = chargeWallet($wallet, Operation::XPostCreate);
    $stale = WalletTransaction::query()->withSum('refunds as refunded_micros', 'amount_micros')->findOrFail($charge->id);

    refundWalletCharge($charge, 10_000, ChargeOutcome::Partial);

    expect($stale->refundedMicros())->toBe(0)
        ->and($stale->refundableMicrosFromLedger())->toBe(5_000)
        ->and($charge->refundedMicros())->toBe(10_000);
});

test('charges lock the wallet so the second of two cannot overdraw it', function () {
    $wallet = walletWithBalance(200_000);
    $lockingSelects = lockingSelectsOn('wallets');

    chargeWallet($wallet, Operation::XPostCreateWithLink);

    expect(fn () => app(ChargeWallet::class)->execute($wallet->account, Operation::XUserRead, 15))
        ->toThrow(InsufficientBalanceException::class);

    expect($wallet->transactions()->count())->toBe(1)
        ->and($lockingSelects)->toHaveCount(2);
});

test('settling a successful charge only stamps it', function () {
    $wallet = walletWithBalance(1_000_000);
    $charge = chargeWallet($wallet, Operation::XUserRead);

    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Succeeded, 0, 'ignored-for-reads');
    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Failed);

    expect($charge->fresh()->settled_at)->not->toBeNull()
        ->and($charge->fresh()->meta)->toBeNull()
        ->and($charge->refunds()->count())->toBe(0)
        ->and($wallet->fresh()->balance_micros)->toBe(990_000);
});

test('settling a failed charge refunds it in full once', function () {
    $wallet = walletWithBalance(1_000_000);
    $charge = chargeWallet($wallet);

    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Failed);
    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Failed);

    expect($charge->fresh()->settled_at)->not->toBeNull()
        ->and($charge->refunds()->count())->toBe(1)
        ->and($charge->refundedMicros())->toBe(200_000)
        ->and($wallet->fresh()->balance_micros)->toBe(1_000_000);
});

test('settling a partial read refunds what was not returned', function () {
    $wallet = walletWithBalance(1_000_000);
    $charge = chargeWallet($wallet, Operation::XPostRead, 100);

    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Partial, 60);
    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Partial, 60);

    expect($charge->fresh()->settled_at)->not->toBeNull()
        ->and($charge->refundedMicros())->toBe(200_000)
        ->and($wallet->fresh()->balance_micros)->toBe(700_000);
});

test('a partial read that returned everything settles without a refund', function () {
    $wallet = walletWithBalance(1_000_000);
    $charge = chargeWallet($wallet, Operation::XPostRead, 10);

    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Partial, 10);

    expect($charge->fresh()->settled_at)->not->toBeNull()
        ->and($charge->refunds()->count())->toBe(0);
});

test('a write without a response stays charged and unsettled', function () {
    $wallet = walletWithBalance(1_000_000);
    $charge = chargeWallet($wallet, Operation::XPostCreate);

    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Unconfirmed);
    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Unconfirmed);

    expect($charge->fresh()->settled_at)->toBeNull()
        ->and($charge->refunds()->count())->toBe(0)
        ->and($wallet->fresh()->balance_micros)->toBe(985_000);
});

test('a read without a response is refunded and settled', function () {
    $wallet = walletWithBalance(1_000_000);
    $charge = chargeWallet($wallet, Operation::XUserRead, 3);

    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Unconfirmed);
    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Unconfirmed);

    expect($charge->fresh()->settled_at)->not->toBeNull()
        ->and($charge->refundedMicros())->toBe(30_000)
        ->and($wallet->fresh()->balance_micros)->toBe(1_000_000);
});

test('a write charge left unconfirmed is settled by a later success', function () {
    Queue::fake([SettleWalletCharge::class]);
    $wallet = walletWithBalance(1_000_000);
    $charge = chargeWallet($wallet, Operation::XPostCreate);

    SettleWalletCharge::dispatch($charge, ChargeOutcome::Unconfirmed);
    SettleWalletCharge::dispatch($charge, ChargeOutcome::Succeeded, 0, '1890000000000000000');

    Queue::assertPushed(SettleWalletCharge::class, 2);
    Queue::pushed(SettleWalletCharge::class)->each(fn (SettleWalletCharge $job) => app()->call([$job, 'handle']));

    expect($charge->fresh()->settled_at)->not->toBeNull()
        ->and($charge->fresh()->wentUnanswered())->toBeTrue()
        ->and($charge->fresh()->x_post_id)->toBe('1890000000000000000')
        ->and($wallet->fresh()->balance_micros)->toBe(985_000);
});

test('an idempotent charge finds its earlier charges by their exact keys', function () {
    $wallet = walletWithBalance(1_000_000);
    chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc');
    $selects = collect();
    DB::listen(fn (QueryExecuted $query) => $selects->push(Str::lower($query->sql)));

    chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc');

    expect($selects->filter(fn (string $sql): bool => Str::contains($sql, 'wallet_transactions') && Str::contains($sql, ' like ')))->toBeEmpty();
});

test('a key charged again many times keeps counting its attempts', function () {
    $wallet = walletWithBalance(10_000_000);

    $charges = collect(range(1, 12))->map(function () use ($wallet): WalletTransaction {
        $charge = chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc');
        refundWalletCharge($charge, 200_000, ChargeOutcome::Failed);

        return $charge;
    });

    $next = chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc');

    expect($charges->last()->attempt)->toBe(12)
        ->and($next->attempt)->toBe(13)
        ->and($next->idempotency_key)->toBe('x-post:1:0:abc')
        ->and(chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc', reusesUnrefundedCharge: true)->id)->toBe($next->id);
});

test('an idempotency key is only matched within its own wallet', function () {
    $otherCharge = chargeWallet(walletWithBalance(1_000_000), idempotencyKey: 'x-post:1:0:abc');
    $wallet = walletWithBalance(1_000_000);

    $charge = chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc');

    expect($charge->id)->not->toBe($otherCharge->id)
        ->and($charge->wallet_id)->toBe($wallet->id)
        ->and($wallet->fresh()->balance_micros)->toBe(800_000)
        ->and(chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc', reusesUnrefundedCharge: true)->id)->toBe($charge->id);
});

test('the affordable quantity is what the balance covers, never more than wanted', function (int $balanceMicros, int $wanted, int $expected) {
    $wallet = walletWithBalance($balanceMicros);

    expect(app(ChargeWallet::class)->affordableQuantity($wallet->account, Operation::XPostRead, $wanted))->toBe($expected);
})->with([
    'a partial balance covers the whole units only' => [Operation::XPostRead->priceMicros() * 2 + 1, 10, 2],
    'a balance below one unit covers none' => [Operation::XPostRead->priceMicros() - 1, 10, 0],
    'a balance above what is wanted' => [1_000_000, 3, 3],
]);

test('with the wallet off every unit wanted is affordable', function () {
    config()->set('trypost.wallet.enabled', false);

    expect(app(ChargeWallet::class)->affordableQuantity(walletWithBalance(0)->account, Operation::XPostRead, 10))->toBe(10);
});
