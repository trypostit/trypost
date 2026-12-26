<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    config()->set('admin.emails', ['admin@trypost.test']);
});

test('a guest is sent to login from the admin', function (): void {
    $this->get(route('admin.users.index'))
        ->assertRedirect(route('login'));
});

test('an email in ADMIN_EMAILS opens the admin, verified or not, in any case', function (string $email): void {
    $user = User::factory()->unverified()->create(['email' => $email]);

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/users/Index')
            ->where('tracking', false));
})->with(['admin@trypost.test', 'Admin@TryPost.test']);

test('an address written with capitals in ADMIN_EMAILS still opens the admin', function (): void {
    config()->set('admin.emails', ['Admin@TryPost.test']);
    $user = User::factory()->create(['email' => 'admin@trypost.test']);

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertOk();
});

test('an email outside ADMIN_EMAILS is forbidden', function (array $adminEmails): void {
    config()->set('admin.emails', $adminEmails);
    $user = User::factory()->create(['email' => 'someone@trypost.test']);

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertForbidden();
})->with([
    'another email is listed' => [['admin@trypost.test']],
    'the list is empty' => [[]],
]);

test('a user who changes their email to an admin one in another case is forbidden', function (): void {
    admin(['email' => 'admin@trypost.test']);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('app.profile.update'), ['name' => $user->name, 'email' => 'Admin@TryPost.test'])
        ->assertSessionHasErrors('email');

    expect($user->refresh()->email)->not->toBe('Admin@TryPost.test');
});

test('horizon follows ADMIN_EMAILS regardless of email verification', function (): void {
    $admin = User::factory()->unverified()->create(['email' => 'admin@trypost.test']);
    $user = User::factory()->create(['email' => 'someone@trypost.test']);

    expect(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($user)->allows('viewHorizon'))->toBeFalse();
});
