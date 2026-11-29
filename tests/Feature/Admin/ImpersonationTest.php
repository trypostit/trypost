<?php

declare(strict_types=1);

use App\Enums\Activity\LogName;
use App\Jobs\PostHog\CaptureAccountEvent;
use App\Models\Activity;
use App\Models\User;
use App\Services\PostHogService;
use App\Support\Auth\Impersonation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Support\Header;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->admin = admin(['name' => 'Admin']);
});

test('an admin impersonates a user and lands in the app as them', function () {
    $user = workspaceOwner(['name' => 'Grace']);

    $this->actingAs($this->admin)
        ->withSession(['canva_oauth' => ['state' => 'pending']])
        ->post(route('admin.users.impersonation.store', $user))
        ->assertRedirect(route('app.calendar'))
        ->assertSessionMissing('canva_oauth');

    $this->assertAuthenticatedAs($user);
    expect(session(Impersonation::SESSION_KEY))->toBe($this->admin->id)
        ->and(Activity::query()->inLog(LogName::Admin)->sole())
        ->event->toBe('impersonation.started');
});

test('the app shares who is being impersonated', function () {
    $user = workspaceOwner(['name' => 'Grace', 'email' => 'grace@example.test']);
    $user->account->forceFill(['trial_ends_at' => now()->addWeek()])->save();

    $this->actingAs($user)
        ->withSession([Impersonation::SESSION_KEY => $this->admin->id])
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('impersonating.name', 'Grace')
            ->where('impersonating.email', 'grace@example.test'),
        );
});

test('stopping signs the admin back in and returns to the user page', function () {
    $user = workspaceOwner(['name' => 'Grace']);

    $this->actingAs($user)
        ->withSession([
            Impersonation::SESSION_KEY => $this->admin->id,
            'canva_oauth' => ['state' => 'pending'],
        ])
        ->delete(route('app.impersonation.destroy'))
        ->assertRedirect(route('admin.users.show', $user))
        ->assertSessionMissing('canva_oauth');

    $this->assertAuthenticatedAs($this->admin);
    expect(session()->has(Impersonation::SESSION_KEY))->toBeFalse();

    $stopped = Activity::query()->where('event', 'impersonation.stopped')->sole();
    expect($stopped->causer->is($this->admin))->toBeTrue()
        ->and($stopped->subject->is($user))->toBeTrue();
});

test('stopping works after the admin left ADMIN_EMAILS and gives no admin access', function () {
    $user = workspaceOwner(['name' => 'Grace']);
    config()->set('trypost.admin.emails', []);

    $this->actingAs($user)
        ->withSession([Impersonation::SESSION_KEY => $this->admin->id])
        ->delete(route('app.impersonation.destroy'))
        ->assertRedirect(route('app.calendar'));

    $this->assertAuthenticatedAs($this->admin);
    $this->get(route('admin.users.index'))->assertForbidden();
});

test('an admin cannot impersonate another admin or themselves', function (Closure $target) {
    config()->set('trypost.admin.emails', [$this->admin->email, 'other@trypost.test']);

    $this->actingAs($this->admin)
        ->withHeader(Header::INERTIA, 'true')
        ->post(route('admin.users.impersonation.store', $target()))
        ->assertForbidden()
        ->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($this->admin);
    expect(session()->has(Impersonation::SESSION_KEY))->toBeFalse()
        ->and(Activity::query()->exists())->toBeFalse();
})->with([
    'another admin' => [fn (): User => User::factory()->unverified()->create(['email' => 'other@trypost.test'])],
    'themselves' => [fn (): User => test()->admin],
]);

test('the admin is told to unblock a user before impersonating them', function () {
    $user = User::factory()->blocked()->create();

    $this->actingAs($this->admin)
        ->post(route('admin.users.impersonation.store', $user))
        ->assertSessionHasErrors(['user' => 'Unblock this user before viewing the app as them.']);

    $this->assertAuthenticatedAs($this->admin);
    expect(session()->has(Impersonation::SESSION_KEY))->toBeFalse()
        ->and(Activity::query()->exists())->toBeFalse();
});

test('a user who is not impersonating cannot stop', function () {
    $user = workspaceOwner(['name' => 'Grace']);

    $this->actingAs($user)
        ->delete(route('app.impersonation.destroy'))
        ->assertNotFound();
});

