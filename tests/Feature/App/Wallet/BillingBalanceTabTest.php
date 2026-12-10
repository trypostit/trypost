<?php

declare(strict_types=1);

use App\Enums\Wallet\WalletOperation;
use App\Enums\Wallet\WalletTransactionType;
use App\Models\Invoice;
use App\Models\Post;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Workspace;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    config()->set('trypost.self_hosted', false);

    $this->owner = workspaceOwner();
    subscribeAccount($this->owner->account);
});

test('the owner sees the wallet balance and auto top-up settings', function () {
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
            ->where('wallet.auto_top_up.threshold', 5)
            ->where('wallet.auto_top_up.amount', 25)
            ->where('wallet.auto_top_up.monthly_limit', 100)
            ->where('wallet.auto_top_up.threshold_formatted', '$5.00')
            ->where('wallet.auto_top_up.failed', true)
            ->where('wallet.top_up.presets', [10, 25, 50, 100])
            ->where('wallet.top_up.min', 10)
            ->where('wallet.top_up.max', 1000)
            ->where('wallet.can_fund', true)
            ->missing('balance')
        );
});

test('an account without a wallet starts at zero without a card', function () {
    $this->actingAs($this->owner)
        ->get(route('app.billing.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('wallet.balance', '$0.00')
            ->where('wallet.has_card', false)
            ->where('wallet.auto_top_up.enabled', false)
            ->where('wallet.auto_top_up.threshold', null)
        );
});

test('the balance tab loads the ledger newest first with signed amounts and the post it paid for', function () {
    $wallet = Wallet::factory()->withBalance(9_800_000)->create(['account_id' => $this->owner->account_id]);
    $post = Post::factory()->create(['workspace_id' => $this->owner->current_workspace_id]);

    WalletTransaction::factory()->create([
        'wallet_id' => $wallet->id,
        'type' => WalletTransactionType::TopUp,
        'operation' => null,
        'quantity' => 1,
        'unit_price_micros' => null,
        'amount_micros' => 10_000_000,
        'balance_after_micros' => 10_000_000,
        'created_at' => now()->subHour(),
    ]);
    WalletTransaction::factory()->create([
        'wallet_id' => $wallet->id,
        'operation' => WalletOperation::XPostCreateWithUrl,
        'amount_micros' => -200_000,
        'balance_after_micros' => 9_800_000,
        'chargeable_type' => 'post',
        'chargeable_id' => $post->id,
    ]);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index', ['tab' => 'balance']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tab', 'balance')
            ->missing('balance')
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->has('balance.data', 2)
                ->where('balance.data.0.type', 'charge')
                ->where('balance.data.0.operation', 'x.post.create_with_url')
                ->where('balance.data.0.amount', '-$0.20')
                ->where('balance.data.0.balance_after', '$9.80')
                ->where('balance.data.0.post_id', $post->id)
                ->has('balance.data.0.created_at')
                ->where('balance.data.1.type', 'top_up')
                ->where('balance.data.1.amount', '$10.00')
                ->where('balance.data.1.post_id', null)
            )
        );
});

test('an adjustment says whether it was a card refund, an undone refund, a chargeback or a manual change', function (int $amountMicros, array $meta, ?string $reason) {
    $wallet = Wallet::factory()->create(['account_id' => $this->owner->account_id]);
    WalletTransaction::factory()->create([
        'wallet_id' => $wallet->id,
        'type' => WalletTransactionType::Adjustment,
        'operation' => null,
        'unit_price_micros' => null,
        'amount_micros' => $amountMicros,
        'meta' => $meta,
    ]);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index', ['tab' => 'balance']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->where('balance.data.0.type', 'adjustment')
                ->where('balance.data.0.adjustment_reason', $reason)
            )
        );
})->with([
    'card refund' => [-10_000_000, [WalletTransaction::REFUNDED_PAYMENT_INTENT => 'pi_refunded'], 'card_refund'],
    'refund canceled' => [10_000_000, [WalletTransaction::REFUNDED_PAYMENT_INTENT => 'pi_refunded'], 'refund_canceled'],
    'chargeback' => [-10_000_000, [WalletTransaction::DISPUTED_PAYMENT_INTENT => 'pi_disputed'], 'chargeback'],
    'manual' => [5_000_000, [], null],
]);

