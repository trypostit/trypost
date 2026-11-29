<?php

declare(strict_types=1);

namespace App\Http\Middleware\App;

use App\Actions\Auth\LogoutAndInvalidateSession;
use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LogoutBlockedUser
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $redirect = self::redirectIfBlocked($request->user());

        if ($redirect === null) {
            return $next($request);
        }

        LogoutAndInvalidateSession::execute($request);

        return $redirect;
    }

    public static function redirectIfBlocked(?User $user): ?RedirectResponse
    {
        if ($user?->isBlocked() === true) {
            return redirect()->route('login.blocked');
        }

        return null;
    }
}
