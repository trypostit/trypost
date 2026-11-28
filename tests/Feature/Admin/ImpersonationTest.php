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
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->admin = admin(['name' => 'Admin']);
});

test('an admin impersonates a user and lands in the app as them', function () {
    $user = workspaceOwner(['name' => 'Grace']);

    $this->actingAs($this->admin)
        ->post(route('admin.users.impersonation.store', $user))
        ->assertRedirect(route('app.calendar'));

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
        ->withSession([Impersonation::SESSION_KEY => $this->admin->id])
        ->delete(route('app.impersonation.destroy'))
        ->assertRedirect(route('admin.users.show', $user));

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

test('an admin cannot impersonate another admin, a blocked user or themselves, and nothing is recorded', function (Closure $target, string $message) {
    config()->set('trypost.admin.emails', [$this->admin->email, 'other@trypost.test']);

    $this->actingAs($this->admin)
        ->post(route('admin.users.impersonation.store', $target()))
        ->assertSessionHasErrors(['user' => $message]);

    $this->assertAuthenticatedAs($this->admin);
    expect(session()->has(Impersonation::SESSION_KEY))->toBeFalse()
        ->and(Activity::query()->exists())->toBeFalse();
})->with([
    'another admin' => [fn (): User => User::factory()->create(['email' => 'other@trypost.test']), 'You cannot view the app as an admin.'],
    'themselves' => [fn (): User => test()->admin, 'You cannot view the app as an admin.'],
    'a blocked user' => [fn (): User => User::factory()->blocked()->create(), 'Unblock this user before viewing the app as them.'],
]);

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

test('the session an admin impersonates from stays theirs, out of the user sessions', function () {
    config(['session.driver' => 'database']);
    $user = workspaceOwner();

    $this->actingAs($this->admin)
        ->post(route('admin.users.impersonation.store', $user))
        ->assertRedirect(route('app.calendar'));

    expect(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $this->admin->id)->exists())->toBeTrue();
});

test('signing in again in a browser left marked by an impersonation that never stopped clears the mark', function () {
    $user = workspaceOwner();

    $this->withSession([Impersonation::SESSION_KEY => $this->admin->id])
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect();

    $this->assertAuthenticatedAs($user);
    expect(session()->has(Impersonation::SESSION_KEY))->toBeFalse();
});

test('starting an impersonation keeps its mark after its own sign-in', function () {
    $user = workspaceOwner();

    $this->actingAs($this->admin)->post(route('admin.users.impersonation.store', $user));

    expect(session(Impersonation::SESSION_KEY))->toBe($this->admin->id);
});
