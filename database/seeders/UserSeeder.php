<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\User\CreateUser;
use App\Models\User;
use App\Support\Auth\PasswordRequirements;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        if (User::query()->exists()) {
            $this->command->info('UserSeeder: a user already exists, skipping.');

            return;
        }

        if (filled(config('trypost.first_user.email'))) {
            $this->createConfiguredUser();

            return;
        }

        CreateUser::execute([
            'name' => 'Admin',
            'email' => 'admin@trypost.it',
            'password' => 'password',
            'email_verified_at' => now(),
        ]);

        $this->command->info('Admin account created — change the password on first login:');
        $this->command->line('  email:    admin@trypost.it');
        $this->command->line('  password: password');
    }

    /**
     * Creates the account TRYPOST_ADMIN_* configure, held to the same email and
     * password rules as signup.
     */
    private function createConfiguredUser(): void
    {
        /** @var array{name: string, email: string, password: string} $firstUser */
        $firstUser = Validator::make(
            [
                'name' => filled(config('trypost.first_user.name')) ? config('trypost.first_user.name') : 'Admin',
                'email' => config('trypost.first_user.email'),
                'password' => config('trypost.first_user.password'),
            ],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
                'password' => ['required', 'string', PasswordRequirements::rule()],
            ],
        )->validate();

        CreateUser::execute([
            ...$firstUser,
            'email_verified_at' => now(),
        ]);

        $this->command->info("UserSeeder: account created for {$firstUser['email']}.");
    }
}
