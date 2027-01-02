<?php

declare(strict_types=1);

use App\Actions\Admin\RecordAction;
use App\Actions\Admin\User\Profile\BuildWallet;
use App\Enums\Admin\ActionType;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Models\Activity;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

beforeEach(function (): void {
    config()->set('trypost.wallet.enabled', true);
    $this->admin = admin();
    $this->user = workspaceOwner();
});

function adjustWallet(TestCase $test, User $actor, User $target, array $body): TestResponse
{
    return $test->actingAs($actor)->post(route('admin.users.wallet.adjustments.store', $target), $body);
}

test('an admin credits the wallet with a reason, as an adjustment of the admin', function (): void {
    adjustWallet($this, $this->admin, $this->user, ['amount' => '5.00', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'Goodwill after the outage'])
        ->assertRedirect();

    $wallet = $this->user->account->wallet()->firstOrFail();
    $transaction = WalletTransaction::query()->where('wallet_id', $wallet->id)->firstOrFail();

    expect($wallet->balance_micros)->toBe(5_000_000)
        ->and($transaction->type)->toBe(TransactionType::Adjustment)
        ->and($transaction->amount_micros)->toBe(5_000_000)
        ->and($transaction->balance_after_micros)->toBe(5_000_000)
        ->and($transaction->actor_id)->toBe($this->admin->id)
        ->and($transaction->meta['reason'])->toBe('Goodwill after the outage')
        ->and(walletLedgerFailedChecks($wallet))->toBe([]);

    $activity = Activity::query()->where('log_name', RecordAction::LOG)->where('event', ActionType::AdjustWallet->value)->firstOrFail();

    expect($activity->causer_id)->toBe($this->admin->id)
        ->and($activity->subject_id)->toBe($wallet->id)
        ->and($activity->properties['amount_micros'])->toBe(5_000_000)
        ->and($activity->properties['reason'])->toBe('Goodwill after the outage');
});

test('a debit takes cents from the wallet and may leave it negative', function (): void {
    fundWalletThroughLedger($this->user->account->wallet, 1_000_000);

    adjustWallet($this, $this->admin, $this->user, ['amount' => '2.50', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'debit', 'reason' => 'Chargeback'])
        ->assertRedirect();

    $wallet = $this->user->account->wallet()->firstOrFail();

    expect($wallet->balance_micros)->toBe(-1_500_000)
        ->and($wallet->transactions()->where('type', TransactionType::Adjustment)->sole()->amount_micros)->toBe(-2_500_000)
        ->and(walletLedgerFailedChecks($wallet))->toBe([]);
});

