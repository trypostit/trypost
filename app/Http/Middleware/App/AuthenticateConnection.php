<?php

declare(strict_types=1);

namespace App\Http\Middleware\App;

use App\Support\Social\PendingConnection;
use Closure;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateConnection
{
    public function __construct(private readonly Authenticate $authenticate) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (filled(PendingConnection::current()?->shareLink())) {
            return $next($request);
        }

        return $this->authenticate->handle($request, $next);
    }
}