test('nothing is sent to PostHog while impersonating', function () {
    config()->set('services.posthog.enabled', true);
    config()->set('services.posthog.api_key', 'phc_test');

    expect(PostHogService::isEnabled())->toBeTrue();

    session()->put(Impersonation::SESSION_KEY, $this->admin->id);

    expect(PostHogService::isEnabled())->toBeFalse()
        ->and(PostHogService::shouldTrack())->toBeFalse();
});

test('what a user does while an admin views the app as them sends nothing to PostHog', function () {
    enablePostHog();
    Queue::fake();
    $user = workspaceOwner(['name' => 'Grace']);
    $user->account->forceFill(['trial_ends_at' => now()->addWeek()])->save();
    $tour = ['tour' => 'publish.views', 'outcome' => 'completed', 'step' => 1, 'steps' => 1];

    $this->actingAs($user)->post(route('app.tours.store'), $tour)->assertNoContent();

    Queue::assertPushed(CaptureAccountEvent::class, 1);

    $this->actingAs($user)
        ->withSession([Impersonation::SESSION_KEY => $this->admin->id])
        ->post(route('app.tours.store'), $tour)
        ->assertNoContent();

    Queue::assertPushed(CaptureAccountEvent::class, 1);
});

test('the database session follows the signed-in user during impersonation', function () {
    config(['session.driver' => 'database']);
    $user = workspaceOwner();

    $this->actingAs($this->admin)
        ->post(route('admin.users.impersonation.store', $user))
        ->assertRedirect(route('app.calendar'));

    expect(DB::table('sessions')->where('id', session()->getId())->value('user_id'))->toBe($user->id);

    $this->delete(route('app.impersonation.destroy'))
        ->assertRedirect(route('admin.users.show', $user));

    expect(DB::table('sessions')->where('id', session()->getId())->value('user_id'))->toBe($this->admin->id);
});

test('signing in again after an interrupted impersonation clears its mark and history', function () {
    $user = workspaceOwner();
    subscribeAccount($user->account);

    $this->withSession([Impersonation::SESSION_KEY => $this->admin->id])
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('app.calendar'));

    $this->assertAuthenticatedAs($user);
    expect(session()->has(Impersonation::SESSION_KEY))->toBeFalse();
    $this->get(route('app.calendar'))
        ->assertOk()
        ->assertViewHas('page', fn (array $page): bool => data_get($page, 'clearHistory') === true);
});

test('starting an impersonation keeps its mark after its own sign-in', function () {
    $user = workspaceOwner();

    $this->actingAs($this->admin)->post(route('admin.users.impersonation.store', $user));

    expect(session(Impersonation::SESSION_KEY))->toBe($this->admin->id);
});

test('a profile update carries the identity the browser rendered', function (bool $currentIdentity) {
    $user = workspaceOwner(['name' => 'Grace']);
    $browserUser = $currentIdentity ? $user : $this->admin;

    $response = $this->actingAs($user)
        ->withSession([Impersonation::SESSION_KEY => $this->admin->id])
        ->put(route('app.profile.update'), ['name' => 'Updated', 'email' => $user->email], [
            'X-TryPost-Browser-User' => $browserUser->id,
        ]);

    if ($currentIdentity) {
        $response->assertRedirect(route('app.profile.edit'));
        expect($user->fresh()->name)->toBe('Updated');

        return;
    }

    $response->assertConflict()->assertHeader('X-TryPost-Browser-User-Changed', '1');
    expect($user->fresh()->name)->toBe('Grace');
})->with([
    'current identity' => true,
    'previous identity' => false,
]);

test('the page omits the GTM container while impersonating', function () {
    config(['services.gtm.id' => 'GTM-TEST']);
    $user = workspaceOwner();
    subscribeAccount($user->account);

    $this->actingAs($user)
        ->get(route('app.calendar'))
        ->assertOk()
        ->assertSee('googletagmanager.com/gtm.js', escape: false);

    $this->withSession([Impersonation::SESSION_KEY => $this->admin->id])
        ->get(route('app.calendar'))
        ->assertOk()
        ->assertDontSee('googletagmanager.com', escape: false);
});
