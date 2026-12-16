<?php

declare(strict_types=1);

namespace App\Listeners\Admin;

use App\Support\Admin\Impersonation;
use Illuminate\Auth\Events\Login;
use Inertia\Inertia;

class ForgetImpersonationOnLogin
{
    /** A sign-in after an impersonation that never stopped must not inherit its marker or its history. */
    public function handle(Login $event): void
    {
        if (blank(session()->pull(Impersonation::SESSION_KEY))) {
            return;
        }

        Inertia::clearHistory();
    }
}
