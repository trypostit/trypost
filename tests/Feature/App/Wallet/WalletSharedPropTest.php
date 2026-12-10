<?php

declare(strict_types=1);

use App\Actions\Wallet\RecordWalletEntry;
use App\Enums\Wallet\WalletTransactionType;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    config()->set('trypost.self_hosted', false);

    $this->owner = workspaceOwner(['name' => 'Ana Owner']);
    subscribeAccount($this->owner->account);
    $this->workspace = $this->owner->currentWorkspace;
});

test('the owner gets the balance and may fund it', function () {
    Wallet::factory()->withBalance(120_000)->create(['account_id' => $this->owner->account_id]);
    SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->owner)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('walletStatus', [
                'balance_micros' => 120_000,
                'can_fund' => true,
                'needs_subscription' => false,
                'owner_name' => 'Ana Owner',
                'has_x_channel' => true,
            ])
        );
});

test('a member sees the balance and who can fund it', function () {
    Wallet::factory()->withBalance(120_000)->create(['account_id' => $this->owner->account_id]);
    $member = workspaceMember($this->workspace, 'admin');

    $this->actingAs($member)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('walletStatus.can_fund', false)
            ->where('walletStatus.owner_name', 'Ana Owner')
            ->where('walletStatus.has_x_channel', false)
        );
});

test('an owner without an active subscription cannot fund the wallet and is told to subscribe', function () {
    withoutStripeSubscription($this->owner->account, 'generic_trial');

    $this->actingAs($this->owner)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('walletStatus.can_fund', false)
            ->where('walletStatus.needs_subscription', true)
        );
});

test('a member of an account without an active subscription is not told to subscribe', function () {
    withoutStripeSubscription($this->owner->account, 'generic_trial');
    $member = workspaceMember($this->workspace, 'admin');

    $this->actingAs($member)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('walletStatus.can_fund', false)
            ->where('walletStatus.needs_subscription', false)
        );
});

test('an account without a wallet reads a zero balance without creating one', function () {
    $this->actingAs($this->owner)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('walletStatus.balance_micros', 0));

    expect(Wallet::query()->count())->toBe(0);
});

test('an X channel in another workspace of the account does not count for this one', function () {
    $other = $this->workspace->replicate()->fill(['name' => 'Other']);
    $other->save();
    SocialAccount::factory()->x()->create(['workspace_id' => $other->id]);

    $this->actingAs($this->owner)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('walletStatus.has_x_channel', false));
});

test('a ledger write shows the new balance on the next page', function () {
    $wallet = Wallet::factory()->withBalance(120_000)->create(['account_id' => $this->owner->account_id]);

    $this->actingAs($this->owner)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('walletStatus.balance_micros', 120_000));

    DB::transaction(fn () => app(RecordWalletEntry::class)->execute($wallet, WalletTransactionType::TopUp, 10_000_000));

    $this->actingAs($this->owner)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('walletStatus.balance_micros', 10_120_000));
});

test('the balance is cached between pages', function () {
    $wallet = Wallet::factory()->withBalance(120_000)->create(['account_id' => $this->owner->account_id]);

    $this->actingAs($this->owner)->get(route('app.calendar'));

    $wallet->forceFill(['balance_micros' => 0])->save();

    $this->actingAs($this->owner)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('walletStatus.balance_micros', 120_000));
});

test('there is no wallet status on self-hosted or without a workspace', function (Closure $setup) {
    $user = $setup($this->owner);

    $this->actingAs($user)
        ->get(route('app.profile.edit'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('walletStatus', null));
})->with([
    'self-hosted' => [function (User $owner): User {
        config()->set('trypost.self_hosted', true);

        return $owner;
    }],
    'no workspace' => [fn (): User => User::factory()->create()],
]);
