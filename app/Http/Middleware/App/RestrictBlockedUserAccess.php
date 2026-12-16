<?php

declare(strict_types=1);

namespace App\Http\Middleware\App;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class RestrictBlockedUserAccess
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (blank($user)) {
            return $next($request);
        }

        $onBlockedPage = $request->routeIs('login.blocked');

        if ($user->isBlocked()) {
            if ($onBlockedPage) {
                return $next($request);
            }

            Inertia::clearHistory();

            return redirect()->route('login.blocked', status: Response::HTTP_SEE_OTHER);
        }

        if ($onBlockedPage) {
            return redirect()->route('app.calendar');
        }

        return $next($request);
    }
}
