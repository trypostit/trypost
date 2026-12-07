<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

test('seeder creates the admin user and a workspace when database is empty', function () {
    expect(User::count())->toBe(0);

    $this->seed(UserSeeder::class);

    $admin = User::where('email', 'admin@trypost.it')->first();

    expect($admin)->not->toBeNull();
    expect($admin->account_id)->not->toBeNull();
    expect($admin->workspaces()->count())->toBe(1);
});

test('seeder is idempotent when a user already exists', function () {
    User::factory()->create();

    $this->seed(UserSeeder::class);

    expect(User::where('email', 'admin@trypost.it')->exists())->toBeFalse();
});

test('seeder creates the configured first account instead of the default admin', function () {
    config(['trypost.first_user' => [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'password' => 'Analytical-Engine-1843',
    ]]);

    $this->seed(UserSeeder::class);

    $user = User::where('email', 'ada@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Ada Lovelace')
        ->and(Hash::check('Analytical-Engine-1843', $user->password))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->workspaces()->count())->toBe(1)
        ->and(User::where('email', 'admin@trypost.it')->exists())->toBeFalse();
});

test('seeder refuses a configured first account without a strong password', function (?string $password) {
    config(['trypost.first_user' => [
        'name' => 'Admin',
        'email' => 'ada@example.com',
        'password' => $password,
    ]]);

    expect(fn () => $this->seed(UserSeeder::class))->toThrow(ValidationException::class)
        ->and(User::count())->toBe(0);
})->with([null, '', 'password', 'short-1A!']);

test('seeder refuses a configured first account with an invalid email', function () {
    config(['trypost.first_user' => [
        'name' => 'Admin',
        'email' => 'not-an-email',
        'password' => 'Analytical-Engine-1843',
    ]]);

    expect(fn () => $this->seed(UserSeeder::class))->toThrow(ValidationException::class)
        ->and(User::count())->toBe(0);
});

test('automatic bootstrap never creates the development account for a blank email', function (?string $email) {
    config(['trypost.first_user.email' => $email]);

    putenv('TRYPOST_BOOTSTRAP_FIRST_USER=1');

    try {
        expect(fn () => $this->seed(UserSeeder::class))->toThrow(ValidationException::class)
            ->and(User::count())->toBe(0);
    } finally {
        putenv('TRYPOST_BOOTSTRAP_FIRST_USER');
    }
})->with([null, '   ']);

test('seeder leaves an install with users alone even when the configured account is invalid', function () {
    User::factory()->create();

    config(['trypost.first_user' => [
        'name' => 'Admin',
        'email' => 'ada@example.com',
        'password' => null,
    ]]);

    $this->seed(UserSeeder::class);

    expect(User::count())->toBe(1);
});
