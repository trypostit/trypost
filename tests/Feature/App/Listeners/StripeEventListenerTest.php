<?php

declare(strict_types=1);

use App\Actions\Account\ResolveLifecycleStage;
use App\Enums\Account\LifecycleStage;
use App\Enums\Plan\Slug;
use App\Enums\PostHog\BillingEvent;
use App\Jobs\PostHog\TrackBilling;
use App\Jobs\PostHog\TrackCheckoutCompleted;
use App\Jobs\PostHog\TrackPlanChanged;
use App\Jobs\PostHog\TrackTrialConverted;
use App\Jobs\PostHog\TrackTrialStarted;
use App\Listeners\StripeEventListener;
use App\Models\Account;
use App\Models\Offer;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Laravel\Cashier\Events\WebhookHandled;

beforeEach(function (): void {
    enablePostHog();

    // Use the seeded Workspace plan; set deterministic price ids so the
    // assertions don't depend on `.env.testing`.
    $this->plan = Plan::where('slug', Slug::Workspace)->firstOrFail();
    $this->plan->update([
        'stripe_monthly_price_id' => 'price_workspace_monthly',
        'stripe_yearly_price_id' => 'price_workspace_yearly',
    ]);

    $this->socials = Plan::where('slug', Slug::Socials)->firstOrFail();
    $this->socials->update([
        'stripe_monthly_price_id' => 'price_socials_monthly',
        'stripe_yearly_price_id' => 'price_socials_yearly',
    ]);

    $this->workspaces = Plan::where('slug', Slug::Workspaces)->firstOrFail();
    $this->workspaces->update([
        'stripe_monthly_price_id' => 'price_workspaces_monthly',
        'stripe_yearly_price_id' => 'price_workspaces_yearly',
    ]);

    $this->account = Account::factory()->create(['stripe_id' => 'cus_test123']);
    $this->user = User::factory()->create([
        'account_id' => $this->account->id,
    ]);
    $this->account->update(['owner_id' => $this->user->id]);

    $this->listener = new StripeEventListener;
});

// ========================================
// customer.subscription.created
// ========================================

test('subscription created handles event without error', function (): void {
    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => ['customer' => 'cus_test123', 'id' => 'sub_123']],
    ]));

    expect(true)->toBeTrue();
});

test('subscription updated handles event without error', function (): void {
    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => ['object' => ['customer' => 'cus_test123', 'id' => 'sub_123']],
    ]));

    expect(true)->toBeTrue();
});

// ========================================
// customer.subscription.deleted
// ========================================

test('subscription deleted handles event without error', function (): void {
    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.deleted',
        'data' => ['object' => ['customer' => 'cus_test123', 'id' => 'sub_123']],
    ]));

    expect(true)->toBeTrue();
});

// ========================================
// Edge cases — missing/invalid data
// ========================================

test('ignores event without customer id', function (): void {
    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => []],
    ]));

    Bus::assertNotDispatched(TrackBilling::class);
});

test('ignores event for unknown customer', function (): void {
    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => ['customer' => 'cus_nonexistent']],
    ]));

    Bus::assertNotDispatched(TrackBilling::class);
});

test('ignores event with empty payload', function (): void {
    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([]));

    Bus::assertNotDispatched(TrackBilling::class);
});

test('ignores event with null type', function (): void {
    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => null,
        'data' => ['object' => ['customer' => 'cus_test123']],
    ]));

    Bus::assertNotDispatched(TrackBilling::class);
});

// ========================================
// Error handling
// ========================================

test('handles malformed payload gracefully', function (): void {
    $this->listener->handle(new WebhookHandled([
        'data' => 'not_an_array',
    ]));

    expect(true)->toBeTrue();
});

// ========================================
// PostHog tracking — listener delegates to TrackBilling
// ========================================

test('subscription created dispatches TrackBilling with subscription.created event', function (): void {
    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => ['customer' => 'cus_test123', 'id' => 'sub_123', 'status' => 'trialing']],
    ]));

    Bus::assertDispatched(
        TrackBilling::class,
        fn ($job) => $job->accountId === (string) $this->account->id
            && $job->event === BillingEvent::Created,
    );
});

test('subscription updated dispatches TrackBilling with subscription.updated event', function (): void {
    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => ['object' => ['customer' => 'cus_test123', 'status' => 'active']],
    ]));

    Bus::assertDispatched(
        TrackBilling::class,
        fn ($job) => $job->event === BillingEvent::Updated,
    );
});

test('subscription deleted dispatches TrackBilling with subscription.cancelled event', function (): void {
    $this->account->update(['plan_id' => $this->plan->id]);

    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.deleted',
        'data' => ['object' => ['customer' => 'cus_test123', 'status' => 'canceled']],
    ]));

    Bus::assertDispatched(
        TrackBilling::class,
        fn ($job) => $job->event === BillingEvent::Cancelled,
    );
});