test('the amount, idempotency key, direction and reason are required and checked', function (array $body, string $field): void {
    adjustWallet($this, $this->admin, $this->user, $body)->assertSessionHasErrors($field);

    expect(WalletTransaction::query()->exists())->toBeFalse();
})->with([
    'no amount' => [['idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'x'], 'amount'],
    'zero' => [['amount' => '0', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'x'], 'amount'],
    'negative' => [['amount' => '-5', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'x'], 'amount'],
    'a fraction of a cent' => [['amount' => '1.005', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'x'], 'amount'],
    'text' => [['amount' => 'abc', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'x'], 'amount'],
    'no key' => [['amount' => '5', 'direction' => 'credit', 'reason' => 'x'], 'idempotency_key'],
    'key that is not a uuid' => [['amount' => '5', 'idempotency_key' => 'again', 'direction' => 'credit', 'reason' => 'x'], 'idempotency_key'],
    'no direction' => [['amount' => '5', 'idempotency_key' => (string) Str::uuid(), 'reason' => 'x'], 'direction'],
    'unknown direction' => [['amount' => '5', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'sideways', 'reason' => 'x'], 'direction'],
    'no reason' => [['amount' => '5', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit'], 'reason'],
    'blank reason' => [['amount' => '5', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => '  '], 'reason'],
    'an amount at the cap' => [['amount' => '10000000', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'x'], 'amount'],
    'an amount over the cap' => [['amount' => '12345678', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'x'], 'amount'],
    'a reason over 500 characters' => [['amount' => '5', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => Str::repeat('a', 501)], 'reason'],
]);

test('dollars and cents typed as text are credited to the cent', function (string $amount, int $micros): void {
    adjustWallet($this, $this->admin, $this->user, ['amount' => $amount, 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'x']);

    expect(WalletTransaction::query()->sole()->amount_micros)->toBe($micros)
        ->and(walletLedgerFailedChecks($this->user->account->wallet))->toBe([]);
})->with([
    'whole dollars' => ['5', 5_000_000],
    'one decimal' => ['0.5', 500_000],
    'cents a float cannot hold' => ['0.29', 290_000],
    'just under the cap' => ['9999999.99', 9_999_999_990_000],
]);

test('adjusting the wallet of a user without an account is not found and writes nothing', function (): void {
    $user = User::factory()->create(['account_id' => null]);

    adjustWallet($this, $this->admin, $user, ['amount' => '5', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'x'])
        ->assertNotFound();

    expect(WalletTransaction::query()->exists())->toBeFalse()
        ->and(Activity::query()->where('event', ActionType::AdjustWallet->value)->exists())->toBeFalse();
});

test('a user who is not an admin cannot adjust a wallet', function (): void {
    adjustWallet($this, User::factory()->create(), $this->user, ['amount' => '5', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'x'])
        ->assertForbidden();

    expect(WalletTransaction::query()->exists())->toBeFalse()
        ->and(Activity::query()->exists())->toBeFalse();
});

test('the billing tab shows the balance, auto top-up and the last 20 ledger rows', function (): void {
    $wallet = Wallet::factory()->withBalance(21_000_000)->autoTopUp(5_000_000, 10_000_000, 50_000_000)->create(['account_id' => $this->user->account_id]);
    WalletTransaction::factory()
        ->count(21)
        ->sequence(fn (Sequence $sequence): array => [
            'amount_micros' => 1_000_000,
            'balance_after_micros' => ($sequence->index + 1) * 1_000_000,
            'created_at' => now()->subMinutes(21 - $sequence->index),
        ])
        ->create(['wallet_id' => $wallet->id, 'type' => TransactionType::Adjustment, 'operation' => null, 'unit_price_micros' => null]);
    adjustWallet($this, $this->admin, $this->user, ['amount' => '1.00', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'Step 22']);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'billing']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'billing',
            fn (AssertableInertia $reload) => $reload
                ->where('billing.wallet.balance', '$22.00')
                ->where('billing.wallet.auto_top_up', 'Adds $10.00 below $5.00, up to $50.00 a month')
                ->where('billing.wallet.ledger_mismatch', null)
                ->has('billing.wallet.transactions', 20)
                ->where('billing.wallet.transactions.0.reason', 'Step 22')
                ->where('billing.wallet.transactions.0.actor', $this->admin->name),
        ));

    expect($wallet->fresh()->balance_micros)->toBe(22_000_000);
});

test('the billing tab shows the difference when the balance is not the sum of the ledger', function (): void {
    $wallet = Wallet::factory()->withBalance(0)->create(['account_id' => $this->user->account_id]);
    adjustWallet($this, $this->admin, $this->user, ['amount' => '5.00', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'x']);
    $wallet->forceFill(['balance_micros' => 7_000_000])->save();

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'billing']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'billing',
            fn (AssertableInertia $reload) => $reload
                ->where('billing.wallet.ledger_mismatch.ledger_sum', '$5.00')
                ->where('billing.wallet.ledger_mismatch.difference', '$2.00')
                ->where('billing.wallet.ledger_mismatch.failed_checks', 'the balance is the sum of the ledger'),
        ));
});

test('the billing tab reads the balance with its ledger, so a charge written after the wallet was loaded shows no mismatch', function (): void {
    $wallet = Wallet::factory()->withBalance(0)->create(['account_id' => $this->user->account_id]);
    $account = $this->user->account->load('wallet');

    creditWallet($wallet, 5_000_000);
    $walletLocks = lockingSelectsOn('wallets');

    expect(BuildWallet::execute($account))
        ->toMatchArray(['balance' => '$5.00', 'ledger_mismatch' => null])
        ->and($walletLocks)->toHaveCount(1);
});

test('the billing tab labels every operation', function (): void {
    $wallet = Wallet::factory()->withBalance(0)->create(['account_id' => $this->user->account_id]);

    foreach (Operation::cases() as $operation) {
        WalletTransaction::factory()->create(['wallet_id' => $wallet->id, 'operation' => $operation]);
    }

    expect(collect(data_get(BuildWallet::execute($this->user->account->load('wallet')), 'transactions'))->pluck('label')->all())
        ->toContain('Charge: X direct message read', 'Charge: X direct message sent');
});

