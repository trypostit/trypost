<?php

declare(strict_types=1);

use App\Actions\Admin\RecordAction;
use App\Enums\Admin\ActionType;
use App\Enums\Wallet\WalletTransactionType;
use App\Models\Activity;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->admin = admin();
    $this->user = workspaceOwner();
});

function adjustWallet(mixed $test, User $actor, User $target, array $body): TestResponse
{
    return $test->actingAs($actor)->post(route('admin.users.wallet.adjustments.store', $target), $body);
}

test('an admin credits the wallet with a reason, as an adjustment of the admin', function () {
    adjustWallet($this, $this->admin, $this->user, ['amount' => '5.00', 'direction' => 'credit', 'reason' => 'Goodwill after the outage'])
        ->assertRedirect();

    $wallet = $this->user->account->wallet()->firstOrFail();
    $transaction = WalletTransaction::query()->where('wallet_id', $wallet->id)->firstOrFail();

    expect($wallet->balance_micros)->toBe(5_000_000)
        ->and($transaction->type)->toBe(WalletTransactionType::Adjustment)
        ->and($transaction->amount_micros)->toBe(5_000_000)
        ->and($transaction->balance_after_micros)->toBe(5_000_000)
        ->and($transaction->actor_id)->toBe($this->admin->id)
        ->and($transaction->meta['reason'])->toBe('Goodwill after the outage');

    $activity = Activity::query()->where('log_name', RecordAction::LOG)->where('event', ActionType::WalletAdjusted->value)->firstOrFail();

    expect($activity->causer_id)->toBe($this->admin->id)
        ->and($activity->subject_id)->toBe($wallet->id)
        ->and($activity->properties['amount_micros'])->toBe(5_000_000)
        ->and($activity->properties['reason'])->toBe('Goodwill after the outage');
});

test('a debit takes cents from the wallet and may leave it negative', function () {
    Wallet::factory()->withBalance(1_000_000)->create(['account_id' => $this->user->account_id]);

    adjustWallet($this, $this->admin, $this->user, ['amount' => '2.50', 'direction' => 'debit', 'reason' => 'Chargeback'])
        ->assertRedirect();

    $wallet = $this->user->account->wallet()->firstOrFail();

    expect($wallet->balance_micros)->toBe(-1_500_000)
        ->and($wallet->transactions()->latest()->first()->amount_micros)->toBe(-2_500_000);
});

test('the amount, direction and reason are required and checked', function (array $body, string $field) {
    adjustWallet($this, $this->admin, $this->user, $body)->assertSessionHasErrors($field);

    expect(WalletTransaction::query()->exists())->toBeFalse();
})->with([
    'no amount' => [['direction' => 'credit', 'reason' => 'x'], 'amount'],
    'zero' => [['amount' => '0', 'direction' => 'credit', 'reason' => 'x'], 'amount'],
    'negative' => [['amount' => '-5', 'direction' => 'credit', 'reason' => 'x'], 'amount'],
    'a fraction of a cent' => [['amount' => '1.005', 'direction' => 'credit', 'reason' => 'x'], 'amount'],
    'text' => [['amount' => 'abc', 'direction' => 'credit', 'reason' => 'x'], 'amount'],
    'no direction' => [['amount' => '5', 'reason' => 'x'], 'direction'],
    'unknown direction' => [['amount' => '5', 'direction' => 'sideways', 'reason' => 'x'], 'direction'],
    'no reason' => [['amount' => '5', 'direction' => 'credit'], 'reason'],
    'blank reason' => [['amount' => '5', 'direction' => 'credit', 'reason' => '  '], 'reason'],
]);

test('a user who is not an admin cannot adjust a wallet', function () {
    adjustWallet($this, User::factory()->create(), $this->user, ['amount' => '5', 'direction' => 'credit', 'reason' => 'x'])
        ->assertForbidden();

    expect(WalletTransaction::query()->exists())->toBeFalse()
        ->and(Activity::query()->exists())->toBeFalse();
});

test('the billing tab shows the balance, auto top-up and the last 20 ledger rows', function () {
    $wallet = Wallet::factory()->withBalance(0)->autoTopUp(5_000_000, 10_000_000, 50_000_000)->create(['account_id' => $this->user->account_id]);
    foreach (range(1, 22) as $step) {
        adjustWallet($this, $this->admin, $this->user, ['amount' => '1.00', 'direction' => 'credit', 'reason' => "Step {$step}"]);
    }

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'billing']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'billing',
            fn (AssertableInertia $reload) => $reload
                ->where('billing.wallet.balance', '$22.00')
                ->where('billing.wallet.balance_micros', 22_000_000)
                ->where('billing.wallet.auto_top_up.enabled', true)
                ->where('billing.wallet.auto_top_up.threshold', '$5.00')
                ->where('billing.wallet.auto_top_up.amount', '$10.00')
                ->where('billing.wallet.auto_top_up.monthly_limit', '$50.00')
                ->where('billing.wallet.ledger_mismatch', null)
                ->has('billing.wallet.transactions', 20)
                ->where('billing.wallet.transactions.0.reason', 'Step 22')
                ->where('billing.wallet.transactions.0.actor', $this->admin->name),
        ));

    expect($wallet->fresh()->balance_micros)->toBe(22_000_000);
});

test('the billing tab shows the difference when the balance is not the sum of the ledger', function () {
    $wallet = Wallet::factory()->withBalance(0)->create(['account_id' => $this->user->account_id]);
    adjustWallet($this, $this->admin, $this->user, ['amount' => '5.00', 'direction' => 'credit', 'reason' => 'x']);
    $wallet->forceFill(['balance_micros' => 7_000_000])->save();

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', ['user' => $this->user, 'tab' => 'billing']))
        ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly(
            'billing',
            fn (AssertableInertia $reload) => $reload
                ->where('billing.wallet.ledger_mismatch.ledger_sum', '$5.00')
                ->where('billing.wallet.ledger_mismatch.difference', '$2.00'),
        ));
});
