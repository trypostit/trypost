<?php

declare(strict_types=1);

use App\Actions\Admin\Wallet\AdjustWallet;
use App\Actions\Analytics\QueueXReads;
use App\Actions\Wallet\CreditWalletTopUp;
use App\Actions\Wallet\ReverseWalletTopUp;
use App\Enums\Analytics\SyncCollector;
use App\Enums\Analytics\SyncStatus;
use App\Enums\SocialAccount\Status;
use App\Enums\Wallet\Operation;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Jobs\Analytics\QueueXReadsAfterCredit;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\Account;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsSyncState;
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

/** @return array<string, string> */
function insightsTopUpMetadata(Account $account, string $type): array
{
    return [
        'trypost_wallet_account_id' => $account->id,
        'trypost_wallet_amount_micros' => '25000000',
        'trypost_wallet_type' => $type,
        'trypost_wallet_actor_id' => $account->owner_id,
        'trypost_wallet_payment_currency' => 'usd',
        'trypost_wallet_payment_amount' => '2500',
    ];
}

beforeEach(function (): void {
    Queue::fake([
        BootstrapAccountAnalytics::class,
        CollectAccountDailySnapshot::class,
        QueueXReadsAfterCredit::class,
        CheckWalletBalance::class,
    ]);

    $this->owner = workspaceOwner();
    $this->workspace = $this->owner->currentWorkspace;
    $this->account = $this->workspace->account;
    subscribeAccount($this->account);
    $this->channel = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
});

test('turning Insights on with enough balance reads the followers once right away', function (): void {
    setWalletBalanceThroughLedger($this->account->wallet, Operation::XUserRead->priceMicros());

    $this->actingAs($this->owner)
        ->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => true])
        ->assertNoContent();

    Queue::assertPushedTimes(CollectAccountDailySnapshot::class, 1);
    Queue::assertPushed(CollectAccountDailySnapshot::class, fn (CollectAccountDailySnapshot $job): bool => $job->socialAccountId === $this->channel->id
        && $job->observationDate === now('UTC')->toDateString());
});

test('turning Insights on again the same day reads nothing when today\'s followers are already read', function (): void {
    setWalletBalanceThroughLedger($this->account->wallet, Micros::fromDollars(10));
    todaysFollowerSnapshot($this->channel);

    $this->actingAs($this->owner)
        ->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => true])
        ->assertNoContent();

    Queue::assertNotPushed(CollectAccountDailySnapshot::class);
});

test('turning Insights on with a balance short of one read reads nothing', function (): void {
    setWalletBalanceThroughLedger($this->account->wallet, Operation::XUserRead->priceMicros() - 1);

    $this->actingAs($this->owner)
        ->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => true])
        ->assertNoContent();

    expect($this->channel->fresh()->x_analytics_enabled_at)->not->toBeNull();
    Queue::assertNotPushed(CollectAccountDailySnapshot::class);
});

test('turning Insights off reads nothing', function (): void {
    setWalletBalanceThroughLedger($this->account->wallet, Micros::fromDollars(10));
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();

    $this->actingAs($this->owner)
        ->putJson(route('app.channels.x-analytics.update', $this->channel), ['enabled' => false])
        ->assertNoContent();

    Queue::assertNotPushed(CollectAccountDailySnapshot::class);
});

test('insights and settings tell the owner the balance does not cover the X reads', function (string $route, bool $imported, int $neededMicros): void {
    if ($imported) {
        AnalyticsSyncState::factory()->forAccount($this->channel)->create([
            'collector' => SyncCollector::PublicationBackfill,
            'status' => SyncStatus::Complete,
        ]);
    }

    setWalletBalanceThroughLedger($this->account->wallet, $neededMicros - 1);

    $this->actingAs($this->owner)
        ->get(route($route, $this->channel))
        ->assertInertia(fn ($page) => $page
            ->where('xReadsUnfunded', true)
            ->where('walletStatus.can_top_up', true)
            ->where('walletStatus.needs_subscription', false));

    setWalletBalanceThroughLedger($this->account->wallet->refresh(), $neededMicros);

    $this->actingAs($this->owner)
        ->get(route($route, $this->channel))
        ->assertInertia(fn ($page) => $page->where('xReadsUnfunded', false));
})->with(['app.channels.insights', 'app.channels.settings'])->with([
    'import pending' => [false, Operation::XPostRead->costMicros(5)],
    'import done' => [true, Operation::XUserRead->priceMicros()],
]);

