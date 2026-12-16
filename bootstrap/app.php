<?php

declare(strict_types=1);

use App\Http\Middleware\Admin\EncryptAdminHistory;
use App\Http\Middleware\Admin\EnsureAdminEnabled;
use App\Http\Middleware\Api\LoadWorkspaceFromToken;
use App\Http\Middleware\App\CaptureOffer;
use App\Http\Middleware\App\EnsureRegistrationEnabled;
use App\Http\Middleware\App\HandleInertiaRequests;
use App\Http\Middleware\App\RestrictBlockedUserAccess;
use App\Http\Middleware\App\SetLocale;
use App\Support\Billing\ConfigureSubscriptionCheckout;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use League\OAuth2\Server\Exception\OAuthServerException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function (): void {
            Route::group([], base_path('routes/stateless-webhook.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['sidebar_state', ConfigureSubscriptionCheckout::AFFILIATE_REFERRAL_KEY]);

        $middleware->web(append: [
            SetLocale::class,
            RestrictBlockedUserAccess::class,
            CaptureOffer::class,
            EncryptAdminHistory::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: EnsureAdminEnabled::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: RestrictBlockedUserAccess::class);

        $middleware->alias([
            'workspace.token' => LoadWorkspaceFromToken::class,
            'registration.enabled' => EnsureRegistrationEnabled::class,
        ]);

        $middleware->preventRequestForgery(except: [
            'stripe/*',
            'telegram/webhook',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson());

        $exceptions->dontReportWhen(function (Throwable $e) {
            return $e instanceof OAuthServerException && $e->getHttpStatusCode() < 500;
        });

        $exceptions->renderable(function (TooManyRequestsHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $retryAfter = $e->getHeaders()['Retry-After'] ?? null;
                $message = $retryAfter
                    ? "Rate limit exceeded. Please retry after {$retryAfter} seconds."
                    : 'Rate limit exceeded. Please try again later.';

                return response()->json([
                    'name' => 'rate_limit_exceeded',
                    'message' => $message,
                ], 429)->withHeaders($e->getHeaders());
            }
        });

        $exceptions->render(function (DomainException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
        });
    })->create();
