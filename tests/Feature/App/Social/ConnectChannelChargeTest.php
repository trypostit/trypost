<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyChannelCount;
use App\Enums\Plan\Slug;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Jobs\Billing\ShrinkChannelQuantity;
use App\Models\Plan;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Admin\Impersonation;
use App\Support\Social\PendingConnection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Cashier\Exceptions\IncompletePayment;
use Laravel\Cashier\Payment;
use Stripe\PaymentIntent as StripePaymentIntent;
use Stripe\Subscription as StripeSubscription;

beforeEach(function (): void {
    config(['trypost.self_hosted' => false]);

    $this->owner = User::factory()->create();
    $this->account = $this->owner->account;
    $this->account->update(['owner_id' => $this->owner->id]);
    $this->workspace = Workspace::factory()->create(['user_id' => $this->owner->id, 'account_id' => $this->account->id]);
    $this->workspace->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
});

function chargedChannelsAccount(Slug $slug, int $channels, int $quantity = 1, string $status = StripeSubscription::STATUS_ACTIVE): void
{
    test()->account->update(['plan_id' => Plan::where('slug', $slug)->value('id')]);
    subscribeAccount(test()->account, ['quantity' => $quantity, 'stripe_status' => $status]);
    SocialAccount::factory()->count($channels)->create(['workspace_id' => test()->workspace->id]);
}

function offerOnePage(?SocialAccount $reconnect = null, string $id = 'p-new'): void
{
    startSocialConnect(test()->workspace, Platform::Facebook, $reconnect)->offer([
        PendingConnection::identity(Platform::Facebook, $id, 'Page', null, null, 'page', [
            'display_name' => 'Page',
            'access_token' => 'page-token',
            'refresh_token' => null,
            'token_expires_at' => null,
            'scopes' => ['pages_manage_posts'],
            'meta' => ['page_id' => $id],
        ]),
    ]);
}

function finishOnePage(User $user, bool $confirmed = false, string $id = 'p-new'): TestResponse
{
    return test()->actingAs($user)
        ->from(route('app.social.connect.show', Platform::Facebook))
        ->post(route('app.social.connect.finish', Platform::Facebook), [
            'identities' => ["facebook:{$id}"],
            'confirm_charge' => $confirmed,
        ]);
}

test('a channel within the included ones connects without touching Stripe', function (): void {
    chargedChannelsAccount(Slug::Channels, 4, quantity: 5);
    offerOnePage();
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    finishOnePage($this->owner)->assertRedirect();

    expect($this->workspace->socialAccounts()->count())->toBe(5);
});

test('a channel past the subscription is charged without asking', function (): void {
    chargedChannelsAccount(Slug::Channels, 5, quantity: 5);
    offerOnePage();
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once()
        ->withArgs(fn ($account, int $channels): bool => $account->is($this->account) && $channels === 6);

    finishOnePage($this->owner)->assertSessionHasNoErrors();

    expect($this->workspace->socialAccounts()->count())->toBe(6);
});

test('a legacy account at its cap is asked to move to the per-channel plan', function (): void {
    chargedChannelsAccount(Slug::Socials, 30);
    offerOnePage();
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    finishOnePage($this->owner)->assertInertiaFlash('channelCharge', ['channels' => 31]);
});

test('a legacy account confirming its 31st channel moves for all 31', function (): void {
    chargedChannelsAccount(Slug::Socials, 30);
    offerOnePage();
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once()
        ->withArgs(fn ($account, int $channels): bool => $channels === 31);

    finishOnePage($this->owner, confirmed: true)->assertSessionHasNoErrors();

    expect($this->workspace->socialAccounts()->count())->toBe(31);
});

test('a refused card connects nothing', function (): void {
    chargedChannelsAccount(Slug::Channels, 5, quantity: 5);
    offerOnePage();
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->andThrow(ChannelChargeRefused::chargeRefused(
        IncompletePayment::paymentMethodRequired(new Payment(StripePaymentIntent::constructFrom(['id' => 'pi_1', 'status' => 'requires_payment_method']))),
    ));

    finishOnePage($this->owner, confirmed: true)->assertSessionHasErrors(['confirm_charge' => __('billing.channels.errors.charge_refused')]);

    expect($this->workspace->socialAccounts()->count())->toBe(5);
});

test('a member adds a channel past the subscription too', function (): void {
    chargedChannelsAccount(Slug::Channels, 5, quantity: 5);
    $member = User::factory()->create(['account_id' => $this->account->id]);
    $this->workspace->members()->attach($member->id, membershipPivot('admin'));
    $member->update(['current_workspace_id' => $this->workspace->id]);
    offerOnePage();
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once()
        ->withArgs(fn ($account, int $channels): bool => $channels === 6);

    finishOnePage($member->fresh())->assertSessionHasNoErrors();

    expect($this->workspace->socialAccounts()->count())->toBe(6);
});

