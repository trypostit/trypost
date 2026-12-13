<?php

declare(strict_types=1);

use App\Actions\Wallet\RecordWalletEntry;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->owner = workspaceOwner(['name' => 'Ana Owner']);
    subscribeAccount($this->owner->account);
    $this->workspace = $this->owner->currentWorkspace;
});

test('the owner gets the balance and may fund it', function () {
    Wallet::factory()->withBalance(10_000)->create(['account_id' => $this->owner->account_id]);
    SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->owner)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('walletStatus', [
                'balance_micros' => 10_000,
                'can_top_up' => true,
                'needs_subscription' => false,
                'owner_name' => 'Ana Owner',
                'shows_empty_banner' => true,
            ])
        );
});

test('a member sees the balance and who can fund it', function () {
    Wallet::factory()->withBalance(120_000)->create(['account_id' => $this->owner->account_id]);
    $member = workspaceMember($this->workspace, 'admin');

    $this->actingAs($member)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('walletStatus.can_top_up', false)
            ->where('walletStatus.owner_name', 'Ana Owner')
            ->where('walletStatus.shows_empty_banner', false)
        );
});

test('an owner without an active subscription cannot fund the wallet and is told to subscribe', function () {
    putOnGenericTrial($this->owner->account);

    $this->actingAs($this->owner)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('walletStatus.can_top_up', false)
            ->where('walletStatus.needs_subscription', true)
        );
});

test('a member of an account without an active subscription is not told to subscribe', function () {
    putOnGenericTrial($this->owner->account);
    $member = workspaceMember($this->workspace, 'admin');

    $this->actingAs($member)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('walletStatus.can_top_up', false)
            ->where('walletStatus.needs_subscription', false)
        );
});

test('a page of an account whose wallet was never created fails instead of making one up', function () {
    Wallet::query()->delete();

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($this->owner)->get(route('app.calendar')))->toThrow(ErrorException::class);

    expect(Wallet::query()->count())->toBe(0);
});

test('an X channel in another workspace of the account does not count for this one', function () {
    $other = $this->workspace->replicate()->fill(['name' => 'Other']);
    $other->save();
    SocialAccount::factory()->x()->create(['workspace_id' => $other->id]);

    $this->actingAs($this->owner)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('walletStatus.shows_empty_banner', false));
});

test('a balance that covers a plain X post shows no empty-wallet banner', function () {
    Wallet::factory()->withBalance(Operation::XPostCreate->priceMicros())->create(['account_id' => $this->owner->account_id]);
    SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->owner)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('walletStatus.shows_empty_banner', false));
});

test('the billing page never shows the empty-wallet banner', function () {
    SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->owner)
        ->get(route('app.billing.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('walletStatus.shows_empty_banner', false));
});

test('a ledger write shows the new balance on the next page', function () {
    $wallet = Wallet::factory()->withBalance(120_000)->create(['account_id' => $this->owner->account_id]);

    $this->actingAs($this->owner)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('walletStatus.balance_micros', 120_000));

    DB::transaction(fn () => app(RecordWalletEntry::class)->execute($wallet, TransactionType::TopUp, 10_000_000));

    $this->actingAs($this->owner->fresh())
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('walletStatus.balance_micros', 10_120_000));
});

test('there is no wallet status with the wallet off or without a workspace', function (Closure $setup) {
    $user = $setup($this->owner);

    $this->actingAs($user)
        ->get(route('app.profile.edit'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('walletStatus', null));
})->with([
    'wallet off' => [function (User $owner): User {
        config()->set('trypost.wallet.enabled', false);

        return $owner;
    }],
    'no workspace' => [fn (): User => User::factory()->create()],
]);
