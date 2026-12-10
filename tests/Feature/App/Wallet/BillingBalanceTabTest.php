<?php

declare(strict_types=1);

use App\Enums\Billing\Currency;
use App\Enums\Wallet\WalletOperation;
use App\Enums\Wallet\WalletTransactionType;
use App\Models\Invoice;
use App\Models\Post;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Workspace;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;
use Inertia\Testing\AssertableInertia;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

function fakeBillingFxQuote(?float $usdBrlRate): object
{
    config(['cashier.secret' => 'sk_test_fake']);

    $client = new class($usdBrlRate) implements ClientInterface
    {
        /** @var list<string> */
        public array $paths = [];

        public function __construct(public ?float $usdBrlRate) {}

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
        {
            $this->paths[] = Uri::of($absUrl)->path();

            return stripeFxQuoteResponse($this->usdBrlRate);
        }
    };

    ApiRequestor::setHttpClient($client);

    return $client;
}

afterEach(fn () => ApiRequestor::setHttpClient(null));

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

test('an account billed in reais gets the rate its top-ups are charged at, read from its invoice', function () {
    Invoice::factory()->inBrl(9900, 0.19)->create(['account_id' => $this->owner->account_id]);
    $stripe = fakeBillingFxQuote(5.4321);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('wallet.top_up.brl_rate', 5.4321));

    expect($stripe->paths)->toBe(['v1/fx_quotes']);
});

test('an account billed in dollars, or in reais without a rate, gets no rate', function (Currency $currency, ?float $usdBrlRate) {
    Invoice::factory()->create(['account_id' => $this->owner->account_id, 'currency' => $currency]);
    fakeBillingFxQuote($usdBrlRate);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('wallet.top_up.brl_rate', null));
})->with([
    'dollars' => [Currency::Usd, 5.4321],
    'reais without a rate' => [Currency::Brl, null],
]);
