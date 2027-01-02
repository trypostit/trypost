<?php

declare(strict_types=1);

use App\Models\User;
use Inertia\Testing\AssertableInertia;

function assertBalanceLostWithAccount(User $user, ?string $balance): void
{
    test()->actingAs($user)
        ->get(route('app.profile.edit'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('balanceLostWithAccount', $balance));
}

test('an owner without a subscription sees the balance they would lose with the account', function () {
    $owner = workspaceOwner();
    fundWalletThroughLedger($owner->account->wallet, 12_405_000);

    assertBalanceLostWithAccount($owner, '$12.40');
});

test('an owner with less than a cent or an overdrawn wallet has no balance to lose', function (int $balanceMicros) {
    $owner = workspaceOwner();
    setWalletBalanceThroughLedger($owner->account->wallet, $balanceMicros);

    assertBalanceLostWithAccount($owner, null);
})->with([
    'overdrawn' => [-5_000_000],
    'nothing' => [0],
    'less than a cent' => [9_999],
]);

test('a member does not lose the balance of the account they leave', function () {
    $owner = workspaceOwner();
    fundWalletThroughLedger($owner->account->wallet, 12_405_000);

    assertBalanceLostWithAccount(workspaceMember($owner->currentWorkspace, 'admin'), null);
});

test('no balance is shown while the wallet is off', function () {
    $owner = workspaceOwner();
    fundWalletThroughLedger($owner->account->wallet, 12_405_000);
    config(['trypost.wallet.enabled' => false]);

    assertBalanceLostWithAccount($owner, null);
});
