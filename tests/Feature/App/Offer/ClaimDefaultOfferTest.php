<?php

declare(strict_types=1);

use App\Actions\Offer\ClaimOffer;
use App\Http\Middleware\App\CaptureOffer;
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

    expect($statements->filter(fn (string $sql): bool => Str::contains($sql, 'offers'))->count())->toBe(1);
});

test('a link to the default offer, clicked after another offer, wins as the latest claim', function () {
    $campaign = Offer::factory()->create(['slug' => 'bf26']);
    $owner = offerTestOwner();
    $owner->account->offers()->attach($campaign, ['claimed_at' => now()]);
    $this->travel(1)->minute();

    $this->actingAs($owner)->get(route('app.welcome.plan', ['offer' => 'fm1']));

    expect($owner->account->currentOffer()->is($this->default))->toBeTrue();
});

test('marking an offer as the default does not change the offer of accounts that already claimed it', function () {
    $this->default->update(['is_default' => false]);
    $older = Offer::factory()->create(['slug' => 'bf26']);
    $newer = Offer::factory()->create(['slug' => 'spring']);
    $owner = offerTestOwner();
    $owner->account->offers()->attach($older, ['claimed_at' => now()->subDay()]);
    $owner->account->offers()->attach($newer, ['claimed_at' => now()]);

    $newer->update(['is_default' => true]);

    expect($owner->account->currentOffer()->is($newer))->toBeTrue();
});

function accountLockLevel(Closure $claim): ?int
{
    $level = null;
    DB::listen(function (QueryExecuted $query) use (&$level): void {
        $sql = Str::lower($query->sql);

        if (blank($level) && Str::contains($sql, 'accounts') && Str::endsWith($sql, 'for update')) {
            $level = DB::transactionLevel();
        }
    });

    $claim();

    return $level;
}

function claimLocksAccount(Closure $claim): bool
{
    return filled(accountLockLevel($claim));
}

test('a link claim locks the account, so a default claim in parallel waits for it', function () {
    $owner = offerTestOwner();
    Offer::factory()->create(['slug' => 'bf26']);

    expect(claimLocksAccount(fn () => ClaimOffer::execute($owner->account, 'bf26')))->toBeTrue()
        ->and($owner->account->offers()->count())->toBe(1);
});

test('a default claim locks the account before checking its offers again', function () {
    $owner = offerTestOwner();

    expect(claimLocksAccount(fn () => ClaimOffer::executeDefault($owner->account)))->toBeTrue()
        ->and($owner->account->currentOffer()->is($this->default))->toBeTrue();
});

test('the default claim gives up when the account holds a usable offer by the time it gets the lock', function () {
    $owner = offerTestOwner();
    $campaign = Offer::factory()->create(['slug' => 'bf26']);
    $account = $owner->account;
    $claimedMeanwhile = false;
    DB::listen(function (QueryExecuted $query) use ($account, $campaign, &$claimedMeanwhile): void {
        if ($claimedMeanwhile || ! Str::endsWith(Str::lower($query->sql), 'for update') || ! Str::contains(Str::lower($query->sql), 'accounts')) {
            return;
        }

        $claimedMeanwhile = true;
        DB::table('account_offer')->insert(['account_id' => $account->id, 'offer_id' => $campaign->id, 'claimed_at' => now()]);
    });

    expect(ClaimOffer::executeDefault($account))->toBeNull()
        ->and($account->offers()->pluck('offers.id')->all())->toBe([$campaign->id]);
});

test('a link on the owner\'s request is claimed instead of the offer waiting in the session', function () {
    $waiting = Offer::factory()->create(['slug' => 'waiting']);
    $link = Offer::factory()->create(['slug' => 'bf26']);
    $owner = offerTestOwner();

    $this->actingAs($owner)
        ->withSession([CaptureOffer::SESSION_KEY => $waiting->slug])
        ->get(route('app.welcome.plan', ['offer' => 'bf26']))
        ->assertSessionMissing(CaptureOffer::SESSION_KEY);

    expect($owner->account->offers()->pluck('offers.id')->all())->toBe([$link->id]);
});