test('unknown event types do not dispatch TrackBilling', function (): void {
    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'invoice.payment_succeeded',
        'data' => ['object' => ['customer' => 'cus_test123']],
    ]));

    Bus::assertNotDispatched(TrackBilling::class);
});

test('TrackBilling is not dispatched when PostHog is disabled', function (): void {
    config(['services.posthog.enabled' => false]);
    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => ['customer' => 'cus_test123', 'id' => 'sub_123']],
    ]));

    Bus::assertNotDispatched(TrackBilling::class);
});

test('TrackBilling is not dispatched when PostHog is disabled in production', function (): void {
    app()->detectEnvironment(fn () => 'production');
    config(['services.posthog.enabled' => false, 'services.posthog.api_key' => null]);
    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => ['customer' => 'cus_test123', 'id' => 'sub_123']],
    ]));

    Bus::assertNotDispatched(TrackBilling::class);
});

test('TrackBilling is dispatched in the local environment even when PostHog is disabled', function (): void {
    app()->detectEnvironment(fn () => 'local');
    config(['services.posthog.enabled' => false, 'services.posthog.api_key' => null]);
    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => ['customer' => 'cus_test123', 'id' => 'sub_123']],
    ]));

    Bus::assertDispatched(TrackBilling::class);
});

test('TrackBilling is not dispatched when api key is missing', function (): void {
    config(['services.posthog.api_key' => null]);
    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => ['customer' => 'cus_test123', 'id' => 'sub_123']],
    ]));

    Bus::assertNotDispatched(TrackBilling::class);
});

// ========================================
// Plan mapping by Stripe price id
// ========================================

test('subscription created syncs the plan from the price id on first activation', function (): void {
    $this->account->update(['plan_id' => null]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'status' => 'active',
            'items' => ['data' => [['price' => ['id' => 'price_workspace_monthly']]]],
        ]],
    ]));

    expect($this->account->fresh()->plan_id)->toBe($this->plan->id);
});

test('subscription created does not sync a plan while payment is incomplete', function (): void {
    $this->account->update(['plan_id' => null]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'status' => 'incomplete',
            'items' => ['data' => [['price' => ['id' => 'price_workspace_monthly']]]],
        ]],
    ]));

    expect($this->account->fresh()->plan_id)->toBeNull();
});

test('subscription created syncs the workspaces plan while trialing', function (): void {
    $this->account->update(['plan_id' => null]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'status' => 'trialing',
            'items' => ['data' => [['price' => ['id' => 'price_workspaces_monthly']]]],
        ]],
    ]));

    expect($this->account->fresh()->plan_id)->toBe($this->workspaces->id);
});

test('subscription updated maps the plan by its monthly price id', function (): void {
    $this->account->update(['plan_id' => null]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'status' => 'active',
            'items' => ['data' => [['price' => ['id' => 'price_workspace_monthly']]]],
        ]],
    ]));

    expect($this->account->fresh()->plan_id)->toBe($this->plan->id);
});

test('subscription updated maps the plan by its yearly price id too', function (): void {
    $this->account->update(['plan_id' => null]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'status' => 'trialing',
            'items' => ['data' => [['price' => ['id' => 'price_workspace_yearly']]]],
        ]],
    ]));

    expect($this->account->fresh()->plan_id)->toBe($this->plan->id);
});

test('subscription updated does not sync a richer plan while past due', function (): void {
    $this->account->update(['plan_id' => $this->socials->id]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'status' => 'past_due',
            'items' => ['data' => [['price' => ['id' => 'price_workspaces_monthly']]]],
        ]],
    ]));

    expect($this->account->fresh()->plan_id)->toBe($this->socials->id);
});

test('subscription updated does not clear workspaces while past due', function (): void {
    $this->account->update(['plan_id' => $this->workspaces->id]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'status' => 'past_due',
            'items' => ['data' => [['price' => ['id' => 'price_workspaces_monthly']]]],
        ]],
    ]));

    expect($this->account->fresh()->plan_id)->toBe($this->workspaces->id);
});

test('subscription updated overwrites socials with workspaces when active', function (): void {
    $this->account->update(['plan_id' => $this->socials->id]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'status' => 'active',
            'items' => ['data' => [['price' => ['id' => 'price_workspaces_monthly']]]],
        ]],
    ]));

    expect($this->account->fresh()->plan_id)->toBe($this->workspaces->id);
});

test('subscription updated moves a legacy account to the per-channel plan by its price id', function (): void {
    $channels = Plan::where('slug', Slug::Channels)->firstOrFail();
    $channels->update(['stripe_monthly_price_id' => 'price_channels_monthly']);
    $this->account->update(['plan_id' => $this->socials->id]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'status' => 'active',
            'items' => ['data' => [['price' => ['id' => 'price_channels_monthly'], 'quantity' => 31]]],
        ]],
    ]));

    expect($this->account->fresh()->plan_id)->toBe($channels->id);
});

