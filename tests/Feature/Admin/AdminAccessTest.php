<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    config()->set('trypost.admin.emails', ['admin@trypost.test']);
});

test('a guest is sent to login from the admin', function () {
    $this->get(route('admin.users.index'))
        ->assertRedirect(route('login'));
});

test('a user not in ADMIN_EMAILS is forbidden', function () {
    $user = User::factory()->create(['email' => 'someone@trypost.test']);

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertForbidden();
});

test('an unverified email in ADMIN_EMAILS can open the admin', function () {
    $user = User::factory()->unverified()->create(['email' => 'admin@trypost.test']);

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('admin/users/Index'));
});

test('a user who changes their email to an admin one in another case is forbidden', function () {
    admin(['email' => 'admin@trypost.test']);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('app.profile.update'), ['name' => $user->name, 'email' => 'Admin@TryPost.test'])
        ->assertSessionHasErrors('email');

    $this->actingAs($user->refresh())
        ->get(route('admin.users.index'))
        ->assertForbidden();
});

test('an admin in ADMIN_EMAILS sees the admin, whatever the case of the email', function () {
    $admin = User::factory()->create(['email' => 'Admin@TryPost.test']);

    $this->actingAs($admin)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/users/Index')
            ->where('postHogCapture', false)
        );
});

test('an empty ADMIN_EMAILS closes the admin to everyone', function () {
    config()->set('trypost.admin.emails', []);
    $user = User::factory()->create(['email' => 'admin@trypost.test']);

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertForbidden();
});

test('horizon follows ADMIN_EMAILS regardless of email verification', function () {
    $admin = User::factory()->unverified()->create(['email' => 'admin@trypost.test']);
    $user = User::factory()->create(['email' => 'someone@trypost.test']);

    expect(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($user)->allows('viewHorizon'))->toBeFalse();
});