test('an owner whose offer link cannot be claimed sees the default on that same page', function () {
    completeWelcomeThroughSoftware($owner = offerTestOwner());

    $this->actingAs($owner->fresh())
        ->get(route('app.welcome.plan', ['offer' => 'unknown']))
        ->assertInertia(fn ($page) => $page->where('offer.key', 'fm1'));
});

test('an owner whose waiting offer ended sees the default on that same page', function () {
    $ended = Offer::factory()->create(['slug' => 'ended', 'ends_at' => now()->addMinute()]);
    completeWelcomeThroughSoftware($owner = offerTestOwner());
    $this->travel(2)->minutes();

    $this->actingAs($owner->fresh())
        ->withSession([CaptureOffer::SESSION_KEY => $ended->slug])
        ->get(route('app.welcome.plan'))
        ->assertInertia(fn ($page) => $page->where('offer.key', 'fm1'));
});

test('an owner on a no-card trial gets a default that is not for first subscriptions only, for Subscribe now', function () {
    $owner = offerTestOwner();
    $owner->account->update(['trial_ends_at' => now()->addDays(3)]);
    $owner->account->offers()->attach(Offer::factory()->trial(7)->withoutCard()->firstSubscriptionOnly()->create(['slug' => 'ft7dnc']), ['claimed_at' => now()->subDays(4), 'redeemed_at' => now()->subDays(4)]);

    $this->actingAs($owner)->get(route('app.calendar'));

    expect($owner->account->currentOffer(withTrial: false)->is($this->default))->toBeTrue();
});

test('an owner on a no-card trial does not get a default for first subscriptions only', function () {
    $this->default->update(['first_subscription_only' => true]);
    $owner = offerTestOwner();
    $owner->account->update(['trial_ends_at' => now()->addDays(3)]);
    $trial = Offer::factory()->trial(7)->withoutCard()->firstSubscriptionOnly()->create(['slug' => 'ft7dnc']);
    $owner->account->offers()->attach($trial, ['claimed_at' => now()->subDays(4), 'redeemed_at' => now()->subDays(4)]);

    $this->actingAs($owner)->get(route('app.calendar'));

    expect($owner->account->offers()->pluck('offers.id')->all())->toBe([$trial->id]);
});

test('a link claimed a moment after the default, in the same second, wins as the latest claim', function () {
    $campaign = Offer::factory()->create(['slug' => 'bf26']);
    $owner = offerTestOwner();
    $second = now()->startOfSecond();
    $this->travelTo($second->addMilliseconds(100));
    ClaimOffer::executeDefault($owner->account);
    $this->travelTo($second->addMilliseconds(200));

    ClaimOffer::execute($owner->account, 'bf26');

    expect($owner->account->offers()->count())->toBe(2)
        ->and($owner->account->currentOffer()->is($campaign))->toBeTrue();
});

test('moving the default after two claims in the same second keeps the latest claim', function () {
    $campaign = Offer::factory()->create(['slug' => 'bf26']);
    $owner = offerTestOwner();
    $second = now()->startOfSecond();
    $this->travelTo($second->addMilliseconds(100));
    ClaimOffer::executeDefault($owner->account);
    $this->travelTo($second->addMilliseconds(200));
    ClaimOffer::execute($owner->account, 'bf26');

    $this->default->update(['is_default' => false]);
    $campaign->update(['is_default' => true]);

    expect($owner->account->currentOffer()->is($campaign))->toBeTrue();
});

test('a default claim locks the account inside a transaction of its own', function () {
    $owner = offerTestOwner();
    $baseline = DB::transactionLevel();

    expect(accountLockLevel(fn () => ClaimOffer::executeDefault($owner->account)))->toBeGreaterThan($baseline);
});

test('an owner with a usable claim takes no lock on the account', function () {
    $owner = offerTestOwner();
    $owner->account->offers()->attach(Offer::factory()->create(['slug' => 'bf26']), ['claimed_at' => now()]);

    expect(claimLocksAccount(fn () => ClaimOffer::executeDefault($owner->account)))->toBeFalse();
});

test('a default that is not available takes no lock on the account', function () {
    $this->default->update(['ends_at' => now()->subMinute()]);
    $owner = offerTestOwner();

    expect(claimLocksAccount(fn () => ClaimOffer::executeDefault($owner->account)))->toBeFalse();
});