test('subscription updated overwrites workspaces with socials when active', function (): void {
    $this->account->update(['plan_id' => $this->workspaces->id]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'status' => 'active',
            'items' => ['data' => [['price' => ['id' => 'price_socials_monthly']]]],
        ]],
    ]));

    expect($this->account->fresh()->plan_id)->toBe($this->socials->id);
});

test('subscription updated clears the plan when payment is unpaid canceled or expired', function (string $status): void {
    $this->account->update(['plan_id' => $this->workspaces->id]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'status' => $status,
            'items' => ['data' => [['price' => ['id' => 'price_workspaces_monthly']]]],
        ]],
    ]));

    expect($this->account->fresh()->plan_id)->toBeNull();
})->with([
    'unpaid' => ['unpaid'],
    'canceled' => ['canceled'],
    'incomplete expired' => ['incomplete_expired'],
]);

test('subscription updated leaves plan_id alone when the price already matches', function (): void {
    $this->account->update(['plan_id' => $this->plan->id]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'status' => 'active',
            'items' => ['data' => [['price' => ['id' => 'price_workspace_monthly']]]],
        ]],
    ]));

    expect($this->account->fresh()->plan_id)->toBe($this->plan->id);
});

test('subscription updated ignores unknown price ids without erroring', function (): void {
    $this->account->update(['plan_id' => $this->plan->id]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'items' => ['data' => [['price' => ['id' => 'price_unknown_xyz']]]],
        ]],
    ]));

    expect($this->account->fresh()->plan_id)->toBe($this->plan->id);
});

test('subscription deleted clears the account plan_id', function (): void {
    $this->account->update(['plan_id' => $this->plan->id]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.deleted',
        'data' => ['object' => ['customer' => 'cus_test123', 'status' => 'canceled']],
    ]));

    expect($this->account->fresh()->plan_id)->toBeNull();
});

test('subscription deleted is idempotent when plan_id is already null', function (): void {
    $this->account->update(['plan_id' => null]);

    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.deleted',
        'data' => ['object' => ['customer' => 'cus_test123']],
    ]));

    expect($this->account->fresh()->plan_id)->toBeNull();

    // Re-delivery of a cancellation must not produce a duplicate
    // 'subscription.cancelled' event downstream.
    Bus::assertNotDispatched(TrackBilling::class);
});

// ========================================
// previousPlan propagation
// ========================================

test('subscription updated forwards the previous plan name to TrackBilling', function (): void {
    $this->account->update(['plan_id' => $this->plan->id]);

    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'items' => ['data' => [['price' => ['id' => 'price_workspace_monthly']]]],
        ]],
    ]));

    Bus::assertDispatched(
        TrackBilling::class,
        fn ($job) => $job->event === BillingEvent::Updated && $job->previousPlan === $this->plan->name,
    );
});

test('a paid subscription deleted after dunning cleared its plan still sends subscription.cancelled once', function (): void {
    $this->account->forceFill(['plan_id' => null, 'first_paid_at' => now()->subMonth()])->save();

    Bus::fake([TrackBilling::class]);

    foreach (['evt_deleted_after_unpaid', 'evt_deleted_redelivered'] as $eventId) {
        $this->listener->handle(new WebhookHandled([
            'id' => $eventId,
            'type' => 'customer.subscription.deleted',
            'data' => ['object' => ['customer' => 'cus_test123', 'id' => 'sub_unpaid', 'status' => 'canceled']],
        ]));
    }

    Bus::assertDispatchedOnce(TrackBilling::class);
    Bus::assertDispatched(TrackBilling::class, fn (TrackBilling $job): bool => $job->event === BillingEvent::Cancelled);
});

test('an abandoned checkout deleted without a plan or a payment sends nothing', function (): void {
    $this->account->forceFill(['plan_id' => null, 'first_paid_at' => null])->save();

    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([
        'id' => 'evt_deleted_abandoned',
        'type' => 'customer.subscription.deleted',
        'data' => ['object' => ['customer' => 'cus_test123', 'id' => 'sub_abandoned', 'status' => 'incomplete_expired']],
    ]));

    Bus::assertNotDispatched(TrackBilling::class);
});

test('subscription deleted forwards the previous plan name to TrackBilling', function (): void {
    $this->account->update(['plan_id' => $this->plan->id]);

    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.deleted',
        'data' => ['object' => ['customer' => 'cus_test123']],
    ]));

    Bus::assertDispatched(
        TrackBilling::class,
        fn ($job) => $job->event === BillingEvent::Cancelled && $job->previousPlan === $this->plan->name,
    );
});

test('subscription created forwards a null previous plan when account had none', function (): void {
    $this->account->update(['plan_id' => null]);

    Bus::fake([TrackBilling::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'items' => ['data' => [['price' => ['id' => 'price_workspace_monthly']]]],
        ]],
    ]));

    Bus::assertDispatched(
        TrackBilling::class,
        fn ($job) => $job->event === BillingEvent::Created && $job->previousPlan === null,
    );
});

// ========================================
// checkout.completed / trial.started tracking
// ========================================

