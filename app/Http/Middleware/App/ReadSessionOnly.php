<?php

declare(strict_types=1);

namespace App\Http\Middleware\App;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laravel saves the session after every request, which drops the validation
 * errors flashed for the next page. A background poll landing between a refused
 * save and that page would take them; StartSession only skips the save of a
 * precognitive request.
 */
class ReadSessionOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('precognitive', true);

        return $next($request);
    }
}
