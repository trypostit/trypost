<?php

declare(strict_types=1);

use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;

function billingProcessingSubscriber(): User
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'account_id' => $user->account_id,
        'user_id' => $user->id,
    ]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);
    $user->account->update(['plan_id' => Plan::query()->value('id') ?? Plan::factory()->create()->id]);

    return $user;
}

test('once the subscription and plan are ready the processing page opens the schedule', function (): void {
    config(['trypost.self_hosted' => false]);

    $this->actingAs(billingProcessingSubscriber());

    $schedulePath = route('app.posts.index', absolute: false);

    $page = visit(route('app.billing.processing'));
    waitForPath($page, $schedulePath);

    $page->assertPathIs($schedulePath)
        ->assertNoJavaScriptErrors();
});

test('a subscription started from billing returns to billing, not the onboarding', function (): void {
    config(['trypost.self_hosted' => false]);

    $user = billingProcessingSubscriber();
    Plan::query()->whereKey($user->account->plan_id)->update(['stripe_monthly_price_id' => 'price_123']);
    $this->actingAs($user->fresh());

    $billingPath = route('app.billing.index', absolute: false);

    $page = visit(route('app.billing.processing', ['from' => 'billing']));
    waitForPath($page, $billingPath);

    $page->assertPathIs($billingPath)
        ->assertNoJavaScriptErrors();
});

test('on a phone the processing page opens the schedule too', function (): void {
    config(['trypost.self_hosted' => false]);

    $this->actingAs(billingProcessingSubscriber());

    $schedulePath = route('app.posts.index', absolute: false);

    $page = visit(route('app.billing.processing'))->on()->mobile();
    waitForPath($page, $schedulePath);

    $page->assertPathIs($schedulePath)
        ->assertNoJavaScriptErrors();
});

test('while checkout settles the processing page uses the neutral auth layout, not the welcome one', function (): void {
    config(['trypost.self_hosted' => false]);

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'account_id' => $user->account_id,
        'user_id' => $user->id,
    ]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);

    $this->actingAs($user);

    $page = visit(route('app.billing.processing'));
    waitFor($page, '@billing-processing');

    $page->assertSee('Processing your subscription')
        ->assertVisible('@billing-processing')
        ->assertVisible('@auth-logo')
        ->assertMissing('@welcome-back')
        ->assertMissing('@welcome-step-plan')
        ->assertNoJavaScriptErrors();
});