test('subscription created dispatches TrackCheckoutCompleted when status is active', function (): void {
    Bus::fake([TrackCheckoutCompleted::class, TrackTrialStarted::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'id' => 'sub_123',
            'status' => 'active',
            'metadata' => ['trypost_offer_slug' => 'bf26'],
            'items' => ['data' => [['price' => ['id' => 'price_workspaces_monthly']]]],
        ]],
    ]));

    Bus::assertDispatched(
        TrackCheckoutCompleted::class,
        fn ($job) => $job->accountId === (string) $this->account->id
            && data_get($job->payload, 'data.object.metadata.trypost_offer_slug') === 'bf26',
    );
    Bus::assertNotDispatched(TrackTrialStarted::class);
});

test('subscription created dispatches TrackTrialStarted when status is trialing', function (): void {
    Bus::fake([TrackCheckoutCompleted::class, TrackTrialStarted::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'id' => 'sub_123',
            'status' => 'trialing',
            'trial_end' => now()->addDays(8)->timestamp,
            'items' => ['data' => [['price' => ['id' => 'price_workspace_monthly']]]],
        ]],
    ]));

    Bus::assertDispatched(
        TrackTrialStarted::class,
        fn ($job) => $job->accountId === (string) $this->account->id,
    );
    Bus::assertNotDispatched(TrackCheckoutCompleted::class);
});

test('subscription created dispatches neither job for a status we do not track', function (): void {
    Bus::fake([TrackCheckoutCompleted::class, TrackTrialStarted::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'id' => 'sub_123',
            'status' => 'incomplete',
            'items' => ['data' => [['price' => ['id' => 'price_workspace_monthly']]]],
        ]],
    ]));

    Bus::assertNotDispatched(TrackCheckoutCompleted::class);
    Bus::assertNotDispatched(TrackTrialStarted::class);
});

test('subscription updated and deleted do not dispatch TrackCheckoutCompleted or TrackTrialStarted', function (string $type): void {
    Bus::fake([TrackCheckoutCompleted::class, TrackTrialStarted::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => $type,
        'data' => ['object' => ['customer' => 'cus_test123', 'id' => 'sub_123', 'status' => 'active']],
    ]));

    Bus::assertNotDispatched(TrackCheckoutCompleted::class);
    Bus::assertNotDispatched(TrackTrialStarted::class);
})->with([
    'updated' => 'customer.subscription.updated',
    'deleted' => 'customer.subscription.deleted',
]);

test('TrackCheckoutCompleted is not dispatched when PostHog is disabled', function (): void {
    config(['services.posthog.enabled' => false]);
    Bus::fake([TrackCheckoutCompleted::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'id' => 'sub_123',
            'status' => 'active',
            'items' => ['data' => [['price' => ['id' => 'price_workspace_monthly']]]],
        ]],
    ]));

    Bus::assertNotDispatched(TrackCheckoutCompleted::class);
});

test('TrackCheckoutCompleted and TrackTrialStarted are not dispatched when PostHog is disabled in production', function (): void {
    app()->detectEnvironment(fn () => 'production');
    config(['services.posthog.enabled' => false, 'services.posthog.api_key' => null]);
    Bus::fake([TrackCheckoutCompleted::class, TrackTrialStarted::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'id' => 'sub_123',
            'status' => 'active',
            'items' => ['data' => [['price' => ['id' => 'price_workspace_monthly']]]],
        ]],
    ]));

    Bus::assertNotDispatched(TrackCheckoutCompleted::class);
    Bus::assertNotDispatched(TrackTrialStarted::class);
});

test('TrackCheckoutCompleted is dispatched in the local environment even when PostHog is disabled', function (): void {
    app()->detectEnvironment(fn () => 'local');
    config(['services.posthog.enabled' => false, 'services.posthog.api_key' => null]);
    Bus::fake([TrackCheckoutCompleted::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'id' => 'sub_123',
            'status' => 'active',
            'items' => ['data' => [['price' => ['id' => 'price_workspace_monthly']]]],
        ]],
    ]));

    Bus::assertDispatched(TrackCheckoutCompleted::class);
});

// ========================================
// trial.converted tracking
// ========================================

test('subscription updated dispatches TrackTrialConverted when trialing transitions to active', function (): void {
    Bus::fake([TrackTrialConverted::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => [
                'customer' => 'cus_test123',
                'id' => 'sub_123',
                'status' => 'active',
                'items' => ['data' => [['price' => ['id' => 'price_workspace_monthly']]]],
            ],
            'previous_attributes' => ['status' => 'trialing'],
        ],
    ]));

    Bus::assertDispatched(
        TrackTrialConverted::class,
        fn ($job) => $job->accountId === (string) $this->account->id,
    );
});

