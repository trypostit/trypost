<?php

declare(strict_types=1);

use App\Models\Invoice;
use App\Models\Wallet;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->owner = workspaceOwner();
    subscribeAccount($this->owner->account);
});

test('the owner sees the wallet balance and auto top-up settings', function (): void {
    Wallet::factory()->withBalance(9_800_000)->autoTopUp(5_000_000, 25_000_000, 100_000_000)->withSavedCard()->create([
        'account_id' => $this->owner->account_id,
        'auto_top_up_failed_at' => now()->subDay(),
    ]);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('wallet.balance', '$9.80')
            ->where('wallet.has_card', true)
            ->where('wallet.auto_top_up.enabled', true)
            ->where('wallet.auto_top_up.threshold_dollars', 5)
            ->where('wallet.auto_top_up.amount_dollars', 25)
            ->where('wallet.auto_top_up.monthly_limit_dollars', 100)
            ->missing('wallet.auto_top_up.threshold')
            ->where('wallet.auto_top_up.has_failed', true)
            ->where('wallet.top_up.preset_dollars', [10, 25, 50, 100])
            ->where('wallet.top_up.min_dollars', 10)
            ->where('wallet.top_up.max_dollars', 1000)
            ->where('wallet.can_top_up', true)
            ->missing('payments')
        );
});

test('a balance holding a fraction of a cent is shown in whole cents, on the billing page and on every other page', function (): void {
    Wallet::factory()->withBalance(14_995_000)->create(['account_id' => $this->owner->account_id]);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index', ['tab' => 'balance']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('wallet.balance', '$14.99')
            ->where('walletStatus.balance', '$14.99')
            ->where('walletStatus.balance_micros', 14_995_000)
        );
});

test('the balance tab knows when it was reached back from a top-up checkout', function (array $query, bool $returnedFromTopUp): void {
    $this->actingAs($this->owner)
        ->get(route('app.billing.index', ['tab' => 'balance', ...$query]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('returnedFromTopUp', $returnedFromTopUp));
})->with([
    'from checkout' => [['topped_up' => 1], true],
    'any other visit' => [[], false],
]);

test('a new account\'s wallet starts at zero without a card', function (): void {
    $this->actingAs($this->owner)
        ->get(route('app.billing.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('wallet.balance', '$0.00')
            ->where('wallet.has_card', false)
            ->where('wallet.auto_top_up.enabled', false)
            ->where('wallet.auto_top_up.threshold_dollars', null)
        );
});

test('self-hosted has no billing page and so no wallet', function (): void {
    config()->set('trypost.self_hosted', true);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index', ['tab' => 'balance']))
        ->assertRedirect(route('app.calendar'));
});

test('a member who is not the owner cannot see the balance', function (): void {
    $admin = workspaceMember($this->owner->currentWorkspace, 'admin');

    $this->actingAs($admin)
        ->get(route('app.billing.index', ['tab' => 'balance']))
        ->assertForbidden();
});

test('the billing page shows the owner\'s own wallet while working in another account\'s workspace', function (): void {
    Wallet::factory()->withBalance(9_800_000)->create(['account_id' => $this->owner->account_id]);
    $elsewhere = Workspace::factory()->create();
    subscribeAccount($elsewhere->account);
    $elsewhere->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $elsewhere->id]);

    $this->actingAs($this->owner->fresh())
        ->get(route('app.billing.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('wallet.balance', '$9.80'));
});

test('the billing page asks Stripe for no rate, even for an account billed in reais', function (): void {
    Invoice::factory()->inBrl(9900, 0.19)->create(['account_id' => $this->owner->account_id]);
    fakeStripeFxQuote();

    $this->actingAs($this->owner)
        ->get(route('app.billing.index'))
        ->assertOk();

    expect(stripeFxQuoteRequests())->toBeEmpty();
});

test('an account on the trial without a card cannot fund its wallet from the balance tab', function (): void {
    putOnGenericTrial($this->owner->account);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('wallet.can_top_up', false));
});

test('the billing page sends no wallet while the wallet is off', function (): void {
    config()->set('trypost.wallet.enabled', false);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('wallet', null));
});
