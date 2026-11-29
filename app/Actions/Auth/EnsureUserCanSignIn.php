<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;

class EnsureUserCanSignIn
{
    public static function execute(User $user): void
    {
        if ($user->isBlocked()) {
            throw new HttpResponseException(redirect()->route('login.blocked'));
        }
    }
}