test('subscription updated dispatches TrackTrialConverted when a trial recovers from a failed first charge', function (): void {
    Bus::fake([TrackTrialConverted::class]);
    $trialEnd = now()->subDay()->timestamp;

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => [
                'customer' => 'cus_test123',
                'id' => 'sub_123',
                'status' => 'active',
                'trial_end' => $trialEnd,
                'items' => ['data' => [[
                    'price' => ['id' => 'price_workspace_monthly'],
                    'current_period_start' => $trialEnd,
                ]]],
            ],
            'previous_attributes' => ['status' => 'past_due'],
        ],
    ]));

    Bus::assertDispatched(
        TrackTrialConverted::class,
        fn ($job) => $job->accountId === (string) $this->account->id,
    );
});

test('subscription updated does not dispatch TrackTrialConverted for a past_due recovery on a subscription that never had a trial', function (): void {
    Bus::fake([TrackTrialConverted::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => ['customer' => 'cus_test123', 'id' => 'sub_123', 'status' => 'active'],
            'previous_attributes' => ['status' => 'past_due'],
        ],
    ]));

    Bus::assertNotDispatched(TrackTrialConverted::class);
});

test('subscription updated does not dispatch TrackTrialConverted for a later, unrelated past_due recovery on a long-converted subscription', function (): void {
    Bus::fake([TrackTrialConverted::class]);

    // trial_end is set (Stripe never clears it), but current_period_start is
    // months ahead of it — this is a routine card-decline-then-recovery on an
    // already-converted subscription, not the trial's own first charge retry.
    $trialEnd = now()->subMonths(6)->timestamp;
    $currentPeriodStart = now()->subDays(3)->timestamp;

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => [
                'customer' => 'cus_test123',
                'id' => 'sub_123',
                'status' => 'active',
                'trial_end' => $trialEnd,
                'items' => ['data' => [[
                    'price' => ['id' => 'price_workspace_monthly'],
                    'current_period_start' => $currentPeriodStart,
                ]]],
            ],
            'previous_attributes' => ['status' => 'past_due'],
        ],
    ]));

    Bus::assertNotDispatched(TrackTrialConverted::class);
});

test('subscription updated does not dispatch TrackTrialConverted when the new status is not active', function (): void {
    Bus::fake([TrackTrialConverted::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => ['customer' => 'cus_test123', 'id' => 'sub_123', 'status' => 'past_due'],
            'previous_attributes' => ['status' => 'trialing'],
        ],
    ]));

    Bus::assertNotDispatched(TrackTrialConverted::class);
});

test('TrackTrialConverted is not dispatched when PostHog is disabled', function (): void {
    config(['services.posthog.enabled' => false]);
    Bus::fake([TrackTrialConverted::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => ['customer' => 'cus_test123', 'id' => 'sub_123', 'status' => 'active'],
            'previous_attributes' => ['status' => 'trialing'],
        ],
    ]));

    Bus::assertNotDispatched(TrackTrialConverted::class);
});

test('TrackTrialConverted is not dispatched when PostHog is disabled in production', function (): void {
    app()->detectEnvironment(fn () => 'production');
    config(['services.posthog.enabled' => false, 'services.posthog.api_key' => null]);
    Bus::fake([TrackTrialConverted::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => ['customer' => 'cus_test123', 'id' => 'sub_123', 'status' => 'active'],
            'previous_attributes' => ['status' => 'trialing'],
        ],
    ]));

    Bus::assertNotDispatched(TrackTrialConverted::class);
});

test('TrackTrialConverted is dispatched in the local environment even when PostHog is disabled', function (): void {
    app()->detectEnvironment(fn () => 'local');
    config(['services.posthog.enabled' => false, 'services.posthog.api_key' => null]);
    Bus::fake([TrackTrialConverted::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => ['customer' => 'cus_test123', 'id' => 'sub_123', 'status' => 'active'],
            'previous_attributes' => ['status' => 'trialing'],
        ],
    ]));

    Bus::assertDispatched(TrackTrialConverted::class);
});

// ========================================
// Idempotency (Stripe webhook redelivery)
// ========================================

test('redelivering the same stripe event id only processes it once', function (): void {
    Bus::fake([TrackTrialConverted::class]);

    $payload = [
        'id' => 'evt_test_redelivered',
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => ['customer' => 'cus_test123', 'id' => 'sub_123', 'status' => 'active'],
            'previous_attributes' => ['status' => 'trialing'],
        ],
    ];

    $this->listener->handle(new WebhookHandled($payload));
    $this->listener->handle(new WebhookHandled($payload));

    Bus::assertDispatchedTimes(TrackTrialConverted::class, 1);
});

test('two different stripe event ids are both processed', function (): void {
    Bus::fake([TrackTrialConverted::class]);

    $this->listener->handle(new WebhookHandled([
        'id' => 'evt_test_first',
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => ['customer' => 'cus_test123', 'id' => 'sub_123', 'status' => 'active'],
            'previous_attributes' => ['status' => 'trialing'],
        ],
    ]));
    $this->listener->handle(new WebhookHandled([
        'id' => 'evt_test_second',
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => ['customer' => 'cus_test123', 'id' => 'sub_123', 'status' => 'active'],
            'previous_attributes' => ['status' => 'trialing'],
        ],
    ]));

    Bus::assertDispatchedTimes(TrackTrialConverted::class, 2);
});

