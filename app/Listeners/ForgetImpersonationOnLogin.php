<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Support\Auth\Impersonation;
use Illuminate\Auth\Events\Login;
use Inertia\Inertia;

class ForgetImpersonationOnLogin
{
    /**
     * A new sign-in after an interrupted impersonation clears its session
     * marker and the browser history from that impersonation.
     */
    public function handle(Login $event): void
    {
        if (! app()->bound('session') || ! session()->has(Impersonation::SESSION_KEY)) {
            return;
        }

        session()->forget(Impersonation::SESSION_KEY);
        Inertia::clearHistory();
    }
}
