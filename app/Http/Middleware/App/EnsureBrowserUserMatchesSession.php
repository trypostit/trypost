<?php

declare(strict_types=1);

namespace App\Http\Middleware\App;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBrowserUserMatchesSession
{
    /** @param Closure(Request): (Response) $next */
    public function handle(Request $request, Closure $next): Response
    {
        $browserUser = $request->header('X-TryPost-Browser-User');

        if ($request->isMethodSafe() || $browserUser === null) {
            return $next($request);
        }

        if ($browserUser === ($request->user()?->getAuthIdentifier() ?? 'guest')) {
            return $next($request);
        }

        return response(status: Response::HTTP_CONFLICT, headers: ['X-TryPost-Browser-User-Changed' => '1']);
    }
}