test('an event without an id is still processed (no idempotency key available)', function (): void {
    Bus::fake([TrackTrialConverted::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => ['customer' => 'cus_test123', 'id' => 'sub_123', 'status' => 'active'],
            'previous_attributes' => ['status' => 'trialing'],
        ],
    ]));

    Bus::assertDispatchedTimes(TrackTrialConverted::class, 1);
});

// ========================================
// plan.upgraded / plan.downgraded dispatch
// ========================================

test('subscription updated with previous items dispatches TrackPlanChanged even when the local plan is already the new one', function (): void {
    Bus::fake([TrackPlanChanged::class]);
    $this->account->update(['plan_id' => $this->workspaces->id]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => [
                'customer' => 'cus_test123',
                'status' => 'active',
                'items' => ['data' => [['price' => ['id' => 'price_workspaces_monthly']]]],
            ],
            'previous_attributes' => ['items' => ['data' => [['price' => ['id' => 'price_socials_monthly']]]]],
        ],
    ]));

    Bus::assertDispatched(TrackPlanChanged::class, fn ($job) => $job->accountId === (string) $this->account->id);
});

test('subscription updated without previous items does not dispatch TrackPlanChanged', function (): void {
    Bus::fake([TrackPlanChanged::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => ['customer' => 'cus_test123', 'status' => 'active'],
            'previous_attributes' => ['status' => 'trialing'],
        ],
    ]));

    Bus::assertNotDispatched(TrackPlanChanged::class);
});

test('a renewal whose previous items keep the same price does not dispatch TrackPlanChanged', function (): void {
    Bus::fake([TrackPlanChanged::class]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => [
                'customer' => 'cus_test123',
                'status' => 'active',
                'items' => ['data' => [['price' => ['id' => 'price_socials_monthly'], 'current_period_start' => 1792000000]]],
            ],
            'previous_attributes' => ['items' => ['data' => [['price' => ['id' => 'price_socials_monthly'], 'current_period_start' => 1789000000]]]],
        ],
    ]));

    Bus::assertNotDispatched(TrackPlanChanged::class);
});

// ========================================
// A failing tracking dispatch never undoes the plan sync
// ========================================

test('subscription updated still syncs plan_id when TrackBilling dispatch fails', function (): void {
    $this->account->update(['plan_id' => $this->socials->id]);
    failDispatchOf(TrackBilling::class);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'status' => 'active',
            'items' => ['data' => [['price' => ['id' => 'price_workspaces_monthly']]]],
        ]],
    ]));

    expect($this->account->fresh()->plan_id)->toBe($this->workspaces->id);
});

test('subscription updated still syncs plan_id when TrackPlanChanged dispatch fails', function (): void {
    $this->account->update(['plan_id' => $this->socials->id]);
    failDispatchOf(TrackPlanChanged::class);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => [
                'customer' => 'cus_test123',
                'status' => 'active',
                'items' => ['data' => [['price' => ['id' => 'price_workspaces_monthly']]]],
            ],
            'previous_attributes' => ['items' => ['data' => [['price' => ['id' => 'price_socials_monthly']]]]],
        ],
    ]));

    expect($this->account->fresh()->plan_id)->toBe($this->workspaces->id);
});

test('subscription created still syncs plan_id when the start tracking dispatch fails', function (string $status, string $job): void {
    $this->account->update(['plan_id' => null]);
    failDispatchOf($job);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'id' => 'sub_123',
            'status' => $status,
            'trial_end' => now()->addDays(8)->timestamp,
            'items' => ['data' => [['price' => ['id' => 'price_socials_monthly']]]],
        ]],
    ]));

    expect($this->account->fresh()->plan_id)->toBe($this->socials->id);
})->with([
    'trialing' => ['trialing', TrackTrialStarted::class],
    'active' => ['active', TrackCheckoutCompleted::class],
]);

test('subscription deleted still clears plan_id when TrackBilling dispatch fails', function (): void {
    $this->account->update(['plan_id' => $this->plan->id]);
    failDispatchOf(TrackBilling::class);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.deleted',
        'data' => ['object' => ['customer' => 'cus_test123', 'status' => 'canceled']],
    ]));

    expect($this->account->fresh()->plan_id)->toBeNull();
});

// ========================================
// first payment
// ========================================

test('a subscription born active records the first payment on the account', function (): void {
    $this->freezeTime();

    $this->listener->handle(new WebhookHandled([
        'id' => 'evt_first_paid_created',
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'id' => 'sub_123',
            'status' => 'active',
            'items' => ['data' => [['price' => ['id' => 'price_socials_monthly']]]],
        ]],
    ]));

    expect($this->account->fresh()->first_paid_at?->toIso8601String())->toBe(now()->toIso8601String());
});

