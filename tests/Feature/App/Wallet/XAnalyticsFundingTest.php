<?php

declare(strict_types=1);

use App\Actions\Admin\Wallet\AdjustWallet;
use App\Actions\Analytics\QueueXFollowerReads;
use App\Actions\Wallet\CreditWalletTopUp;
use App\Enums\Wallet\Operation;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Jobs\Analytics\QueueXFollowerReadsAfterCredit;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Jobs\Wallet\IssueWalletTopUpInvoice;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Wallet\Micros;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

function todaysFollowerSnapshot(SocialAccount $channel): AnalyticsAccountDailySnapshot
{
    return AnalyticsAccountDailySnapshot::factory()->create([
        ...AnalyticsAccountDailySnapshot::providerIdentityFor($channel),
        'social_account_id' => $channel->id,
        'social_account_key' => $channel->id,
        'platform' => $channel->platform,
        'date' => now('UTC')->toDateString(),
    ]);
}

beforeEach(function (): void {
    Queue::fake([
        BootstrapAccountAnalytics::class,
        CollectAccountDailySnapshot::class,
        QueueXFollowerReadsAfterCredit::class,
        CheckWalletBalance::class,
        IssueWalletTopUpInvoice::class,
    ]);

    $this->owner = workspaceOwner();
    $this->workspace = $this->owner->currentWorkspace;
    $this->account = $this->workspace->account;
    subscribeAccount($this->account);
    $this->channel = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
});

test('turning Insights on with enough balance reads the followers once right away', function () {
    setWalletBalanceThroughLedger($this->account->wallet, Operation::XUserRead->priceMicros());

    $this->actingAs($this->owner)
        ->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => true])
        ->assertNoContent();

    Queue::assertPushedTimes(CollectAccountDailySnapshot::class, 1);
    Queue::assertPushed(CollectAccountDailySnapshot::class, fn (CollectAccountDailySnapshot $job): bool => $job->socialAccountId === $this->channel->id
        && $job->observationDate === now('UTC')->toDateString());
});

test('turning Insights on again the same day reads nothing when today\'s followers are already read', function () {
    setWalletBalanceThroughLedger($this->account->wallet, Micros::fromDollars(10));
    todaysFollowerSnapshot($this->channel);

    $this->actingAs($this->owner)
        ->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => true])
        ->assertNoContent();

    Queue::assertNotPushed(CollectAccountDailySnapshot::class);
});

test('turning Insights on with a balance short of one read reads nothing', function () {
    setWalletBalanceThroughLedger($this->account->wallet, Operation::XUserRead->priceMicros() - 1);

    $this->actingAs($this->owner)
        ->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => true])
        ->assertNoContent();

    expect($this->channel->fresh()->x_analytics_enabled_at)->not->toBeNull();
    Queue::assertNotPushed(CollectAccountDailySnapshot::class);
});

test('turning Insights off reads nothing', function () {
    setWalletBalanceThroughLedger($this->account->wallet, Micros::fromDollars(10));
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();

    $this->actingAs($this->owner)
        ->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => false])
        ->assertNoContent();

    Queue::assertNotPushed(CollectAccountDailySnapshot::class);
});

test('insights and settings tell the owner the balance does not cover the X reads', function (string $route) {
    $this->actingAs($this->owner)
        ->get(route($route, $this->channel))
        ->assertInertia(fn ($page) => $page
            ->where('xReadsUnfunded', true)
            ->where('walletStatus.can_top_up', true)
            ->where('walletStatus.needs_subscription', false));

    setWalletBalanceThroughLedger($this->account->wallet, Operation::XUserRead->priceMicros());

    $this->actingAs($this->owner)
        ->get(route($route, $this->channel))
        ->assertInertia(fn ($page) => $page->where('xReadsUnfunded', false));
})->with(['app.channels.insights', 'app.channels.settings']);

test('insights names the owner to a member when the balance does not cover the X reads', function () {
    $member = workspaceMember($this->workspace);
    $member->update(['current_workspace_id' => $this->workspace->id]);

    $this->actingAs($member)
        ->get(route('app.channels.insights', $this->channel))
        ->assertInertia(fn ($page) => $page
            ->where('xReadsUnfunded', true)
            ->where('walletStatus.can_top_up', false)
            ->where('walletStatus.needs_subscription', false)
            ->where('walletStatus.owner_name', $this->owner->name));
});

