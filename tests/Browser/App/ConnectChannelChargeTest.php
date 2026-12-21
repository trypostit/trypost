<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyChannelCount;
use App\Actions\Billing\PreviewChannelCharge;
use App\Dto\Billing\ChannelCharge;
use App\Enums\Plan\Slug;
use App\Models\Account;
use App\Models\Plan;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

beforeEach(function () {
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
        ->andReturn(new ChannelCharge('$2.10', '$22.00'));
}

function openFacebookChargeDialog(User $owner): mixed
{
    test()->actingAs($owner);
    channelChargeFacebookPage();

    $page = visit(route('app.social.facebook.connect', ['return_to' => (string) parse_url(route('app.workspace.channels'), PHP_URL_PATH)]));
    waitFor($page, '@connect-finish');
    $page->click('@connect-finish');
    waitForOpen($page, '@channel-charge-dialog');
    waitFor($page, '@channel-charge-due-now');

    return $page;
}

test('connecting a channel past the included ones shows the new price and charges once confirmed', function () {
    $owner = channelChargeOwner(5);
    channelChargePreview();
    test()->mock(ApplyChannelCount::class)
        ->shouldReceive('execute')
        ->once()
        ->withArgs(fn (Account $account, int $channels): bool => $account->is($owner->account) && $channels === 6);

    $page = openFacebookChargeDialog($owner);

    $page->assertSeeIn('@channel-charge-title', __('billing.channels.dialog.add_title'))
        ->assertSeeIn('@channel-charge-description', __('billing.channels.dialog.add_description', ['included' => 5, 'count' => 6, 'monthly' => '$22.00']))
        ->assertSeeIn('@channel-charge-due-now', __('billing.channels.dialog.due_now', ['amount' => '$2.10']))
        ->assertSeeIn('@channel-charge-confirm', __('billing.channels.dialog.add_confirm'));

    $page->click('@channel-charge-confirm');
    waitFor($page, '@goal-flow');

    expect($owner->currentWorkspace->socialAccounts()->count())->toBe(6);

    $page->assertNoJavaScriptErrors();
});

test('cancelling the new price leaves the channel unconnected', function () {
    $owner = channelChargeOwner(5);
    channelChargePreview();
    test()->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    $page = openFacebookChargeDialog($owner);

    $page->click('@channel-charge-cancel');
    waitForGone($page, '@channel-charge-dialog');

    $page->assertVisible('@connect-finish')->assertNoJavaScriptErrors();

    expect($owner->currentWorkspace->socialAccounts()->count())->toBe(5);
});

test('a legacy plan at its cap asks to move to the plan billed per channel', function () {
    $owner = channelChargeOwner(30);
    $owner->account->update(['plan_id' => Plan::where('slug', Slug::Socials)->value('id')]);
    channelChargePreview();
    test()->mock(ApplyChannelCount::class)->shouldNotReceive('execute');

    $page = openFacebookChargeDialog($owner->fresh());

    $page->assertSeeIn('@channel-charge-title', __('billing.channels.dialog.move_title'))
        ->assertSeeIn('@channel-charge-description', __('billing.channels.dialog.move_description', ['included' => 30, 'count' => 31, 'monthly' => '$22.00']))
        ->assertSeeIn('@channel-charge-confirm', __('billing.channels.dialog.move_confirm'))
        ->assertNoJavaScriptErrors();
});

test('telegram asks for the new price before issuing its code, and cancelling goes back to the networks', function () {
    config()->set('trypost.platforms.telegram.bot_username', 'TryPost_Bot');
    $owner = channelChargeOwner(5);
    channelChargePreview();
    test()->mock(ApplyChannelCount::class)
        ->shouldReceive('execute')
        ->once()
        ->withArgs(fn (Account $account, int $channels): bool => $channels === 6);
    $this->actingAs($owner);

    $page = visit(route('app.workspace.channels'));
    waitFor($page, '@channels-connect');
    $page->click('@channels-connect');
    waitFor($page, '@connect-channel-telegram');
    $page->click('@connect-channel-telegram');
    waitFor($page, '@channel-charge-due-now');

    $page->click('@channel-charge-cancel');
    waitFor($page, '@connect-channel-telegram');

    $page->click('@connect-channel-telegram');
    waitFor($page, '@channel-charge-confirm');
    waitFor($page, '@channel-charge-due-now');
    $page->click('@channel-charge-confirm');
    waitFor($page, '@telegram-connect-command');

    $page->assertNoJavaScriptErrors();
});
