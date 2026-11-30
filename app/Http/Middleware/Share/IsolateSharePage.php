<?php

declare(strict_types=1);

namespace App\Http\Middleware\Share;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The share token sits in the URL, so these pages load no tracking or
 * marketing script and tell the browser not to cache them or pass them on
 * as a referrer.
 */
class IsolateSharePage
{
    public function handle(Request $request, Closure $next): Response
    {
        Inertia::share('tracking', false);

        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
