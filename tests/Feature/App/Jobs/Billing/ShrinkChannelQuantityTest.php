<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyChannelCount;
use App\Actions\Billing\ReserveChannels;
use App\Actions\Workspace\PurgeWorkspace;
use App\Enums\Plan\Slug;
use App\Jobs\Billing\ShrinkChannelQuantity;
use App\Models\Account;
use App\Models\Plan;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    config(['trypost.self_hosted' => false]);
});

function shrinkingAccount(Slug $slug, int $channels, int $quantity): Account
{
    $account = Account::factory()->create(['plan_id' => Plan::where('slug', $slug)->value('id')]);
    subscribeAccount($account, ['quantity' => $quantity]);
    $workspace = Workspace::factory()->create(['account_id' => $account->id]);
    SocialAccount::factory()->count($channels)->create(['workspace_id' => $workspace->id]);

    return $account->fresh();
}

test('the subscription follows the channels left', function (): void {
    $account = shrinkingAccount(Slug::Channels, 7, quantity: 9);
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once()
        ->withArgs(fn (Account $charged, int $channels): bool => $charged->is($account) && $channels === 7);

    (new ShrinkChannelQuantity($account->id))->handle(app(ApplyChannelCount::class));
});

test('a shrink waits while channels are being reserved, so it never lowers one just paid for', function (): void {
    $account = shrinkingAccount(Slug::Channels, 7, quantity: 9);
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');
    $reservation = Cache::lock(ReserveChannels::lockKey($account->id), 60);
    $reservation->get();

    $job = (new ShrinkChannelQuantity($account->id))->withFakeQueueInteractions();
    $job->handle(app(ApplyChannelCount::class));

    $job->assertReleased(ShrinkChannelQuantity::RETRY_SECONDS);
    $reservation->release();
});

test('a shrink released while channels are reserved keeps being retried past the single try of its queue', function (): void {
    $job = new ShrinkChannelQuantity('account-id');

    expect($job->retryUntil()->isAfter(now()->addMinutes(ShrinkChannelQuantity::RETRY_MINUTES - 1)))->toBeTrue();
});

test('a shrink that Stripe refuses fails at once instead of calling Stripe again until its retry window ends', function (): void {
    expect((new ShrinkChannelQuantity('account-id'))->maxExceptions)->toBe(1);
});

test('a charge that fails to connect lowers the quantity after the reservation is released', function (): void {
    $owner = workspaceOwner();
    $owner->account->update(['plan_id' => Plan::where('slug', Slug::Channels)->value('id')]);
    subscribeAccount($owner->account, ['quantity' => 6]);
    SocialAccount::factory()->count(6)->create(['workspace_id' => $owner->current_workspace_id]);
    $applied = [];
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->twice()
        ->andReturnUsing(function (Account $account, int $channels) use (&$applied): void {
            $applied[] = $channels;
            $account->subscription()->update(['quantity' => $channels]);
        });

    expect(fn () => app(ReserveChannels::class)->execute($owner->account, $owner, fn (): int => 1, true, fn () => throw new RuntimeException('connect failed')))
        ->toThrow(RuntimeException::class);

    expect($applied)->toBe([7, 6]);
});

test('nothing changes when the subscription already matches', function (): void {
    $account = shrinkingAccount(Slug::Channels, 7, quantity: 7);
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    (new ShrinkChannelQuantity($account->id))->handle(app(ApplyChannelCount::class));
});

test('a legacy plan has no quantity to lower', function (): void {
    $account = shrinkingAccount(Slug::Socials, 3, quantity: 1);
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    (new ShrinkChannelQuantity($account->id))->handle(app(ApplyChannelCount::class));
});

test('disconnecting a channel queues the shrink for its account', function (): void {
    Queue::fake([ShrinkChannelQuantity::class]);
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $owner->id, 'account_id' => $owner->account_id]);
    $workspace->members()->attach($owner->id, membershipPivot('admin'));
    $owner->update(['current_workspace_id' => $workspace->id]);
    $channel = SocialAccount::factory()->create(['workspace_id' => $workspace->id]);

    $this->actingAs($owner)->delete(route('app.channels.disconnect', $channel))->assertRedirect();

    Queue::assertPushed(ShrinkChannelQuantity::class, fn (ShrinkChannelQuantity $job): bool => $job->accountId === $owner->account_id);
});

test('purging a workspace queues the shrink for its account', function (): void {
    Queue::fake([ShrinkChannelQuantity::class]);
    $workspace = Workspace::factory()->create();

    PurgeWorkspace::execute($workspace);

    Queue::assertPushed(ShrinkChannelQuantity::class, fn (ShrinkChannelQuantity $job): bool => $job->accountId === $workspace->account_id);
});

test('a self-hosted install never queues a shrink', function (): void {
    config(['trypost.self_hosted' => true]);
    Queue::fake();

    ShrinkChannelQuantity::queueFor(shrinkingAccount(Slug::Channels, 2, quantity: 5)->id);

    Queue::assertNotPushed(ShrinkChannelQuantity::class);
});

test('an account deleted before the shrink runs changes nothing', function (): void {
    $account = shrinkingAccount(Slug::Channels, 2, quantity: 5);
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');
    $id = $account->id;
    $account->subscriptions()->delete();
    $account->workspaces()->each(fn (Workspace $workspace) => $workspace->socialAccounts()->delete());
    Account::query()->whereKey($id)->delete();

    (new ShrinkChannelQuantity($id))->handle(app(ApplyChannelCount::class));
});

test('a channel removed while a shrink runs queues another, so the quantity ends on what is left', function (): void {
    config(['queue.default' => 'sync']);
    $account = shrinkingAccount(Slug::Channels, 7, quantity: 9);
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once()
        ->andReturnUsing(function () use ($account): void {
            Queue::fake([ShrinkChannelQuantity::class]);
            ShrinkChannelQuantity::queueFor($account->id);
        });

    ShrinkChannelQuantity::queueFor($account->id);

    Queue::assertPushed(ShrinkChannelQuantity::class, 1);
});

test('a shrink that gives up reports the account whose subscription still bills the removed channels', function (): void {
    Log::spy();

    (new ShrinkChannelQuantity('account-id'))->failed(new RuntimeException('Stripe is down.'));

    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => data_get($context, 'account_id') === 'account-id'
        && data_get($context, 'error') === 'Stripe is down.');
});
