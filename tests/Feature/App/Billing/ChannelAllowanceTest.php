<?php

declare(strict_types=1);

use App\Enums\Billing\ChannelAllowance;
use App\Enums\Plan\Slug;
use App\Models\Account;
use App\Models\Plan;
use App\Models\SocialAccount;
use App\Models\Workspace;
use Stripe\Subscription as StripeSubscription;

beforeEach(function (): void {
    config(['trypost.self_hosted' => false]);
});

function accountOnPlan(Slug $slug, int $channels, bool $subscribed = true, int $quantity = 1): Account
{
    $account = Account::factory()->create(['plan_id' => Plan::where('slug', $slug)->value('id')]);

    if ($subscribed) {
        subscribeAccount($account, ['quantity' => $quantity]);
    }

    $workspaces = Workspace::factory()->count(2)->create(['account_id' => $account->id]);

    foreach (range(1, $channels) as $index) {
        SocialAccount::factory()->create(['workspace_id' => $workspaces[$index % 2]->id]);
    }

    return $account->fresh();
}

test('every channel of every workspace counts, whatever its status', function (): void {
    $account = accountOnPlan(Slug::Channels, 6);
    $account->socialAccounts()->first()->update(['status' => 'disconnected']);

    expect($account->billableChannelCount())->toBe(6);
});

test('the per-channel plan is free within its included channels', function (): void {
    expect(accountOnPlan(Slug::Channels, 4)->channelAllowance(1))->toBe(ChannelAllowance::Free);
});

test('the per-channel plan charges past its included channels', function (): void {
    expect(accountOnPlan(Slug::Channels, 5, quantity: 5)->channelAllowance(1))->toBe(ChannelAllowance::Charge);
});

test('a subscription still in its Stripe trial is charged past its included channels like a paying one', function (): void {
    $account = accountOnPlan(Slug::Channels, 5, quantity: 5);
    $account->subscription(Account::SUBSCRIPTION_NAME)->update([
        'stripe_status' => StripeSubscription::STATUS_TRIALING,
        'trial_ends_at' => now()->addDays(7),
    ]);

    expect($account->fresh()->channelAllowance(1))->toBe(ChannelAllowance::Charge);
});

test('the per-channel plan does not charge again for channels the quantity already covers', function (): void {
    expect(accountOnPlan(Slug::Channels, 6, quantity: 8)->channelAllowance(2))->toBe(ChannelAllowance::Free);
});

test('a legacy plan is free up to its 30 channels', function (): void {
    expect(accountOnPlan(Slug::Socials, 29)->channelAllowance(1))->toBe(ChannelAllowance::Free);
});

test('a legacy plan past its 30 channels has to move to the per-channel plan', function (): void {
    expect(accountOnPlan(Slug::Socials, 30)->channelAllowance(1))->toBe(ChannelAllowance::MovePlan);
});

test('an account without a subscription has to subscribe past the included channels', function (): void {
    expect(accountOnPlan(Slug::Channels, 5, subscribed: false)->channelAllowance(1))->toBe(ChannelAllowance::Subscribe);
});

test('a no-card trial has to subscribe past the included channels', function (): void {
    $account = accountOnPlan(Slug::Channels, 5, subscribed: false);
    $account->update(['trial_ends_at' => now()->addDays(7)]);

    expect($account->fresh()->channelAllowance(1))->toBe(ChannelAllowance::Subscribe);
});

test('an account without a plan reads the per-channel plan included channels', function (): void {
    $account = Account::factory()->create(['plan_id' => null]);

    expect($account->includedChannels())->toBe(5)
        ->and($account->channelAllowance(5))->toBe(ChannelAllowance::Free)
        ->and($account->channelAllowance(6))->toBe(ChannelAllowance::Subscribe);
});

test('self-hosted never limits channels', function (): void {
    config(['trypost.self_hosted' => true]);

    expect(accountOnPlan(Slug::Socials, 30)->channelAllowance(100))->toBe(ChannelAllowance::Unlimited);
});

test('a legacy account above its included channels must review them', function (): void {
    expect(accountOnPlan(Slug::Socials, 31)->mustReviewChannels())->toBeTrue()
        ->and(accountOnPlan(Slug::Socials, 30)->mustReviewChannels())->toBeFalse()
        ->and(accountOnPlan(Slug::Channels, 31, quantity: 31)->mustReviewChannels())->toBeFalse();
});

test('the review follows the plan row, so raising the cap releases an account', function (): void {
    $account = accountOnPlan(Slug::Socials, 31);

    Plan::where('slug', Slug::Socials)->update(['included_channels' => 40]);

    expect($account->fresh()->mustReviewChannels())->toBeFalse();
});

test('a legacy account without a subscription has nothing to review, it subscribes', function (): void {
    expect(accountOnPlan(Slug::Socials, 31, subscribed: false)->mustReviewChannels())->toBeFalse();
});

test('self-hosted never reviews channels', function (): void {
    $account = accountOnPlan(Slug::Socials, 31);
    config(['trypost.self_hosted' => true]);

    expect($account->mustReviewChannels())->toBeFalse();
});

test('adding no channel is always free, even above the included ones', function (): void {
    expect(accountOnPlan(Slug::Socials, 31)->channelAllowance(0))->toBe(ChannelAllowance::Free);
});
