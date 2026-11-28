<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Support\Auth\Impersonation;
use Illuminate\Auth\Events\Login;

class ForgetImpersonationOnLogin
{
    /**
     * A session left behind by an impersonation that ended without Stop (the
     * user was deleted) must not mark the next sign-in in that browser.
     * Starting an impersonation sets the mark again right after its login.
     */
    public function handle(Login $event): void
    {
        if (! app()->bound('session')) {
            return;
        }

        session()->forget(Impersonation::SESSION_KEY);
    }
}
