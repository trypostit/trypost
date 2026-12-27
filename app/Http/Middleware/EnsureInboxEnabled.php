<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\SocialAccount\Platform;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInboxEnabled
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Platform::inboxModuleEnabled(), Response::HTTP_NOT_FOUND);

        return $next($request);
    }
}
