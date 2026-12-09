<?php

declare(strict_types=1);

namespace App\Http\Middleware\App;

use App\Support\Wallet\WalletBilling;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWalletBilling
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(WalletBilling::applies(), Response::HTTP_NOT_FOUND);

        return $next($request);
    }
}
