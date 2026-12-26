<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyChannelCount;
use App\Actions\Billing\PreviewChannelCharge;
use App\Dto\Billing\ChannelCharge;
use App\Dto\Billing\ChannelPriceTier;
use App\Enums\Plan\Slug;
use App\Exceptions\Billing\ChannelChargeRefused;
use App\Http\Controllers\App\ChannelConnectCheckController;
use App\Models\Account;
use App\Models\Plan;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Stripe\Exception\CardException;
use Stripe\Subscription as StripeSubscription;

beforeEach(function (): void {
    config(['trypost.self_hosted' => false]);
});

function channelChargeOwner(int $channels): User
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['account_id' => $user->account_id, 'user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $user->account->update(['plan_id' => Plan::where('slug', Slug::Channels)->value('id')]);
    subscribeAccount($user->account, ['quantity' => 5]);
    SocialAccount::factory()->count($channels)->create(['workspace_id' => $workspace->id]);

    return $user->fresh();
}

function channelChargeFacebookPage(): void
{
    $login = new SocialiteUser;
    $login->map(['id' => 'fb-user', 'name' => 'Owner']);
    $login->setToken('fb-user-token');

    $stub = Mockery::mock();
    $stub->shouldReceive('redirect')->andReturn(Mockery::mock([
        'getTargetUrl' => route('app.social.facebook.callback', ['code' => 'code-1']),
    ]));
    $stub->shouldReceive('user')->andReturn($login);
    $stub->shouldIgnoreMissing($stub);

    Socialite::shouldReceive('driver')->with('facebook')->andReturn($stub);

    $graphApi = config('trypost.platforms.facebook.graph_api');

    Http::fake([
        "{$graphApi}/me/permissions*" => Http::response(['data' => [
            ['permission' => 'pages_show_list', 'status' => 'granted'],
            ['permission' => 'pages_manage_posts', 'status' => 'granted'],
        ]]),
        "{$graphApi}/me/businesses*" => Http::response(['data' => []]),
        "{$graphApi}/me/accounts*" => Http::response(['data' => [
            ['id' => 'page-6', 'name' => 'Bakery Six', 'picture' => ['data' => ['url' => null]], 'access_token' => 'token-6'],
        ]]),
        "{$graphApi}/*" => Http::response(['id' => 'fb-user', 'name' => 'Owner']),
    ]);
}

function channelChargePreview(): void
{
    test()->mock(PreviewChannelCharge::class)
        ->shouldReceive('execute')
        ->andReturn(new ChannelCharge('$74.80', '$94.00', [
            new ChannelPriceTier(1, 5, '$19.00', true, 5, '$19.00', '$3.80'),
            new ChannelPriceTier(6, 100, '$3.00', false, 26, '$78.00', '$3.00'),
            new ChannelPriceTier(101, null, '$1.00', false, 0, '$0.00', '$1.00'),
        ]));
}

function legacyOwnerAtCap(): User
{
    $owner = channelChargeOwner(30);
    $owner->account->update(['plan_id' => Plan::where('slug', Slug::Socials)->value('id')]);

    return $owner->fresh();
}

function openConnectFromChannels(User $user): mixed
{
    test()->actingAs($user);

    $page = visit(route('app.workspace.channels'));
    waitFor($page, '@channels-connect');
    $page->click('@channels-connect');

    return $page;
}

test('connecting a channel past the included ones on the per-channel plan charges without asking', function (): void {
    $owner = channelChargeOwner(5);
    test()->mock(PreviewChannelCharge::class)->shouldNotReceive('execute');
    test()->mock(ApplyChannelCount::class)
        ->shouldReceive('execute')
        ->once()
        ->withArgs(fn (Account $account, int $channels): bool => $account->is($owner->account) && $channels === 6);
    test()->actingAs($owner);
    channelChargeFacebookPage();

    $page = visit(route('app.social.facebook.connect', ['return_to' => route('app.workspace.channels', absolute: false)]));
    waitFor($page, '@connect-finish');
    $page->click('@connect-finish');
    waitFor($page, '@goal-flow');

    $page->assertMissing('@channel-charge-dialog')->assertNoJavaScriptErrors();

    expect($owner->currentWorkspace->socialAccounts()->count())->toBe(6);
});

