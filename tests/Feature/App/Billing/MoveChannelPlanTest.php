<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyChannelCount;
use App\Enums\Plan\Slug;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Models\Account;
use App\Models\Plan;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Admin\Impersonation;
use Stripe\Exception\CardException;

beforeEach(function (): void {
    config(['trypost.self_hosted' => false]);

    $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
    $this->account = $this->owner->account;
    $this->account->update(['owner_id' => $this->owner->id]);
    $this->workspace = Workspace::factory()->create(['user_id' => $this->owner->id, 'account_id' => $this->account->id]);
    $this->workspace->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    subscribeAccount($this->account);
});

function moveChannelPlanAccount(Slug $plan, int $channels): void
{
    test()->account->update(['plan_id' => Plan::where('slug', $plan)->value('id')]);
    SocialAccount::factory()->count($channels)->create(['workspace_id' => test()->workspace->id]);
}

function moveChannelPlanMember(string $membership): User
{
    $member = User::factory()->create(['account_id' => test()->account->id]);
    test()->workspace->members()->attach($member->id, membershipPivot($membership));
    $member->update(['current_workspace_id' => test()->workspace->id]);

    return $member->fresh();
}

test('a legacy account at its cap is asked to move before connecting, priced with the channel it adds', function (): void {
    moveChannelPlanAccount(Slug::Socials, 30);

    $this->actingAs($this->owner)
        ->postJson(route('app.channels.connect-check.store'))
        ->assertOk()
        ->assertExactJson([
            'allowed' => false,
            'can_move' => true,
            'owner_name' => 'Olivia Owner',
            'channels' => 31,
        ]);
});

test('connecting is allowed below the cap and on the per-channel plan', function (Slug $plan, int $channels): void {
    moveChannelPlanAccount($plan, $channels);

    $this->actingAs($this->owner)
        ->postJson(route('app.channels.connect-check.store'))
        ->assertOk()
        ->assertJsonPath('allowed', true);
})->with([
    'legacy below its cap' => [Slug::Socials, 29],
    'per-channel past its five' => [Slug::Channels, 12],
]);

test('an admin who is not the owner cannot move the plan from the check', function (): void {
    moveChannelPlanAccount(Slug::Socials, 30);

    $this->actingAs(moveChannelPlanMember('admin'))
        ->postJson(route('app.channels.connect-check.store'))
        ->assertOk()
        ->assertJsonPath('allowed', false)
        ->assertJsonPath('can_move', false)
        ->assertJsonPath('owner_name', 'Olivia Owner');
});

test('an admin impersonating the owner is told only the owner can move the plan', function (): void {
    moveChannelPlanAccount(Slug::Socials, 30);

    $this->actingAs($this->owner)
        ->withSession([Impersonation::SESSION_KEY => 'admin-id'])
        ->postJson(route('app.channels.connect-check.store'))
        ->assertOk()
        ->assertJsonPath('allowed', false)
        ->assertJsonPath('can_move', false);
});

test('a member who cannot manage channels cannot run the check', function (): void {
    $this->actingAs(moveChannelPlanMember('member'))
        ->postJson(route('app.channels.connect-check.store'))
        ->assertForbidden();
});

test('the owner moves the plan', function (): void {
    moveChannelPlanAccount(Slug::Socials, 30);
    $this->mock(ApplyChannelCount::class)->shouldReceive('movePlan')->once()
        ->withArgs(fn (Account $account): bool => $account->is($this->account));

    $this->actingAs($this->owner)
        ->postJson(route('app.billing.channels.move.store'))
        ->assertNoContent();
});

test('a declined card keeps the plan and says why', function (): void {
    moveChannelPlanAccount(Slug::Socials, 30);
    $this->mock(ApplyChannelCount::class)->shouldReceive('movePlan')
        ->andThrow(ChannelChargeRefused::chargeRefused(CardException::factory('Your card was declined.', 402)));

    $this->actingAs($this->owner)
        ->postJson(route('app.billing.channels.move.store'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['channels' => __('billing.channels.errors.move_refused')]);
});

test('a past due account is told to update its card before moving', function (): void {
    moveChannelPlanAccount(Slug::Socials, 30);
    $this->mock(ApplyChannelCount::class)->shouldReceive('movePlan')->andThrow(ChannelChargeRefused::pastDue());

    $this->actingAs($this->owner)
        ->postJson(route('app.billing.channels.move.store'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['channels' => __('billing.channels.errors.past_due')]);
});

test('only the owner moves the plan', function (): void {
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('movePlan');

    $this->actingAs(moveChannelPlanMember('admin'))
        ->postJson(route('app.billing.channels.move.store'))
        ->assertForbidden();
});

test('an admin impersonating the owner cannot move the plan', function (): void {
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('movePlan');

    $this->actingAs($this->owner)
        ->withSession([Impersonation::SESSION_KEY => 'admin-id'])
        ->postJson(route('app.billing.channels.move.store'))
        ->assertForbidden();
});

test('a self-hosted install always lets a channel connect', function (): void {
    config(['trypost.self_hosted' => true]);
    moveChannelPlanAccount(Slug::Socials, 30);

    $this->actingAs($this->owner)
        ->postJson(route('app.channels.connect-check.store'))
        ->assertOk()
        ->assertJsonPath('allowed', true);
});
