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

beforeEach(function () {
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

test('the channels are stored while no other connection of the account can count them', function () {
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once();

    $lockedDuringConnect = app(ReserveChannels::class)->execute(
        $this->account->fresh(),
        $this->owner,
        1,
        true,
        fn (): bool => ! Cache::lock("channel_reservation:{$this->account->id}", 5)->get(),
    );

    expect($lockedDuringConnect)->toBeTrue();
});

test('a connection that fails after the charge gives the channel back', function () {
    Queue::fake([ShrinkChannelQuantity::class]);
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once();

    expect(fn () => app(ReserveChannels::class)->execute(
        $this->account->fresh(),
        $this->owner,
        1,
        true,
        fn () => throw new RuntimeException('network refused'),
    ))->toThrow(RuntimeException::class, 'network refused');

    Queue::assertPushed(ShrinkChannelQuantity::class, fn (ShrinkChannelQuantity $job): bool => $job->accountId === $this->account->id);
});

test('a free channel that fails to connect leaves Stripe alone', function () {
    Queue::fake([ShrinkChannelQuantity::class]);
    $this->account->socialAccounts()->first()->delete();
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    expect(fn () => app(ReserveChannels::class)->execute(
        $this->account->fresh(),
        $this->owner,
        1,
        false,
        fn () => throw new RuntimeException('network refused'),
    ))->toThrow(RuntimeException::class);

    Queue::assertNotPushed(ShrinkChannelQuantity::class);
});

test('an admin impersonating the owner cannot charge the card', function () {
    session([Impersonation::SESSION_KEY => admin()->id]);
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    expect(fn () => app(ReserveChannels::class)->execute($this->account->fresh(), $this->owner, 1, true, fn (): bool => true))
        ->toThrow(ChannelChargeRefused::class, __('billing.channels.errors.owner_must_add', ['owner' => $this->owner->name]));
});