test('a legacy plan at its cap is asked to move before picking a network, and moves once the owner agrees', function (): void {
    $owner = legacyOwnerAtCap();
    channelChargePreview();
    test()->mock(ApplyChannelCount::class)
        ->shouldReceive('movePlan')
        ->once()
        ->withArgs(fn (Account $account): bool => $account->is($owner->account));

    $page = openConnectFromChannels($owner);
    waitForOpen($page, '@channel-charge-dialog');
    waitFor($page, '@channel-charge-monthly');

    $page->assertMissing('@connect-channel-telegram')
        ->assertSeeIn('@channel-charge-title', __('billing.channels.dialog.title'))
        ->assertSeeIn('@channel-charge-monthly', '$94.00')
        ->assertSeeIn('@channel-charge-due-now', '$74.80')
        ->assertSeeIn('@channel-charge-monthly-detail', trans_choice('billing.channels.dialog.monthly_detail', 31, ['count' => 31]))
        ->assertSee(__('billing.channels.dialog.due_now_detail'))
        ->assertSeeIn('@channel-charge-tier-1', __('billing.channels.dialog.tier_range', ['from' => 1, 'to' => 5]))
        ->assertSeeIn('@channel-charge-tier-1', __('billing.channels.dialog.tier_flat', ['amount' => '$19.00']))
        ->assertSeeIn('@channel-charge-tier-6', __('billing.channels.dialog.tier_each', ['amount' => '$3.00']))
        ->assertSeeIn('@channel-charge-tier-101', __('billing.channels.dialog.tier_onward', ['from' => 101]))
        ->assertSeeIn('@channel-charge-tier-101', __('billing.channels.dialog.tier_each', ['amount' => '$1.00']))
        ->assertSeeIn('@channel-charge-acknowledge', __('billing.channels.dialog.acknowledge', ['amount' => '$94.00']));
    waitFor($page, '@channel-charge-tier-6 @channel-charge-current-tier');
    $page->assertMissing('@channel-charge-tier-1 @channel-charge-current-tier')
        ->assertMissing('@channel-charge-tier-101 @channel-charge-current-tier');
    waitForState($page, '@channel-charge-confirm', 'element.disabled');

    $page->click('@channel-charge-acknowledge');
    waitForState($page, '@channel-charge-confirm', '! element.disabled');
    $page->click('@channel-charge-confirm');
    waitForGone($page, '@channel-charge-dialog');
    waitFor($page, '@connect-channel-telegram');

    $page->assertNoJavaScriptErrors();
});

test('declining the move closes the dialog without opening the networks', function (): void {
    $owner = legacyOwnerAtCap();
    channelChargePreview();
    test()->mock(ApplyChannelCount::class)->shouldNotReceive('movePlan');

    $page = openConnectFromChannels($owner);
    waitFor($page, '@channel-charge-cancel');
    $page->click('@channel-charge-cancel');
    waitForGone($page, '@channel-charge-dialog');

    $page->assertMissing('@connect-channel-telegram')->assertNoJavaScriptErrors();
});

test('a declined card on the move says the plan did not change', function (): void {
    $owner = legacyOwnerAtCap();
    channelChargePreview();
    test()->mock(ApplyChannelCount::class)
        ->shouldReceive('movePlan')
        ->andThrow(ChannelChargeRefused::chargeRefused(CardException::factory('Your card was declined.', 402)));

    $page = openConnectFromChannels($owner);
    waitFor($page, '@channel-charge-monthly');
    $page->click('@channel-charge-acknowledge');
    waitForState($page, '@channel-charge-confirm', '! element.disabled');
    $page->click('@channel-charge-confirm');
    waitForText($page, '[data-sonner-toast]', __('billing.channels.errors.move_refused'));

    $page->assertMissing('@connect-channel-telegram')->assertNoJavaScriptErrors();
});

