<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyChannelCount;
use App\Actions\Billing\ReserveChannels;
use App\Enums\Plan\Slug;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Jobs\Billing\ShrinkChannelQuantity;
use App\Models\Plan;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Admin\Impersonation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Stripe\Exception\ApiConnectionException;

beforeEach(function (): void {
    config(['trypost.self_hosted' => false]);

    $this->owner = User::factory()->create();
    $this->account = $this->owner->account;
    $this->account->update([
        'owner_id' => $this->owner->id,
        'plan_id' => Plan::where('slug', Slug::Channels)->value('id'),
    ]);
    subscribeAccount($this->account, ['quantity' => 5]);
    $workspace = Workspace::factory()->create(['account_id' => $this->account->id]);
    SocialAccount::factory()->count(5)->create(['workspace_id' => $workspace->id]);
});

test('the channels are stored while no other connection of the account can count them', function (): void {
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once();

    $lockedDuringConnect = app(ReserveChannels::class)->execute(
        $this->account->fresh(),
        $this->owner,
        fn (): int => 1,
        true,
        fn (): bool => ! Cache::lock(ReserveChannels::lockKey($this->account->id), 5)->get(),
    );

    expect($lockedDuringConnect)->toBeTrue();
});

test('the new channels are counted while no other connection of the account can store one', function (): void {
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');
    $countedUnderLock = null;

    app(ReserveChannels::class)->execute(
        $this->account->fresh(),
        $this->owner,
        function () use (&$countedUnderLock): int {
            $countedUnderLock = ! Cache::lock(ReserveChannels::lockKey($this->account->id), 5)->get();

            return 0;
        },
        true,
        fn (): bool => true,
    );

    expect($countedUnderLock)->toBeTrue();
});

test('a telegram code counts its channel while no other connection of the account can store one', function (): void {
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');
    $countedUnderLock = null;

    app(ReserveChannels::class)->withoutUser(
        $this->account->fresh(),
        function () use (&$countedUnderLock): int {
            $countedUnderLock = ! Cache::lock(ReserveChannels::lockKey($this->account->id), 5)->get();

            return 0;
        },
        fn (): bool => true,
    );

    expect($countedUnderLock)->toBeTrue();
});

test('a connection that fails after the charge gives the channel back', function (): void {
    Queue::fake([ShrinkChannelQuantity::class]);
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once();

    expect(fn () => app(ReserveChannels::class)->execute(
        $this->account->fresh(),
        $this->owner,
        fn (): int => 1,
        true,
        fn () => throw new RuntimeException('network refused'),
    ))->toThrow(RuntimeException::class, 'network refused');

    Queue::assertPushed(ShrinkChannelQuantity::class, fn (ShrinkChannelQuantity $job): bool => $job->accountId === $this->account->id);
});

test('a charge Stripe stops answering midway gives the channel back, in case the quantity went up', function (): void {
    Queue::fake([ShrinkChannelQuantity::class]);
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once()
        ->andThrow(new ApiConnectionException('Could not connect to Stripe.'));

    expect(fn () => app(ReserveChannels::class)->execute(
        $this->account->fresh(),
        $this->owner,
        fn (): int => 1,
        true,
        fn (): bool => true,
    ))->toThrow(ApiConnectionException::class);

    Queue::assertPushed(ShrinkChannelQuantity::class, fn (ShrinkChannelQuantity $job): bool => $job->accountId === $this->account->id);
});

test('a refused charge queues nothing to give back', function (): void {
    Queue::fake([ShrinkChannelQuantity::class]);
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once()
        ->andThrow(ChannelChargeRefused::chargeRefused());

    expect(fn () => app(ReserveChannels::class)->execute(
        $this->account->fresh(),
        $this->owner,
        fn (): int => 1,
        true,
        fn (): bool => true,
    ))->toThrow(ChannelChargeRefused::class);

    Queue::assertNotPushed(ShrinkChannelQuantity::class);
});

test('a free channel that fails to connect leaves Stripe alone', function (): void {
    Queue::fake([ShrinkChannelQuantity::class]);
    $this->account->socialAccounts()->first()->delete();
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    expect(fn () => app(ReserveChannels::class)->execute(
        $this->account->fresh(),
        $this->owner,
        fn (): int => 1,
        false,
        fn () => throw new RuntimeException('network refused'),
    ))->toThrow(RuntimeException::class);

    Queue::assertNotPushed(ShrinkChannelQuantity::class);
});

test('an admin impersonating the owner cannot charge the card', function (): void {
    session([Impersonation::SESSION_KEY => admin()->id]);
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    expect(fn () => app(ReserveChannels::class)->execute($this->account->fresh(), $this->owner, fn (): int => 1, true, fn (): bool => true))
        ->toThrow(ChannelChargeRefused::class, __('billing.channels.errors.owner_must_add', ['owner' => $this->owner->name]));
});