test('insights asks an owner without a subscription to subscribe', function () {
    putOnGenericTrial($this->account);

    $this->actingAs($this->owner)
        ->get(route('app.channels.insights', $this->channel))
        ->assertInertia(fn ($page) => $page
            ->where('xReadsUnfunded', true)
            ->where('walletStatus.can_top_up', false)
            ->where('walletStatus.needs_subscription', true));
});

test('insights warns about nothing with wallet billing off', function () {
    config()->set('trypost.wallet.enabled', false);

    $this->actingAs($this->owner)
        ->get(route('app.channels.insights', $this->channel))
        ->assertInertia(fn ($page) => $page
            ->where('xReadsUnfunded', false)
            ->where('walletStatus', null));
});

test('a channel of another network is never short of X reads', function () {
    $bluesky = SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->owner)
        ->get(route('app.channels.insights', $bluesky))
        ->assertInertia(fn ($page) => $page->where('xReadsUnfunded', false));
});

test('money landing in the wallet queues the follower reads once for a burst of credits', function (Closure $credit) {
    $credit($this);
    $credit($this);

    Queue::assertPushedTimes(QueueXFollowerReadsAfterCredit::class, 1);
    Queue::assertPushed(QueueXFollowerReadsAfterCredit::class, fn (QueueXFollowerReadsAfterCredit $job): bool => $job->accountId === $this->account->id);
})->with([
    'top-up' => [function ($test): void {
        Mail::fake();
        app(CreditWalletTopUp::class)->forStripePayment([
            'trypost_wallet_account_id' => $test->account->id,
            'trypost_wallet_amount_micros' => '25000000',
            'trypost_wallet_type' => 'top_up',
            'trypost_wallet_actor_id' => $test->owner->id,
            'trypost_wallet_payment_currency' => 'usd',
            'trypost_wallet_payment_amount' => '2500',
        ], 'pi_'.Str::random(10), null);
    }],
    'admin credit' => [function ($test): void {
        app(AdjustWallet::class)->execute(User::factory()->create(), $test->account, Micros::fromDollars(5), 'Goodwill', (string) Str::uuid());
    }],
]);

test('an admin debit queues no follower read', function () {
    setWalletBalanceThroughLedger($this->account->wallet, Micros::fromDollars(10));

    app(AdjustWallet::class)->execute(User::factory()->create(), $this->account, -Micros::fromDollars(5), 'Refund', (string) Str::uuid());

    Queue::assertNotPushed(QueueXFollowerReadsAfterCredit::class);
});

test('after a credit, each X channel with Insights on and no read today gets one follower read', function () {
    setWalletBalanceThroughLedger($this->account->wallet, Micros::fromDollars(10));
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();
    $readToday = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id, 'x_analytics_enabled_at' => now()]);
    todaysFollowerSnapshot($readToday);
    $insightsOff = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    $bluesky = SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->workspace->id]);
    $otherWorkspace = Workspace::factory()->create(['account_id' => $this->account->id, 'user_id' => $this->owner->id]);
    $secondWorkspaceChannel = SocialAccount::factory()->x()->create(['workspace_id' => $otherWorkspace->id, 'x_analytics_enabled_at' => now()]);
    $otherAccountChannel = SocialAccount::factory()->x()->create(['x_analytics_enabled_at' => now()]);
    fundWalletThroughLedger($otherAccountChannel->workspace->account->wallet, Micros::fromDollars(10));
    Queue::fake([CollectAccountDailySnapshot::class]);

    app()->call([new QueueXFollowerReadsAfterCredit($this->account->id), 'handle']);

    $readChannels = Queue::pushed(CollectAccountDailySnapshot::class)->map(fn (CollectAccountDailySnapshot $job): string => $job->socialAccountId)->sort()->values()->all();

    expect($readChannels)->toBe(collect([$this->channel->id, $secondWorkspaceChannel->id])->sort()->values()->all())
        ->and($readChannels)->not->toContain($readToday->id, $insightsOff->id, $bluesky->id, $otherAccountChannel->id);
});

test('after a credit that still does not cover one read, nothing is read', function () {
    setWalletBalanceThroughLedger($this->account->wallet, Operation::XUserRead->priceMicros() - 1);
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();

    app(QueueXFollowerReads::class)->forAccount($this->account);

    Queue::assertNotPushed(CollectAccountDailySnapshot::class);
});

test('a credit reads nothing with wallet billing off', function () {
    setWalletBalanceThroughLedger($this->account->wallet, Micros::fromDollars(10));
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();
    config()->set('trypost.wallet.enabled', false);

    app(QueueXFollowerReads::class)->forAccount($this->account);

    Queue::assertNotPushed(CollectAccountDailySnapshot::class);
});