test('a trial records no payment until it converts, and a later activation keeps the first one', function (): void {
    $this->freezeTime();

    $this->listener->handle(new WebhookHandled([
        'id' => 'evt_first_paid_trial',
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'id' => 'sub_123',
            'status' => 'trialing',
            'items' => ['data' => [['price' => ['id' => 'price_socials_monthly']]]],
        ]],
    ]));

    expect($this->account->fresh()->first_paid_at)->toBeNull();

    $convertedAt = now();

    $this->listener->handle(new WebhookHandled([
        'id' => 'evt_first_paid_converted',
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => [
                'customer' => 'cus_test123',
                'id' => 'sub_123',
                'status' => 'active',
                'items' => ['data' => [['price' => ['id' => 'price_socials_monthly']]]],
            ],
            'previous_attributes' => ['status' => 'trialing'],
        ],
    ]));

    $this->travel(1)->month();

    $this->listener->handle(new WebhookHandled([
        'id' => 'evt_first_paid_renewed',
        'type' => 'customer.subscription.updated',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'id' => 'sub_123',
            'status' => 'active',
            'items' => ['data' => [['price' => ['id' => 'price_socials_monthly']]]],
        ]],
    ]));

    expect($this->account->fresh()->first_paid_at?->toIso8601String())->toBe($convertedAt->toIso8601String());
});

test('a trial cancelled through the real Cashier webhook is signed up, a paid subscription cancelled the same way is churned', function (bool $paid, LifecycleStage $expected): void {
    config(['cashier.webhook.secret' => null, 'trypost.self_hosted' => false]);
    $this->account->forceFill(['trial_ends_at' => null, 'first_paid_at' => $paid ? now()->subMonth() : null])->save();
    $this->account->subscriptions()->create([
        'type' => Account::SUBSCRIPTION_NAME,
        'stripe_id' => 'sub_cancelled',
        'stripe_status' => $paid ? 'active' : 'trialing',
        'stripe_price' => 'price_socials_monthly',
        'trial_ends_at' => $paid ? null : now()->addDays(5),
    ]);

    $this->postJson(route('cashier.webhook'), [
        'id' => "evt_cancelled_{$expected->value}",
        'type' => 'customer.subscription.deleted',
        'data' => ['object' => ['id' => 'sub_cancelled', 'customer' => 'cus_test123', 'status' => 'canceled']],
    ])->assertOk();

    $account = $this->account->fresh()->load('subscriptions');

    expect($account->subscriptions->first()->trial_ends_at)->toBeNull()
        ->and(ResolveLifecycleStage::execute($account, null, true))->toBe($expected);
})->with([
    'trial' => [false, LifecycleStage::SignedUp],
    'paid' => [true, LifecycleStage::Churned],
]);

test('an old subscription ending during a trial without a card keeps the trial plan', function (): void {
    $this->account->update(['plan_id' => $this->socials->id, 'trial_ends_at' => now()->addDays(5)]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.deleted',
        'data' => ['object' => ['customer' => 'cus_test123', 'id' => 'sub_old', 'status' => 'canceled']],
    ]));

    expect($this->account->fresh()->plan_id)->toBe($this->socials->id);
});

test('a trial without a card that subscribes counts as a trial conversion', function (): void {
    Bus::fake([TrackTrialConverted::class, TrackCheckoutCompleted::class]);
    $this->account->forceFill(['first_paid_at' => null])->save();
    $this->account->offers()->attach(Offer::factory()->trial(7)->withoutCard()->create(), ['claimed_at' => now()->subDays(5), 'redeemed_at' => now()->subDays(5)]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'id' => 'sub_123',
            'status' => 'active',
            'items' => ['data' => [['price' => ['id' => 'price_socials_monthly']]]],
        ]],
    ]));

    Bus::assertDispatched(TrackTrialConverted::class, fn ($job) => $job->accountId === (string) $this->account->id && ! $job->withRevenue);
    Bus::assertDispatchedTimes(TrackCheckoutCompleted::class, 1);
});

test('a first paid subscription without a trial is not a trial conversion', function (): void {
    Bus::fake([TrackTrialConverted::class, TrackCheckoutCompleted::class]);
    $this->account->forceFill(['first_paid_at' => null])->save();

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'id' => 'sub_123',
            'status' => 'active',
            'items' => ['data' => [['price' => ['id' => 'price_socials_monthly']]]],
        ]],
    ]));

    Bus::assertNotDispatched(TrackTrialConverted::class);
});

test('a trial without a card converts when an incomplete subscription becomes active', function (): void {
    Bus::fake([TrackTrialConverted::class, TrackCheckoutCompleted::class]);
    $this->account->forceFill(['first_paid_at' => null])->save();
    $this->account->offers()->attach(Offer::factory()->trial(7)->withoutCard()->create(), ['claimed_at' => now()->subDays(2), 'redeemed_at' => now()->subDays(2)]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => [
                'customer' => 'cus_test123',
                'id' => 'sub_123',
                'status' => 'active',
                'items' => ['data' => [['price' => ['id' => 'price_socials_monthly']]]],
            ],
            'previous_attributes' => ['status' => 'incomplete'],
        ],
    ]));

    Bus::assertDispatchedTimes(TrackTrialConverted::class, 1);
    Bus::assertDispatched(TrackTrialConverted::class, fn ($job) => $job->withRevenue);
    Bus::assertNotDispatched(TrackCheckoutCompleted::class);
});

