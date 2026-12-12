<?php

declare(strict_types=1);

use App\Actions\Wallet\ChargeWallet;
use App\Actions\Wallet\RefundWalletCharge;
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
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config()->set('trypost.self_hosted', false);
});

function lockingSelectsOn(string $table): Collection
{
    $selects = collect();

    DB::listen(function (QueryExecuted $query) use ($selects, $table): void {
        $sql = Str::lower($query->sql);

        if (Str::startsWith($sql, 'select') && Str::contains($sql, $table) && Str::contains($sql, 'for update')) {
            $selects->push($sql);
        }
    });

    return $selects;
}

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
    app(RefundWalletCharge::class)->execute($first, 200_000, 'failed');

    $second = chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc', reusesUnrefundedCharge: true);
    $repeated = chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc', reusesUnrefundedCharge: true);
    app(RefundWalletCharge::class)->execute($second, 200_000, 'failed');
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
    app(RefundWalletCharge::class)->execute($first, 100_000, 'partial');

    expect(chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc', reusesUnrefundedCharge: true)->id)->toBe($first->id);
});

test('self-hosted charges nothing', function () {
    config()->set('trypost.self_hosted', true);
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

    config()->set('trypost.self_hosted', true);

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

test('a balance check queued while one runs is not dropped', function () {
    Queue::fake([CheckWalletBalance::class]);
    $wallet = walletWithBalance(0);

    CheckWalletBalance::dispatch($wallet);
    (new UniqueLock(app(Cache::class)))->release(new CheckWalletBalance($wallet));
    CheckWalletBalance::dispatch($wallet);

    expect(new CheckWalletBalance($wallet))->toBeInstanceOf(ShouldBeUniqueUntilProcessing::class);
    Queue::assertPushedTimes(CheckWalletBalance::class, 2);
});

test('refunds stop at what is left of the charge', function () {
    $wallet = walletWithBalance(1_000_000);
    $post = Post::factory()->create();
    $charge = app(ChargeWallet::class)->execute($wallet->account, Operation::XPostCreate, 1, $post, $post->workspace);
    $refundWalletCharge = app(RefundWalletCharge::class);

    $first = $refundWalletCharge->execute($charge, 10_000, 'partial');
    $second = $refundWalletCharge->execute($charge, 10_000, 'partial');
    $third = $refundWalletCharge->execute($charge, 10_000, 'partial');

    expect($first->amount_micros)->toBe(10_000)
        ->and($second->amount_micros)->toBe(5_000)
        ->and($second->type)->toBe(TransactionType::Refund)
        ->and($second->refunded_transaction_id)->toBe($charge->id)
        ->and($second->operation)->toBe(Operation::XPostCreate)
        ->and($second->chargeable->is($post))->toBeTrue()
        ->and($second->workspace_id)->toBe($post->workspace_id)
        ->and($second->meta)->toEqual(['reason' => 'partial'])
        ->and($second->balance_after_micros)->toBe(1_000_000)
        ->and($third)->toBeNull()
        ->and($wallet->fresh()->balance_micros)->toBe(1_000_000);
});

test('charges lock the wallet so the second of two cannot overdraw it', function () {
    $wallet = walletWithBalance(200_000);
    $lockingSelects = collect();
    DB::listen(function (QueryExecuted $query) use ($lockingSelects): void {
        $sql = Str::lower($query->sql);

        if (Str::startsWith($sql, 'select') && Str::contains($sql, 'wallets') && Str::contains($sql, 'for update')) {
            $lockingSelects->push($sql);
        }
    });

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

test('settlement runs on the wallet queue and is retried', function () {
    $charge = chargeWallet(walletWithBalance(1_000_000));
    $job = new SettleWalletCharge($charge, ChargeOutcome::Succeeded);

    expect($job->queue)->toBe('wallet')
        ->and($job->tries)->toBe(10)
        ->and($job->backoff())->not->toBeEmpty();
});

test('every write operation is billed by X even without a response', function (Operation $operation, bool $isWrite) {
    expect($operation->isWrite())->toBe($isWrite);
})->with([
    [Operation::XPostCreate, true],
    [Operation::XPostCreateWithLink, true],
    [Operation::XMediaMetadataCreate, true],
    [Operation::XPostRead, false],
    [Operation::XUserRead, false],
]);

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

test('a write charge cannot be settled as partial', function () {
    $charge = chargeWallet(walletWithBalance(1_000_000), Operation::XPostCreate);

    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Partial, 0);
})->throws(InvalidArgumentException::class);

test('refunds read the earlier refunds of the charge with a lock', function () {
    $charge = chargeWallet(walletWithBalance(1_000_000));
    $lockingSelects = lockingSelectsOn('wallet_transactions');

    app(RefundWalletCharge::class)->execute($charge, 10_000, 'partial');

    expect($lockingSelects)->not->toBeEmpty();
});

test('an idempotent charge reads its earlier charges with a lock', function () {
    $wallet = walletWithBalance(1_000_000);
    chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc');
    $lockingSelects = lockingSelectsOn('wallet_transactions');

    chargeWallet($wallet, idempotencyKey: 'x-post:1:0:abc', reusesUnrefundedCharge: true);

    expect($lockingSelects)->toHaveCount(2);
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
        app(RefundWalletCharge::class)->execute($charge, 200_000, 'failed');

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

test('only X post creation carries the X post id', function (Operation $operation, bool $isXPostCreate) {
    expect($operation->isXPostCreate())->toBe($isXPostCreate);
})->with([
    [Operation::XPostCreate, true],
    [Operation::XPostCreateWithLink, true],
    [Operation::XMediaMetadataCreate, false],
    [Operation::XPostRead, false],
    [Operation::XUserRead, false],
]);
