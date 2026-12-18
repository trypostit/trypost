<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\SocialAccount\Platform;
use App\Services\Social\Meta\UnifiedInstagramOAuth;
use App\Support\Social\PendingConnection;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class InstagramUnifiedController extends SocialController
{
    protected Platform $platform = Platform::InstagramFacebook;

    public function connect(Request $request): Response
    {
        $this->ensurePlatformEnabled();
        $workspace = $request->user()->currentWorkspace;
        $this->authorize('manageAccounts', $workspace);
        $this->rememberConnectSession($request, $workspace);

        try {
            return Inertia::location(app(UnifiedInstagramOAuth::class)->start($request));
        } catch (Throwable $exception) {
            Log::warning('Instagram Unified Login could not start', ['exception_type' => $exception::class]);

            return $this->failConnection('error_connecting');
        }
    }

    public function callback(Request $request): RedirectResponse
    {
        $oauth = app(UnifiedInstagramOAuth::class);
        $code = $oauth->consumeCode($request);
        $workspace = $this->connectWorkspace($request);
        if ($code === null) {
            return $this->failConnection('error_connecting');
        }

        try {
            $grant = $oauth->exchange($code);
            if (blank(data_get($grant, 'accounts'))) {
                return $this->failConnection('error_connecting');
            }
            $identities = collect(data_get($grant, 'accounts'))->map(fn (array $profile): array => PendingConnection::identity(
                $this->platform,
                (string) data_get($profile, 'id'),
                data_get($profile, 'name', data_get($profile, 'username')),
                data_get($profile, 'username'),
                data_get($profile, 'profile_picture_url'),
                $this->platform->identityType()->value,
                [
                    'username' => data_get($profile, 'username'),
                    'display_name' => data_get($profile, 'name', data_get($profile, 'username')),
                    'access_token' => data_get($grant, 'token'),
                    'refresh_token' => null,
                    'token_expires_at' => transform(data_get($grant, 'expires_at'), fn (int $expiry): CarbonImmutable => CarbonImmutable::createFromTimestamp($expiry)),
                    'scopes' => data_get($grant, 'scopes'),
                    'meta' => [
                        'auth_flow' => 'instagram_unified',
                        'client_business_id' => data_get($grant, 'business_id'),
                        'config_id' => (string) config('services.instagram_unified.config_id'),
                        'ig_user_id' => (string) data_get($profile, 'id'),
                    ],
                ],
            ))->all();

            return $this->offerIdentities($workspace, $identities, $this->reconnectAccount($workspace));
        } catch (Throwable $exception) {
            Log::warning('Instagram Unified Login failed', ['exception_type' => $exception::class, ...$oauth->diagnostics()]);

            return $this->failConnection('error_connecting');
        }
    }
}
