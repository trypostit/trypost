<?php

declare(strict_types=1);

use App\Actions\Admin\RecordAction;
use App\Jobs\PostHog\CaptureAccountEvent;
use App\Models\Activity;
use App\Models\User;
use App\Support\Admin\Impersonation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Support\Header;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->admin = admin(['name' => 'Admin']);
});

test('an admin impersonates a user and lands in the app as them', function (): void {
    $user = workspaceOwner(['name' => 'Grace']);

    $this->actingAs($this->admin)
        ->withSession(['canva_oauth' => ['state' => 'pending']])
        ->post(route('admin.users.impersonation.store', $user))
        ->assertRedirect(route('app.calendar'))
        ->assertSessionMissing('canva_oauth');

    $this->assertAuthenticatedAs($user);
    expect(session(Impersonation::SESSION_KEY))->toBe($this->admin->id)
        ->and(Activity::query()->inLog(RecordAction::LOG)->sole())
        ->event->toBe('impersonation.started');
});

test('the app shares the impersonation state alongside the signed-in user', function (): void {
    $user = workspaceOwner(['name' => 'Grace', 'email' => 'grace@example.test']);
    subscribeAccount($user->account);

    $this->actingAs($user)
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('impersonating', false)
            ->where('tracking', true)
        );

    $this->withSession([Impersonation::SESSION_KEY => $this->admin->id])
        ->get(route('app.calendar'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('impersonating', true)
            ->where('tracking', false)
            ->where('auth.user.name', 'Grace')
            ->where('auth.user.email', 'grace@example.test'),
        );
});

test('an admin cannot delete the account of the user they impersonate', function (): void {
    $user = workspaceOwner(['password' => null]);

    $this->actingAs($user)
        ->withSession([Impersonation::SESSION_KEY => $this->admin->id])
        ->delete(route('app.profile.destroy'), ['email_confirmation' => $user->email])
        ->assertForbidden();

    $this->assertModelExists($user);
    $this->assertModelExists($user->account);
});

test('stopping signs the admin back in and returns to the user page', function (): void {
    $user = workspaceOwner(['name' => 'Grace']);

    $this->actingAs($user)
        ->withSession([
            Impersonation::SESSION_KEY => $this->admin->id,
            'canva_oauth' => ['state' => 'pending'],
        ])
        ->delete(route('admin.impersonation.destroy'))
        ->assertRedirect(route('admin.users.show', $user))
        ->assertSessionMissing('canva_oauth');

    $this->assertAuthenticatedAs($this->admin);
    expect(session()->has(Impersonation::SESSION_KEY))->toBeFalse();

    $stopped = Activity::query()->where('event', 'impersonation.stopped')->sole();
    expect($stopped->causer->is($this->admin))->toBeTrue()
        ->and($stopped->subject->is($user))->toBeTrue();
});

test('stopping works after the admin left ADMIN_EMAILS and gives no admin access', function (): void {
    $user = workspaceOwner(['name' => 'Grace']);
    config()->set('admin.emails', []);

    $this->actingAs($user)
        ->withSession([Impersonation::SESSION_KEY => $this->admin->id])
        ->delete(route('admin.impersonation.destroy'))
        ->assertRedirect(route('app.calendar'));

    $this->assertAuthenticatedAs($this->admin);
    $this->get(route('admin.dashboard'))->assertForbidden();
});

test('an admin cannot impersonate another admin or themselves', function (Closure $target): void {
    config()->set('admin.emails', [$this->admin->email, 'other@trypost.test']);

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

test('the admin is told to unblock a user before impersonating them', function (): void {
    $user = User::factory()->blocked()->create();

    $this->actingAs($this->admin)
        ->post(route('admin.users.impersonation.store', $user))
        ->assertSessionHasErrors(['user' => 'Unblock this user before viewing the app as them.']);

    $this->assertAuthenticatedAs($this->admin);
    expect(session()->has(Impersonation::SESSION_KEY))->toBeFalse()
        ->and(Activity::query()->exists())->toBeFalse();
});

test('a user who is not impersonating cannot stop', function (): void {
    $user = workspaceOwner(['name' => 'Grace']);

    $this->actingAs($user)
        ->delete(route('admin.impersonation.destroy'))
        ->assertNotFound();
});

test('what a user does while an admin views the app as them sends nothing to PostHog', function (): void {
    enablePostHog();
    Queue::fake();
    $user = workspaceOwner(['name' => 'Grace']);
    subscribeAccount($user->account);
    $tour = ['tour' => 'publish.views', 'outcome' => 'completed', 'step' => 1, 'steps' => 1];

    $this->actingAs($user)->post(route('app.tours.store'), $tour)->assertNoContent();

    Queue::assertPushed(CaptureAccountEvent::class, 1);

    $this->actingAs($user)
        ->withSession([Impersonation::SESSION_KEY => $this->admin->id])
        ->post(route('app.tours.store'), $tour)
        ->assertNoContent();

    Queue::assertPushed(CaptureAccountEvent::class, 1);
});

test('the database session follows the signed-in user during impersonation', function (): void {
    config(['session.driver' => 'database']);
    $user = workspaceOwner();

    $this->actingAs($this->admin)
        ->post(route('admin.users.impersonation.store', $user))
        ->assertRedirect(route('app.calendar'));

    expect(DB::table('sessions')->where('id', session()->getId())->value('user_id'))->toBe($user->id);

    $this->delete(route('admin.impersonation.destroy'))
        ->assertRedirect(route('admin.users.show', $user));

    expect(DB::table('sessions')->where('id', session()->getId())->value('user_id'))->toBe($this->admin->id);
});

test('signing in again after an interrupted impersonation clears its mark and history', function (): void {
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

test('a profile update during impersonation applies to the impersonated user', function (): void {
    $user = workspaceOwner(['name' => 'Grace']);

    $this->actingAs($this->admin)
        ->post(route('admin.users.impersonation.store', $user))
        ->assertRedirect(route('app.calendar'));

    $this->put(route('app.profile.update'), ['name' => 'Updated', 'email' => $user->email])
        ->assertRedirect(route('app.profile.edit'));

    expect($user->fresh()->name)->toBe('Updated')
        ->and($this->admin->fresh()->name)->toBe('Admin');
});

test('the page omits the GTM container while impersonating', function (): void {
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

test('an admin page omits the GTM container', function (): void {
    config(['services.gtm.id' => 'GTM-TEST']);

    $this->actingAs($this->admin)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertDontSee('googletagmanager.com', escape: false);
});
