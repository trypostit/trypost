<?php

declare(strict_types=1);

namespace App\Http\Middleware\App;

use App\Actions\Auth\LogoutAndInvalidateSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LogoutBlockedUser
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isBlocked() !== true) {
            return $next($request);
        }

        LogoutAndInvalidateSession::execute($request);

        return redirect()->route('login')->withErrors(['email' => __('auth.blocked')]);
    }
}