test('a charge carries no adjustment reason', function () {
    $wallet = Wallet::factory()->create(['account_id' => $this->owner->account_id]);
    WalletTransaction::factory()->create(['wallet_id' => $wallet->id, 'meta' => [WalletTransaction::REFUNDED_PAYMENT_INTENT => 'pi_refunded']]);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index', ['tab' => 'balance']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->where('balance.data.0.type', 'charge')
                ->where('balance.data.0.adjustment_reason', null)
            )
        );
});

test('a charge whose post was deleted carries no post', function () {
    $wallet = Wallet::factory()->create(['account_id' => $this->owner->account_id]);
    $post = Post::factory()->create(['workspace_id' => $this->owner->current_workspace_id]);

    WalletTransaction::factory()->create([
        'wallet_id' => $wallet->id,
        'chargeable_type' => 'post',
        'chargeable_id' => $post->id,
    ]);
    $post->forceDelete();

    $this->actingAs($this->owner)
        ->get(route('app.billing.index', ['tab' => 'balance']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->where('balance.data.0.post_id', null)
            )
        );
});

test('another account\'s ledger never shows', function () {
    $stranger = Wallet::factory()->create();
    WalletTransaction::factory()->create(['wallet_id' => $stranger->id]);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index', ['tab' => 'balance']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload->has('balance.data', 0))
        );
});

test('self-hosted has no billing page and so no wallet', function () {
    config()->set('trypost.self_hosted', true);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index', ['tab' => 'balance']))
        ->assertRedirect(route('app.calendar'));
});

test('a member who is not the owner cannot see the balance', function () {
    $admin = workspaceMember($this->owner->currentWorkspace, 'admin');

    $this->actingAs($admin)
        ->get(route('app.billing.index', ['tab' => 'balance']))
        ->assertForbidden();
});

test('entries written in the same second page newest id first', function () {
    config()->set('app.pagination.default', 2);
    $wallet = Wallet::factory()->create(['account_id' => $this->owner->account_id]);
    $createdAt = now()->startOfSecond();
    [$low, $mid, $high] = collect(range(1, 3))->map(fn (): string => (string) Str::uuid7())->sort()->values()->all();

    foreach ([$mid, $low, $high] as $id) {
        WalletTransaction::factory()->create(['id' => $id, 'wallet_id' => $wallet->id, 'created_at' => $createdAt]);
    }

    $ids = collect([$high, $mid]);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index', ['tab' => 'balance']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->where('balance.data.0.id', $ids->get(0))
                ->where('balance.data.1.id', $ids->get(1))
            )
        );
});

test('a charge for a post in another workspace shows without a link', function () {
    $wallet = Wallet::factory()->create(['account_id' => $this->owner->account_id]);
    $otherWorkspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $post = Post::factory()->create(['workspace_id' => $otherWorkspace->id]);

    WalletTransaction::factory()->create([
        'wallet_id' => $wallet->id,
        'chargeable_type' => 'post',
        'chargeable_id' => $post->id,
    ]);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index', ['tab' => 'balance']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->where('balance.data.0.post_id', null)
            )
        );
});

test('opening billing without a wallet creates none', function () {
    $this->actingAs($this->owner)
        ->get(route('app.billing.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('wallet.balance', '$0.00'));

    $this->actingAs($this->owner)
        ->get(route('app.billing.index', ['tab' => 'balance']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload->has('balance.data', 0))
        );

    expect(Wallet::query()->where('account_id', $this->owner->account_id)->exists())->toBeFalse();
});

test('the billing page shows the owner\'s own wallet while working in another account\'s workspace', function () {
    Wallet::factory()->withBalance(9_800_000)->create(['account_id' => $this->owner->account_id]);
    $elsewhere = Workspace::factory()->create();
    subscribeAccount($elsewhere->account);
    $elsewhere->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $elsewhere->id]);

    $this->actingAs($this->owner->fresh())
        ->get(route('app.billing.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('wallet.balance', '$9.80'));
});

test('the billing page asks Stripe for no rate, even for an account billed in reais', function () {
    Invoice::factory()->inBrl(9900, 0.19)->create(['account_id' => $this->owner->account_id]);
    fakeStripeFxQuote();

    $this->actingAs($this->owner)
        ->get(route('app.billing.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->missing('wallet.top_up.brl_rate'));

    expect(stripeFxQuoteRequests())->toBeEmpty();
});

test('an account on the trial without a card cannot fund its wallet from the balance tab', function () {
    withoutStripeSubscription($this->owner->account, 'generic_trial');

    $this->actingAs($this->owner)
        ->get(route('app.billing.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('wallet.can_fund', false));
});
