<?php

declare(strict_types=1);

namespace App\Http\Middleware\App;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureChannelsReviewed
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('app.billing.*')) {
            return $next($request);
        }

        if (! $request->user()?->account?->mustReviewChannels()) {
            return $next($request);
        }

        return redirect()->route('app.billing.channels.review');
    }
}