test('subscribing long after a trial without a card ended is not a trial conversion', function (): void {
    Bus::fake([TrackTrialConverted::class, TrackCheckoutCompleted::class]);
    $this->account->forceFill(['first_paid_at' => null])->save();
    $this->account->offers()->attach(Offer::factory()->trial(7)->withoutCard()->create(), ['claimed_at' => now()->subMonths(5), 'redeemed_at' => now()->subMonths(5)]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'id' => 'sub_123',
            'status' => 'active',
            'items' => ['data' => [['price' => ['id' => 'price_socials_monthly']]]],
        ]],
    ]));

    Bus::assertNotDispatched(TrackTrialConverted::class);
});

test('a subscription created during a trial without a card still converts when its webhook arrives after the trial', function (): void {
    Bus::fake([TrackTrialConverted::class, TrackCheckoutCompleted::class]);
    $this->account->forceFill(['first_paid_at' => null])->save();
    $redeemedAt = now()->subDays(9);
    $this->account->offers()->attach(Offer::factory()->trial(7)->withoutCard()->create(), ['claimed_at' => $redeemedAt, 'redeemed_at' => $redeemedAt]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => [
                'customer' => 'cus_test123',
                'id' => 'sub_123',
                'status' => 'active',
                'created' => $redeemedAt->copy()->addDays(6)->timestamp,
                'items' => ['data' => [['price' => ['id' => 'price_socials_monthly']]]],
            ],
            'previous_attributes' => ['status' => 'incomplete'],
        ],
    ]));

    Bus::assertDispatchedTimes(TrackTrialConverted::class, 1);
});

test('a trial without a card converts once when its created and updated webhooks both report it active', function (): void {
    Bus::fake([TrackTrialConverted::class, TrackCheckoutCompleted::class]);
    $this->account->forceFill(['first_paid_at' => null])->save();
    $this->account->offers()->attach(Offer::factory()->trial(7)->withoutCard()->create(), ['claimed_at' => now()->subDays(2), 'redeemed_at' => now()->subDays(2)]);
    $object = [
        'customer' => 'cus_test123',
        'id' => 'sub_123',
        'status' => 'active',
        'items' => ['data' => [['price' => ['id' => 'price_socials_monthly']]]],
    ];
    $stale = Account::query()->find($this->account->id);

    $this->listener->handle(new WebhookHandled(['id' => 'evt_created', 'type' => 'customer.subscription.created', 'data' => ['object' => $object]]));
    $stale->forceFill(['first_paid_at' => null])->save();
    $this->listener->handle(new WebhookHandled(['id' => 'evt_updated', 'type' => 'customer.subscription.updated', 'data' => ['object' => $object, 'previous_attributes' => ['status' => 'incomplete']]]));

    Bus::assertDispatchedTimes(TrackTrialConverted::class, 1);
});

test('a former customer who subscribes during a trial without a card counts as a trial conversion', function (): void {
    Bus::fake([TrackTrialConverted::class, TrackCheckoutCompleted::class]);
    $this->account->forceFill(['first_paid_at' => now()->subYear()])->save();
    $this->account->offers()->attach(Offer::factory()->trial(7)->withoutCard()->create(), ['claimed_at' => now()->subDays(3), 'redeemed_at' => now()->subDays(3)]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.created',
        'data' => ['object' => [
            'customer' => 'cus_test123',
            'id' => 'sub_123',
            'status' => 'active',
            'items' => ['data' => [['price' => ['id' => 'price_socials_monthly']]]],
        ]],
    ]));

    Bus::assertDispatchedTimes(TrackTrialConverted::class, 1);
});

test('a later update of a subscription that was already active is not a trial conversion', function (): void {
    Bus::fake([TrackTrialConverted::class, TrackCheckoutCompleted::class]);
    $this->account->forceFill(['first_paid_at' => null])->save();
    $this->account->offers()->attach(Offer::factory()->trial(7)->withoutCard()->create(), ['claimed_at' => now()->subDays(3), 'redeemed_at' => now()->subDays(3)]);

    $this->listener->handle(new WebhookHandled([
        'type' => 'customer.subscription.updated',
        'data' => [
            'object' => [
                'customer' => 'cus_test123',
                'id' => 'sub_123',
                'status' => 'active',
                'items' => ['data' => [['price' => ['id' => 'price_socials_yearly']]]],
            ],
            'previous_attributes' => ['items' => ['data' => [['price' => ['id' => 'price_socials_monthly']]]]],
        ],
    ]));

    Bus::assertNotDispatched(TrackTrialConverted::class);
});