test('an admin who is not the owner is told the owner has to move the plan', function (): void {
    $owner = legacyOwnerAtCap();
    $admin = User::factory()->create(['account_id' => $owner->account_id]);
    $owner->currentWorkspace->members()->attach($admin->id, membershipPivot('admin'));
    $admin->update(['current_workspace_id' => $owner->current_workspace_id]);
    test()->mock(PreviewChannelCharge::class)->shouldNotReceive('execute');

    $page = openConnectFromChannels($admin->fresh());
    waitForText($page, '[data-sonner-toast]', __('billing.channels.errors.owner_must_move', ['owner' => $owner->name]));

    $page->assertMissing('@channel-charge-dialog')
        ->assertMissing('@connect-channel-telegram')
        ->assertNoJavaScriptErrors();
});

test('telegram on the per-channel plan issues its code without asking', function (): void {
    config()->set('trypost.platforms.telegram.bot_username', 'TryPost_Bot');
    $owner = channelChargeOwner(5);
    test()->mock(PreviewChannelCharge::class)->shouldNotReceive('execute');

    $page = openConnectFromChannels($owner);
    waitFor($page, '@connect-channel-telegram');
    $page->click('@connect-channel-telegram');
    waitFor($page, '@telegram-connect-command');

    $page->assertMissing('@channel-charge-dialog')->assertNoJavaScriptErrors();
});

test('telegram shows why a channel cannot be added when the last payment failed', function (): void {
    config()->set('trypost.platforms.telegram.bot_username', 'TryPost_Bot');
    $owner = channelChargeOwner(5);
    $owner->account->subscription('default')->update(['stripe_status' => StripeSubscription::STATUS_PAST_DUE]);

    $page = openConnectFromChannels($owner);
    waitFor($page, '@connect-channel-telegram');
    $page->click('@connect-channel-telegram');
    waitForText($page, '@telegram-connect-error', __('billing.channels.errors.past_due'));

    $page->assertMissing('@telegram-connect-command')->assertNoJavaScriptErrors();
});

function finishFacebookPageFrom(User $owner): mixed
{
    test()->actingAs($owner);
    channelChargeFacebookPage();

    $page = visit(route('app.social.facebook.connect', ['return_to' => route('app.workspace.channels', absolute: false)]));
    waitFor($page, '@connect-finish');
    $page->click('@connect-finish');

    return $page;
}

test('the move dialog says when the price could not load and loads it again on retry', function (): void {
    $owner = legacyOwnerAtCap();
    test()->mock(PreviewChannelCharge::class)->shouldReceive('execute')->andReturn(
        null,
        new ChannelCharge('$74.80', '$94.00', [new ChannelPriceTier(1, 5, '$19.00', true, 5, '$19.00', '$3.80')]),
    );

    $page = openConnectFromChannels($owner);
    waitForOpen($page, '@channel-charge-dialog');
    waitFor($page, '@channel-charge-load-failed');

    $page->assertMissing('@channel-charge-monthly');
    waitForState($page, '@channel-charge-confirm', 'element.disabled');

    $page->click('@channel-charge-retry');
    waitFor($page, '@channel-charge-monthly');

    $page->assertSeeIn('@channel-charge-monthly', '$94.00')
        ->assertMissing('@channel-charge-load-failed')
        ->assertNoJavaScriptErrors();
});

test('a legacy plan at its cap reached straight from the network login asks on the confirmation page and connects once agreed', function (): void {
    $owner = legacyOwnerAtCap();
    channelChargePreview();
    test()->mock(ApplyChannelCount::class)->shouldReceive('execute')->once()
        ->withArgs(fn (Account $account, int $channels): bool => $account->is($owner->account) && $channels === 31)
        ->andReturnUsing(fn () => $owner->account->forceFill(['plan_id' => Plan::perChannel()->id])->save() && $owner->account->load('plan'));

    $page = finishFacebookPageFrom($owner);
    waitForOpen($page, '@channel-charge-dialog');
    waitFor($page, '@channel-charge-monthly');

    $page->click('@channel-charge-acknowledge');
    waitForState($page, '@channel-charge-confirm', '! element.disabled');
    $page->click('@channel-charge-confirm');
    waitFor($page, '@goal-flow');

    $page->assertNoJavaScriptErrors();

    expect($owner->currentWorkspace->socialAccounts()->count())->toBe(31);
});

