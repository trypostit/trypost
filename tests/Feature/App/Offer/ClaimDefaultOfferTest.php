<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\Offer;
use App\Models\User;
use App\Support\Admin\Impersonation;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

beforeEach(function () {
    config(['trypost.self_hosted' => false]);

    $this->default = Offer::factory()->asDefault()->create(['slug' => 'fm1']);
});

function registerWithoutOfferLink(string $email, array $query = []): Account
{
    if (filled($query)) {
        test()->get(route('register', $query));
    }

    test()->followingRedirects()->post(route('register.store'), [
        'name' => 'Default Offer User',
        'email' => $email,
        'password' => strongPassword(),
        'locale' => 'en',
    ]);

    return User::query()->where('email', $email)->firstOrFail()->account;
}

test('a guest who registers without an offer link gets the default', function () {
    $account = registerWithoutOfferLink('default@example.com');

    expect($account->offers()->pluck('offers.id')->all())->toBe([$this->default->id])
        ->and($account->currentOffer()->is($this->default))->toBeTrue();
});

test('a guest who signs up with google without an offer link gets the default', function () {
    config(['trypost.google_auth_enabled' => true]);
    $this->get(route('auth.google.redirect'));

    $socialiteUser = new SocialiteUser;
    $socialiteUser->id = 'g-default';
    $socialiteUser->name = 'Google Default';
    $socialiteUser->email = 'google-default@example.com';
    Socialite::shouldReceive('driver')->with('google-auth')->andReturn($driver = Mockery::mock());
    $driver->shouldReceive('user')->andReturn($socialiteUser);

    $this->followingRedirects()->get(route('auth.google.callback'));

    expect(User::query()->where('email', 'google-default@example.com')->firstOrFail()->account->offers()->pluck('offers.id')->all())
        ->toBe([$this->default->id]);
});

test('an offer link wins over the default', function () {
    $campaign = Offer::factory()->create(['slug' => 'bf26']);

    $account = registerWithoutOfferLink('campaign@example.com', ['offer' => 'bf26']);

    expect($account->offers()->pluck('offers.id')->all())->toBe([$campaign->id]);
});

test('a link visited after the default was claimed wins as the latest claim', function () {
    Offer::factory()->create(['slug' => 'bf26']);
    $owner = offerTestOwner();

    $this->actingAs($owner)->get(route('app.welcome.plan'));
    $this->travel(1)->minute();
    $this->actingAs($owner)->get(route('app.welcome.plan', ['offer' => 'bf26']));

    expect($owner->account->offers()->count())->toBe(2)
        ->and($owner->account->currentOffer()->slug)->toBe('bf26');
});

test('an owner whose only claim ended gets the default', function () {
    $owner = offerTestOwner();
    $owner->account->offers()->attach(Offer::factory()->expired()->create(), ['claimed_at' => now()->subDay()]);

    $this->actingAs($owner)->get(route('app.welcome.plan'));

    expect($owner->account->currentOffer()->is($this->default))->toBeTrue();
});

test('an owner whose only claim was redeemed gets the default', function () {
    $owner = offerTestOwner();
    $owner->account->offers()->attach(Offer::factory()->create(), ['claimed_at' => now()->subDay(), 'redeemed_at' => now()->subDay()]);

    $this->actingAs($owner)->get(route('app.welcome.plan'));

    expect($owner->account->currentOffer()->is($this->default))->toBeTrue();
});

test('an owner with a usable claim does not get the default', function () {
    $owner = offerTestOwner();
    $claimed = Offer::factory()->create();
    $owner->account->offers()->attach($claimed, ['claimed_at' => now()]);

    $this->actingAs($owner)->get(route('app.welcome.plan'));

    expect($owner->account->offers()->pluck('offers.id')->all())->toBe([$claimed->id]);
});

test('nothing is claimed when no offer is the default', function () {
    $this->default->update(['is_default' => false]);

    expect(registerWithoutOfferLink('nodefault@example.com')->offers()->count())->toBe(0);
});

test('turning the default off keeps it for the owners who claimed it and claims it for nobody after', function () {
    $before = registerWithoutOfferLink('before@example.com');
    $this->default->update(['is_default' => false]);
    auth()->logout();

    $after = registerWithoutOfferLink('after@example.com');

    expect($before->currentOffer()->is($this->default))->toBeTrue()
        ->and($after->offers()->count())->toBe(0);
});

