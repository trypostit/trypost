<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Wallet\WalletBilling;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWalletEnabled
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(WalletBilling::isEnabled(), Response::HTTP_NOT_FOUND);

        return $next($request);
    }
}
