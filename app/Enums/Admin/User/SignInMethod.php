<?php

declare(strict_types=1);

namespace App\Enums\Admin\User;

use App\Models\User;

enum SignInMethod: string
{
    case Google = 'google';
    case GitHub = 'github';
    case Email = 'email';

    /** @return list<self> */
    public static function forUser(User $user): array
    {
        $methods = [];

        if (filled($user->google_id)) {
            $methods[] = self::Google;
        }

        if (filled($user->github_id)) {
            $methods[] = self::GitHub;
        }

        if (filled($user->password)) {
            $methods[] = self::Email;
        }

        return $methods;
    }

    public function label(): string
    {
        return match ($this) {
            self::Google => 'Google',
            self::GitHub => 'GitHub',
            self::Email => 'Email and password',
        };
    }
}
