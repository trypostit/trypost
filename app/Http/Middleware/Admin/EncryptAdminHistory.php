<?php

declare(strict_types=1);

namespace App\Http\Middleware\Admin;

use App\Support\Admin\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EncryptAdminHistory
{
    /**
     * What an admin sees, in the admin or viewing the app as someone else,
     * must not stay readable in the browser history after they sign out.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->seenByAnAdmin($request)) {
            Inertia::encryptHistory();
        }

        return $next($request);
    }

    private function seenByAnAdmin(Request $request): bool
    {
        if (Impersonation::isActive()) {
            return true;
        }

        return (bool) $request->user()?->canAccessAdmin();
    }
}