test('a refused card on the confirmation page says why and connects nothing', function (): void {
    $owner = channelChargeOwner(5);
    test()->mock(ApplyChannelCount::class)->shouldReceive('execute')->andThrow(ChannelChargeRefused::chargeRefused(
        CardException::factory('Your card was declined.', 402, null, null, null, 'card_declined'),
    ));

    $page = finishFacebookPageFrom($owner);
    waitForText($page, '@connect-charge-error', __('billing.channels.errors.charge_refused'));

    $page->assertNoJavaScriptErrors();

    expect($owner->currentWorkspace->socialAccounts()->count())->toBe(5);
});

test('a past due account on the confirmation page is told to update its card', function (): void {
    $owner = channelChargeOwner(5);
    $owner->account->subscription('default')->update(['stripe_status' => StripeSubscription::STATUS_PAST_DUE]);
    test()->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    $page = finishFacebookPageFrom($owner);
    waitForText($page, '@connect-charge-error', __('billing.channels.errors.past_due'));

    $page->assertNoJavaScriptErrors();
});

test('a connect check that fails still opens the networks, and telegram then asks before moving a legacy plan', function (): void {
    config()->set('trypost.platforms.telegram.bot_username', 'TryPost_Bot');
    $owner = legacyOwnerAtCap();
    channelChargePreview();
    app()->bind(ChannelConnectCheckController::class, fn () => throw new RuntimeException('check unavailable'));
    test()->mock(ApplyChannelCount::class)->shouldReceive('movePlan')->once()
        ->withArgs(fn (Account $account): bool => $account->is($owner->account));

    $page = openConnectFromChannels($owner);
    waitFor($page, '@connect-channel-telegram');
    $page->click('@connect-channel-telegram');
    waitForOpen($page, '@channel-charge-dialog');
    waitFor($page, '@channel-charge-monthly');

    $page->click('@channel-charge-acknowledge');
    waitForState($page, '@channel-charge-confirm', '! element.disabled');
    $page->click('@channel-charge-confirm');
    waitFor($page, '@telegram-connect-command');

    $page->assertNoJavaScriptErrors();
});

test('reconnecting a channel on a legacy plan at its cap never asks to move', function (bool $asOwner): void {
    config()->set('trypost.platforms.telegram.bot_username', 'TryPost_Bot');
    $owner = legacyOwnerAtCap();
    $expired = SocialAccount::factory()->telegram()->tokenExpired()->create(['workspace_id' => $owner->current_workspace_id, 'position' => -1]);
    $owner->currentWorkspace->socialAccounts()->whereKeyNot($expired->id)->latest('id')->first()->delete();
    $user = $owner;

    if (! $asOwner) {
        $user = User::factory()->create(['account_id' => $owner->account_id]);
        $owner->currentWorkspace->members()->attach($user->id, membershipPivot('admin'));
        $user->update(['current_workspace_id' => $owner->current_workspace_id]);
    }

    test()->mock(PreviewChannelCharge::class)->shouldNotReceive('execute');
    test()->actingAs($user->fresh());

    $page = visit(route('app.workspace.channels'));
    waitFor($page, "@channel-reconnect-{$expired->id}");
    $page->click("@channel-reconnect-{$expired->id}");
    waitFor($page, '@telegram-connect-command');

    $page->assertMissing('@channel-charge-dialog')
        ->assertMissing('[data-sonner-toast]')
        ->assertNoJavaScriptErrors();
})->with(['owner' => [true], 'admin' => [false]]);