test('a member at a legacy cap is told the owner has to move the plan', function (): void {
    chargedChannelsAccount(Slug::Socials, 30);
    $member = User::factory()->create(['account_id' => $this->account->id]);
    $this->workspace->members()->attach($member->id, membershipPivot('admin'));
    $member->update(['current_workspace_id' => $this->workspace->id]);
    offerOnePage();
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    finishOnePage($member->fresh(), confirmed: true)
        ->assertSessionHasErrors(['confirm_charge' => __('billing.channels.errors.owner_must_move', ['owner' => $this->owner->name])]);

    expect($this->workspace->socialAccounts()->count())->toBe(30);
});

test('an account without a subscription has to subscribe past the included channels', function (): void {
    SocialAccount::factory()->count(5)->create(['workspace_id' => $this->workspace->id]);
    offerOnePage();

    finishOnePage($this->owner, confirmed: true)->assertSessionHasErrors(['confirm_charge' => __('billing.channels.errors.subscribe')]);

    expect($this->workspace->socialAccounts()->count())->toBe(5);
});

test('a past due account cannot add a paid channel', function (): void {
    chargedChannelsAccount(Slug::Channels, 5, quantity: 5, status: StripeSubscription::STATUS_PAST_DUE);
    offerOnePage();
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    finishOnePage($this->owner, confirmed: true)->assertSessionHasErrors(['confirm_charge' => __('billing.channels.errors.past_due')]);
});

test('reconnecting a channel never asks to pay', function (): void {
    chargedChannelsAccount(Slug::Socials, 30);
    $existing = SocialAccount::factory()->facebook()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'p-old',
    ]);
    offerOnePage($existing, 'p-old');
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    finishOnePage($this->owner, id: 'p-old')
        ->assertSessionHasNoErrors()
        ->assertRedirect(PendingConnection::defaultReturnUrl());

    expect($this->workspace->socialAccounts()->count())->toBe(31)
        ->and($existing->fresh()->access_token)->toBe('page-token');
});

test('telegram issues a code past the subscription and charges when it links', function (): void {
    chargedChannelsAccount(Slug::Channels, 5, quantity: 5);
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    $this->actingAs($this->owner)
        ->postJson(route('app.social.telegram.connect'))
        ->assertOk()
        ->assertJsonStructure(['code', 'nonce']);
});

test('telegram on a legacy cap needs the move confirmed before issuing its code', function (): void {
    chargedChannelsAccount(Slug::Socials, 30);
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    $this->actingAs($this->owner)
        ->postJson(route('app.social.telegram.connect'))
        ->assertConflict()
        ->assertExactJson(['charge' => ['channels' => 31]]);
});

test('telegram on a legacy cap moves the plan on the channels it has once confirmed, and charges the new one when it links', function (): void {
    Queue::fake([ShrinkChannelQuantity::class]);
    chargedChannelsAccount(Slug::Socials, 30);
    $applyChannelCount = $this->mock(ApplyChannelCount::class);
    $applyChannelCount->shouldReceive('movePlan')->once();
    $applyChannelCount->shouldNotReceive('execute');

    $this->actingAs($this->owner)
        ->postJson(route('app.social.telegram.connect'), ['confirm_charge' => true])
        ->assertOk();

    Queue::assertNotPushed(ShrinkChannelQuantity::class);
});

test('telegram on a legacy cap whose card is declined on the move issues no code and gives nothing back', function (): void {
    Queue::fake([ShrinkChannelQuantity::class]);
    chargedChannelsAccount(Slug::Socials, 30);
    $this->mock(ApplyChannelCount::class)->shouldReceive('movePlan')->once()->andThrow(ChannelChargeRefused::chargeRefused());

    $this->actingAs($this->owner)
        ->postJson(route('app.social.telegram.connect'), ['confirm_charge' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['confirm_charge' => __('billing.channels.errors.charge_refused')])
        ->assertJsonMissingPath('code');

    Queue::assertNotPushed(ShrinkChannelQuantity::class);
});

test('reconnecting telegram never asks to pay', function (): void {
    chargedChannelsAccount(Slug::Channels, 5, quantity: 5);
    $telegram = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Telegram]);
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    $this->actingAs($this->owner)
        ->postJson(route('app.social.telegram.connect', ['reconnect' => $telegram->id]))
        ->assertOk();
});

test('reconnecting an Instagram card through the other login is not charged as a new channel', function (): void {
    chargedChannelsAccount(Slug::Channels, 5, quantity: 6);
    $instagram = SocialAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'platform' => Platform::Instagram,
        'platform_user_id' => 'app-scoped-1',
        'meta' => ['ig_user_id' => '17841400000000001'],
    ]);
    startSocialConnect($this->workspace, Platform::InstagramFacebook, $instagram)->offer([
        PendingConnection::identity(Platform::InstagramFacebook, '17841400000000001', 'Brand', 'brand', null, 'business', [
            'display_name' => 'Brand',
            'access_token' => 'page-token',
            'refresh_token' => null,
            'token_expires_at' => null,
            'scopes' => ['instagram_basic', 'instagram_content_publish'],
            'meta' => [],
        ]),
    ]);
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    $this->actingAs($this->owner)
        ->from(route('app.social.connect.show', Platform::InstagramFacebook))
        ->post(route('app.social.connect.finish', Platform::InstagramFacebook), [
            'identities' => ['instagram-facebook:17841400000000001'],
        ])
        ->assertSessionHasNoErrors();

    expect($this->workspace->socialAccounts()->count())->toBe(6)
        ->and($instagram->fresh()->platform)->toBe(Platform::InstagramFacebook);
});

