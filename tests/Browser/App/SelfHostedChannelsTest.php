<?php

declare(strict_types=1);

use App\Actions\Billing\ApplyChannelCount;
use App\Actions\Billing\PreviewChannelCharge;
use App\Enums\Plan\Slug;
use App\Models\Plan;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Stripe\Subscription as StripeSubscription;

beforeEach(function () {
    config(['trypost.self_hosted' => true]);
    test()->mock(PreviewChannelCharge::class)->shouldNotReceive('execute');
    test()->mock(ApplyChannelCount::class)->shouldNotReceive('execute', 'movePlan');
});

function selfHostedOwnerPastEveryCap(): User
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['account_id' => $user->account_id, 'user_id' => $user->id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    $user->account->update(['plan_id' => Plan::where('slug', Slug::Socials)->value('id')]);
    subscribeAccount($user->account, ['stripe_status' => StripeSubscription::STATUS_PAST_DUE]);
    SocialAccount::factory()->count(35)->create(['workspace_id' => $workspace->id]);

    return $user->fresh();
}

function selfHostedFacebookPage(): void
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
            ['id' => 'page-36', 'name' => 'Bakery Thirty-Six', 'picture' => ['data' => ['url' => null]], 'access_token' => 'token-36'],
        ]]),
        "{$graphApi}/*" => Http::response(['id' => 'fb-user', 'name' => 'Owner']),
    ]);
}

test('a self-hosted install past every plan opens the app with no review and no payment notice', function () {
    $this->actingAs(selfHostedOwnerPastEveryCap());

    $page = visit(route('app.calendar'));
    waitFor($page, '@app-content-shell');

    $page->assertPathIs((string) parse_url(route('app.calendar'), PHP_URL_PATH))
        ->assertDontSee(__('billing.past_due_notice.title'))
        ->assertNoJavaScriptErrors();
});

test('a self-hosted install past every plan opens the networks without asking to pay', function () {
    $this->actingAs(selfHostedOwnerPastEveryCap());

    $page = visit(route('app.workspace.channels'));
    waitFor($page, '@channels-connect');
    $page->click('@channels-connect');
    waitFor($page, '@connect-channel-telegram');

    $page->assertMissing('@channel-charge-dialog')->assertNoJavaScriptErrors();
});

test('a self-hosted install past every plan gets the telegram code without asking to pay', function () {
    config()->set('trypost.platforms.telegram.bot_username', 'TryPost_Bot');
    $this->actingAs(selfHostedOwnerPastEveryCap());

    $page = visit(route('app.workspace.channels'));
    waitFor($page, '@channels-connect');
    $page->click('@channels-connect');
    waitFor($page, '@connect-channel-telegram');
    $page->click('@connect-channel-telegram');
    waitFor($page, '@telegram-connect-command');

    $page->assertMissing('@channel-charge-dialog')
        ->assertMissing('@telegram-connect-error')
        ->assertNoJavaScriptErrors();
});

test('a self-hosted install past every plan connects straight from the network login', function () {
    $owner = selfHostedOwnerPastEveryCap();
    $this->actingAs($owner);
    selfHostedFacebookPage();

    $page = visit(route('app.social.facebook.connect', ['return_to' => (string) parse_url(route('app.workspace.channels'), PHP_URL_PATH)]));
    waitFor($page, '@connect-finish');
    $page->click('@connect-finish');
    waitFor($page, '@goal-flow');

    $page->assertMissing('@channel-charge-dialog')
        ->assertMissing('@connect-charge-error')
        ->assertNoJavaScriptErrors();

    expect($owner->currentWorkspace->socialAccounts()->count())->toBe(36);
});