test('switching the default to another offer keeps the old one for the owners who claimed it', function () {
    $before = registerWithoutOfferLink('before-switch@example.com');
    $this->default->update(['is_default' => false]);
    $next = Offer::factory()->asDefault()->create(['slug' => 'ft7d']);
    auth()->logout();

    $after = registerWithoutOfferLink('after-switch@example.com');

    expect($before->currentOffer()->is($this->default))->toBeTrue()
        ->and($after->currentOffer()->is($next))->toBeTrue();
});

test('a default that has not started or has ended is not claimed', function (array $dates) {
    $this->default->update($dates);

    expect(registerWithoutOfferLink('unavailable@example.com')->offers()->count())->toBe(0);
})->with([
    'not started' => fn (): array => ['starts_at' => now()->addDay()],
    'ended' => fn (): array => ['starts_at' => now()->subDays(10), 'ends_at' => now()->subDay()],
]);

test('a full default is not claimed', function () {
    $this->default->update(['max_redemptions' => 1]);
    $this->default->accounts()->attach(Account::factory()->create(), ['claimed_at' => now(), 'redeemed_at' => now()]);

    expect(registerWithoutOfferLink('full@example.com')->offers()->count())->toBe(0);
});

test('a former customer is not given a first-subscription default', function () {
    $this->default->update(['first_subscription_only' => true]);
    $owner = offerTestOwner();
    offerTestSubscribe($owner->account, 'canceled');

    $this->actingAs($owner)->get(route('app.welcome.plan'));

    expect($owner->account->offers()->count())->toBe(0);
});

test('an owner with an active subscription does not get the default', function () {
    $owner = offerTestOwner();
    offerTestSubscribe($owner->account);

    $this->actingAs($owner)->get(route('app.calendar'));

    expect($owner->account->offers()->count())->toBe(0);
});

test('a member who is not the owner does not get the default for the account', function () {
    $owner = offerTestOwner();
    $member = User::factory()->create(['account_id' => $owner->account_id]);

    $this->actingAs($member)->get(route('app.welcome.subscription-required'));

    expect($owner->account->offers()->count())->toBe(0);
});

test('self-hosted never claims the default', function () {
    config(['trypost.self_hosted' => true]);
    $owner = offerTestOwner();

    $this->actingAs($owner)->get(route('app.calendar'));

    expect($owner->account->offers()->count())->toBe(0);
});

test('an owner with an active subscription runs no query on offers', function () {
    $owner = offerTestOwner();
    offerTestSubscribe($owner->account);
    $statements = collect();
    DB::listen(fn (QueryExecuted $query) => $statements->push(Str::lower($query->sql)));

    $this->actingAs($owner)->get(route('app.calendar'));

    expect($statements->filter(fn (string $sql): bool => Str::contains($sql, 'offers'))->all())->toBe([]);
});

test('an admin impersonating an owner does not claim the default for them', function () {
    $owner = offerTestOwner();

    $this->actingAs($owner)
        ->withSession([Impersonation::SESSION_KEY => admin()->id])
        ->get(route('app.welcome.plan'));

    expect($owner->account->offers()->count())->toBe(0);
});

test('with no default, an owner without a subscription runs a single query on offers', function () {
    $this->default->update(['is_default' => false]);
    $owner = offerTestOwner();
    $statements = collect();
    DB::listen(fn (QueryExecuted $query) => $statements->push(Str::lower($query->sql)));

    $this->actingAs($owner)->get(route('app.welcome.plan'));

    expect($statements->filter(fn (string $sql): bool => Str::contains($sql, ['"offers"', '`offers`']))->count())->toBe(1);
});

test('a link claimed just before the default, as two requests race, still wins', function () {
    $campaign = Offer::factory()->create(['slug' => 'bf26']);
    $owner = offerTestOwner();
    $owner->account->offers()->attach($campaign, ['claimed_at' => now()]);
    $owner->account->offers()->attach($this->default, ['claimed_at' => now()->addSecond()]);

    expect($owner->account->currentOffer()->is($campaign))->toBeTrue();
});