function chargeAdminMember(): User
{
    $member = User::factory()->create(['account_id' => test()->account->id]);
    test()->workspace->members()->attach($member->id, membershipPivot('admin'));
    $member->update(['current_workspace_id' => test()->workspace->id]);

    return $member->fresh();
}

function offerPages(array $ids): void
{
    startSocialConnect(test()->workspace, Platform::Facebook)->offer(array_map(
        fn (string $id): array => PendingConnection::identity(Platform::Facebook, $id, "Page {$id}", null, null, 'page', [
            'display_name' => "Page {$id}",
            'access_token' => 'page-token',
            'refresh_token' => null,
            'token_expires_at' => null,
            'scopes' => ['pages_manage_posts'],
            'meta' => ['page_id' => $id],
        ]),
        $ids,
    ));
}

test('telegram refuses a code before issuing it when the channel cannot be added', function (Closure $setUp, Closure $actor, string $message): void {
    $setUp();
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    $actor()
        ->postJson(route('app.social.telegram.connect'), ['confirm_charge' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['confirm_charge' => __($message, ['owner' => test()->owner->name])]);
})->with([
    'a member at a legacy cap' => [
        fn () => chargedChannelsAccount(Slug::Socials, 30),
        fn () => test()->actingAs(chargeAdminMember()),
        'billing.channels.errors.owner_must_move',
    ],
    'an admin impersonating the owner' => [
        fn () => chargedChannelsAccount(Slug::Channels, 5, quantity: 5),
        fn () => test()->actingAs(test()->owner)->withSession([Impersonation::SESSION_KEY => 'admin-id']),
        'billing.channels.errors.owner_must_add',
    ],
    'a past due account' => [
        fn () => chargedChannelsAccount(Slug::Channels, 5, quantity: 5, status: StripeSubscription::STATUS_PAST_DUE),
        fn () => test()->actingAs(test()->owner),
        'billing.channels.errors.past_due',
    ],
    'an account without a subscription past the included channels' => [
        fn () => SocialAccount::factory()->count(5)->create(['workspace_id' => test()->workspace->id]),
        fn () => test()->actingAs(test()->owner),
        'billing.channels.errors.subscribe',
    ],
]);

test('an admin impersonating the owner never adds a paid channel', function (): void {
    chargedChannelsAccount(Slug::Channels, 5, quantity: 5);
    offerOnePage();
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    $this->withSession([Impersonation::SESSION_KEY => 'admin-id']);

    finishOnePage($this->owner, confirmed: true)
        ->assertSessionHasErrors(['confirm_charge' => __('billing.channels.errors.owner_must_add', ['owner' => $this->owner->name])]);

    expect($this->workspace->socialAccounts()->count())->toBe(5);
});

test('picking several new pages charges each of them at once', function (): void {
    chargedChannelsAccount(Slug::Channels, 5, quantity: 5);
    offerPages(['p-1', 'p-2', 'p-3']);
    $this->mock(ApplyChannelCount::class)->shouldReceive('execute')->once()
        ->withArgs(fn ($account, int $channels): bool => $channels === 8);

    $this->actingAs($this->owner)
        ->from(route('app.social.connect.show', Platform::Facebook))
        ->post(route('app.social.connect.finish', Platform::Facebook), [
            'identities' => ['facebook:p-1', 'facebook:p-2', 'facebook:p-3'],
        ])
        ->assertSessionHasNoErrors();

    expect($this->workspace->socialAccounts()->count())->toBe(8);
});

test('a self-hosted install connects past any plan without charging', function (?Slug $slug): void {
    config(['trypost.self_hosted' => true]);
    $this->account->update(['plan_id' => Plan::where('slug', $slug)->value('id')]);
    SocialAccount::factory()->count(35)->create(['workspace_id' => $this->workspace->id]);
    offerOnePage();
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute', 'movePlan');

    finishOnePage($this->owner)->assertSessionHasNoErrors();

    expect($this->workspace->socialAccounts()->count())->toBe(36);
})->with([
    'no plan' => [null],
    'a legacy plan' => [Slug::Socials],
    'the per-channel plan' => [Slug::Channels],
]);

test('a self-hosted install issues the telegram code past any plan without asking', function (): void {
    config(['trypost.self_hosted' => true]);
    $this->account->update(['plan_id' => Plan::where('slug', Slug::Socials)->value('id')]);
    SocialAccount::factory()->count(30)->create(['workspace_id' => $this->workspace->id]);
    $this->mock(ApplyChannelCount::class)->shouldNotReceive('execute', 'movePlan');

    $this->actingAs($this->owner)
        ->postJson(route('app.social.telegram.connect'))
        ->assertOk()
        ->assertJsonStructure(['code', 'nonce']);
});
