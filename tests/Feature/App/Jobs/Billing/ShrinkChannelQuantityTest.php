<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyChannelCount;
use App\Actions\Workspace\PurgeWorkspace;
use App\Enums\Plan\Slug;
use App\Jobs\Billing\ShrinkChannelQuantity;
use App\Models\Account;
use App\Models\Plan;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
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

test('the subscription follows the channels left', function () {
    $account = shrinkingAccount(Slug::Channels, 7, quantity: 9);
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once()
        ->withArgs(fn (Account $charged, int $channels): bool => $charged->is($account) && $channels === 7);

    (new ShrinkChannelQuantity($account->id))->handle(app(ApplyChannelCount::class));
});

test('nothing changes when the subscription already matches', function () {
    $account = shrinkingAccount(Slug::Channels, 7, quantity: 7);
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    (new ShrinkChannelQuantity($account->id))->handle(app(ApplyChannelCount::class));
});

test('a legacy plan has no quantity to lower', function () {
    $account = shrinkingAccount(Slug::Socials, 3, quantity: 1);
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    (new ShrinkChannelQuantity($account->id))->handle(app(ApplyChannelCount::class));
});

test('disconnecting a channel queues the shrink for its account', function () {
    Queue::fake([ShrinkChannelQuantity::class]);
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $owner->id, 'account_id' => $owner->account_id]);
    $workspace->members()->attach($owner->id, membershipPivot('admin'));
    $owner->update(['current_workspace_id' => $workspace->id]);
    $channel = SocialAccount::factory()->create(['workspace_id' => $workspace->id]);

    $this->actingAs($owner)->delete(route('app.channels.disconnect', $channel))->assertRedirect();

    Queue::assertPushed(ShrinkChannelQuantity::class, fn (ShrinkChannelQuantity $job): bool => $job->accountId === $owner->account_id);
});

test('purging a workspace queues the shrink for its account', function () {
    Queue::fake([ShrinkChannelQuantity::class]);
    $workspace = Workspace::factory()->create();

    PurgeWorkspace::execute($workspace);

    Queue::assertPushed(ShrinkChannelQuantity::class, fn (ShrinkChannelQuantity $job): bool => $job->accountId === $workspace->account_id);
});