test('insights names the owner to a member when the balance does not cover the X reads', function (): void {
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

test('insights asks an owner without a subscription to subscribe', function (): void {
    putOnGenericTrial($this->account);

    $this->actingAs($this->owner)
        ->get(route('app.channels.insights', $this->channel))
        ->assertInertia(fn ($page) => $page
            ->where('xReadsUnfunded', true)
            ->where('walletStatus.can_top_up', false)
            ->where('walletStatus.needs_subscription', true));
});

test('insights warns about nothing with wallet billing off', function (): void {
    config()->set('trypost.wallet.enabled', false);

    $this->actingAs($this->owner)
        ->get(route('app.channels.insights', $this->channel))
        ->assertInertia(fn ($page) => $page
            ->where('xReadsUnfunded', false)
            ->where('walletStatus', null));
});

test('a channel of another network is never short of X reads', function (): void {
    $bluesky = SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->owner)
        ->get(route('app.channels.insights', $bluesky))
        ->assertInertia(fn ($page) => $page->where('xReadsUnfunded', false));
});

test('money landing in the wallet queues the X reads once for a burst of credits', function (Closure $credit): void {
    $credit($this);
    $credit($this);

    Queue::assertPushedTimes(QueueXReadsAfterCredit::class, 1);
    Queue::assertPushed(QueueXReadsAfterCredit::class, fn (QueueXReadsAfterCredit $job): bool => $job->accountId === $this->account->id);
})->with([
    'top-up' => [function ($test): void {
        Mail::fake();
        app(CreditWalletTopUp::class)->forStripePayment(insightsTopUpMetadata($test->account, 'top_up'), 'pi_'.Str::random(10), null);
    }],
    'auto top-up' => [function ($test): void {
        Mail::fake();
        app(CreditWalletTopUp::class)->forStripePayment(insightsTopUpMetadata($test->account, 'auto_top_up'), 'pi_'.Str::random(10), null);
    }],
    'admin credit' => [function ($test): void {
        app(AdjustWallet::class)->execute(User::factory()->create(), $test->account, Micros::fromDollars(5), 'Goodwill', (string) Str::uuid());
    }],
]);

test('an admin debit queues no X read', function (): void {
    setWalletBalanceThroughLedger($this->account->wallet, Micros::fromDollars(10));

    app(AdjustWallet::class)->execute(User::factory()->create(), $this->account, -Micros::fromDollars(5), 'Refund', (string) Str::uuid());

    Queue::assertNotPushed(QueueXReadsAfterCredit::class);
});

test('after a credit, each X channel with Insights on and no read today gets one follower read and its import', function (): void {
    setWalletBalanceThroughLedger($this->account->wallet, Micros::fromDollars(10));
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();
    $readToday = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id, 'x_analytics_enabled_at' => now()]);
    todaysFollowerSnapshot($readToday);
    $expired = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id, 'x_analytics_enabled_at' => now(), 'status' => Status::TokenExpired]);
    $insightsOff = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    $bluesky = SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->workspace->id]);
    $otherWorkspace = Workspace::factory()->create(['account_id' => $this->account->id, 'user_id' => $this->owner->id]);
    $secondWorkspaceChannel = SocialAccount::factory()->x()->create(['workspace_id' => $otherWorkspace->id, 'x_analytics_enabled_at' => now()]);
    $otherAccountChannel = SocialAccount::factory()->x()->create(['x_analytics_enabled_at' => now()]);
    fundWalletThroughLedger($otherAccountChannel->workspace->account->wallet, Micros::fromDollars(10));
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);

    app()->call([new QueueXReadsAfterCredit($this->account->id), 'handle']);

    $importedChannels = Queue::pushed(BootstrapAccountAnalytics::class)->map(fn (BootstrapAccountAnalytics $job): string => $job->socialAccountId)->sort()->values()->all();
    $readChannels = Queue::pushed(CollectAccountDailySnapshot::class)->map(fn (CollectAccountDailySnapshot $job): string => $job->socialAccountId)->sort()->values()->all();

    expect($readChannels)->toBe(collect([$this->channel->id, $secondWorkspaceChannel->id])->sort()->values()->all())
        ->and($importedChannels)->toBe(collect([$this->channel->id, $readToday->id, $secondWorkspaceChannel->id])->sort()->values()->all())
        ->and($readChannels)->not->toContain($readToday->id, $expired->id, $insightsOff->id, $bluesky->id, $otherAccountChannel->id);
});

test('after a credit that still does not cover one read, nothing is read', function (): void {
    setWalletBalanceThroughLedger($this->account->wallet, Operation::XUserRead->priceMicros() - 1);
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();

    app(QueueXReads::class)->forAccount($this->account);

    Queue::assertNotPushed(CollectAccountDailySnapshot::class);
});

test('a credit reads nothing with wallet billing off', function (): void {
    setWalletBalanceThroughLedger($this->account->wallet, Micros::fromDollars(10));
    $this->channel->forceFill(['x_analytics_enabled_at' => now()])->save();
    config()->set('trypost.wallet.enabled', false);

    app(QueueXReads::class)->forAccount($this->account);

    Queue::assertNotPushed(CollectAccountDailySnapshot::class);
});

test('a card refund that failed queues the X reads once, and the refund itself queues none', function (): void {
    Mail::fake();
    $metadata = insightsTopUpMetadata($this->account, 'top_up');
    app(CreditWalletTopUp::class)->forStripePayment($metadata, 'pi_refunded', null);
    Queue::fake([QueueXReadsAfterCredit::class, CheckWalletBalance::class]);
    $reverse = app(ReverseWalletTopUp::class);

    $reverse->forCardRefund($metadata, 'pi_refunded', 2500, 2500);

    Queue::assertNotPushed(QueueXReadsAfterCredit::class);

    $reverse->restoreUndoneCardRefund($metadata, 'pi_refunded', 're_failed', 0, 2500);
    $reverse->restoreUndoneCardRefund($metadata, 'pi_refunded', 're_failed', 0, 2500);

    Queue::assertPushedTimes(QueueXReadsAfterCredit::class, 1);
});