test('the same key twice adjusts the wallet once and logs once', function (): void {
    $body = ['amount' => '5.00', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'Double click'];

    adjustWallet($this, $this->admin, $this->user, $body)->assertRedirect();
    adjustWallet($this, $this->admin, $this->user, $body)->assertRedirect();

    expect($this->user->account->wallet()->firstOrFail()->balance_micros)->toBe(5_000_000)
        ->and(WalletTransaction::query()->count())->toBe(1)
        ->and(Activity::query()->where('event', ActionType::AdjustWallet->value)->count())->toBe(1)
        ->and(walletLedgerFailedChecks($this->user->account->wallet))->toBe([]);
});

test('the billing tab shows a top-up charged in reais in US dollars only', function (): void {
    $wallet = Wallet::factory()->withBalance(0)->create(['account_id' => $this->user->account_id]);
    WalletTransaction::factory()->create(['wallet_id' => $wallet->id, 'type' => TransactionType::TopUp, 'operation' => null, 'unit_price_micros' => null, 'amount_micros' => 25_000_000, 'balance_after_micros' => 25_000_000, 'meta' => ['payment' => ['currency' => 'brl', 'amount' => 13_581, 'rate' => 5.4321]], 'created_at' => now()->subMinute()]);
    WalletTransaction::factory()->create(['wallet_id' => $wallet->id, 'type' => TransactionType::TopUp, 'operation' => null, 'unit_price_micros' => null, 'amount_micros' => 10_000_000, 'balance_after_micros' => 35_000_000, 'meta' => ['payment' => ['currency' => 'usd', 'amount' => 1000, 'rate' => null]]]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'billing']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'billing',
            fn (AssertableInertia $reload) => $reload
                ->where('billing.wallet.transactions.1.amount', '$25.00')
                ->missing('billing.wallet.transactions.1.charged'),
        ));
});

test('a credit and a larger debit keep a ledger that adds up below zero', function (): void {
    adjustWallet($this, $this->admin, $this->user, ['amount' => '5.00', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'Goodwill'])->assertRedirect();
    adjustWallet($this, $this->admin, $this->user, ['amount' => '7.50', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'debit', 'reason' => 'Chargeback'])->assertRedirect();

    $wallet = $this->user->account->wallet()->firstOrFail();

    expect($wallet->balance_micros)->toBe(-2_500_000)
        ->and($wallet->transactions()->where('type', TransactionType::Adjustment)->pluck('amount_micros')->sort()->values()->all())->toBe([-7_500_000, 5_000_000])
        ->and(walletLedgerFailedChecks($wallet))->toBe([]);
});

test('the billing tab names every ledger check that fails, even when the sum adds up', function (): void {
    $wallet = Wallet::factory()->withBalance(0)->create(['account_id' => $this->user->account_id]);
    adjustWallet($this, $this->admin, $this->user, ['amount' => '5.00', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'x']);
    $wallet->transactions()->firstOrFail()->forceFill(['balance_after_micros' => 9_000_000])->saveQuietly();

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'billing']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'billing',
            fn (AssertableInertia $reload) => $reload
                ->where('billing.wallet.ledger_mismatch.ledger_sum', null)
                ->where('billing.wallet.ledger_mismatch.difference', null)
                ->where('billing.wallet.ledger_mismatch.failed_checks', 'each row starts from the balance before it'),
        ));
});

test('the billing tab labels each balance row in words', function (): void {
    $wallet = Wallet::factory()->create(['account_id' => $this->user->account_id]);
    WalletTransaction::factory()->create(['wallet_id' => $wallet->id, 'type' => TransactionType::Charge, 'operation' => Operation::XPostRead]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'billing']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'billing',
            fn (AssertableInertia $reload) => $reload->where('billing.wallet.transactions.0.label', 'Charge: X post metrics read'),
        ));
});

test('the wallet is neither shown nor adjusted while it is off', function (): void {
    config()->set('trypost.wallet.enabled', false);
    Wallet::factory()->create(['account_id' => $this->user->account_id]);

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'billing']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'billing',
            fn (AssertableInertia $reload) => $reload->where('billing.wallet', null),
        ));

    adjustWallet($this, $this->admin, $this->user, ['amount' => '5.00', 'idempotency_key' => (string) Str::uuid(), 'direction' => 'credit', 'reason' => 'x'])
        ->assertNotFound();
});
