<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform as SocialPlatform;
use App\Services\Social\Meta\GrantedPermissions;
use App\Services\Social\Meta\GraphPaginator;
use App\Support\ChannelPermissions;
use App\Support\Social\PendingConnection;
use Exception;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response as ClientResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\Response;

class InstagramUnifiedController extends SocialController
{
    protected string $driver = 'instagram-unified';

    protected SocialPlatform $platform = SocialPlatform::InstagramUnified;

    private const int ACCOUNT_LOOKUPS_PER_ROUND = 20;

    private const int ACCOUNT_WALK_SECONDS = 20;

    public function connect(Request $request): Response
    {
        $this->ensurePlatformEnabled();

        $workspace = $request->user()->currentWorkspace;

        $this->authorize('manageAccounts', $workspace);

        $this->rememberConnectSession($request, $workspace);

        $url = Socialite::driver($this->driver)
            ->redirectUrl(route('app.social.instagram-unified.callback'))
            ->redirect()
            ->getTargetUrl();

        return Inertia::location($url);
    }

    public function callback(Request $request): RedirectResponse
    {
        $workspace = $this->connectWorkspace($request);
        $reconnect = $this->reconnectAccount($workspace);

        try {
            $socialUser = Socialite::driver($this->driver)
                ->redirectUrl(route('app.social.instagram-unified.callback'))
                ->user();

            $scopes = $this->grantedScopes($socialUser->token);

            if (filled(ChannelPermissions::missingFrom($scopes, $this->platform, GatedFeature::Publish))) {
                return $this->failConnection(self::MISSING_PUBLISH_PERMISSION);
            }

            $accounts = GraphPaginator::all(
                "{$this->graphApi()}/me/assigned_instagram_accounts",
                ['fields' => 'id,username', 'access_token' => $socialUser->token],
                microtime(true) + self::ACCOUNT_WALK_SECONDS,
            );

            if ($accounts === []) {
                return $this->failConnection('no_instagram_unified_accounts');
            }

            $connectable = array_values(array_filter(
                $accounts,
                fn (array $account): bool => $this->connectableIdentities($workspace, [[
                    'platform' => $this->platform->value,
                    'platform_user_id' => (string) data_get($account, 'id'),
                ]], $reconnect) !== [],
            ));

            $identities = array_map(
                fn (array $account): array => $this->toIdentity($account, $scopes, $socialUser),
                $this->describeAccounts($connectable, $socialUser->token),
            );

            return $this->offerIdentities($workspace, $identities, $reconnect);
        } catch (Exception $e) {
            Log::error('Instagram Unified Login OAuth Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->failConnection('error_connecting');
        }
    }

    /**
     * @return list<string>
     */
    private function grantedScopes(string $token): array
    {
        $requested = $this->pendingForThisNetwork()?->requestedScopes() ?? ChannelPermissions::requestedScopes($this->platform);

        return GrantedPermissions::for($this->graphApi(), $token)->granted($requested);
    }

    /**
     * An account whose lookup failed keeps the handle the assigned list gave and
     * the avatar it already had.
     *
     * @param  array<string, mixed>  $account
     * @param  list<string>  $scopes
     * @return array<string, mixed>
     */
    private function toIdentity(array $account, array $scopes, mixed $socialUser): array
    {
        $username = data_get($account, 'username');
        $name = data_get($account, 'name') ?? $username;

        return PendingConnection::identity(
            $this->platform,
            (string) data_get($account, 'id'),
            $name,
            $username,
            data_get($account, 'picture'),
            $this->platform->identityType()->value,
            [
                'username' => $username,
                'display_name' => $name,
                'access_token' => $socialUser->token,
                'refresh_token' => null,
                'token_expires_at' => transform($socialUser->expiresIn, fn (int $seconds) => now()->addSeconds($seconds)),
                'scopes' => $scopes,
                'meta' => [
                    'client_business_id' => data_get($socialUser->user, 'client_business_id'),
                ],
            ],
            keepsAvatar: ! data_get($account, 'described'),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $accounts
     * @return list<array<string, mixed>>
     */
    private function describeAccounts(array $accounts, string $token): array
    {
        return collect($accounts)
            ->chunk(self::ACCOUNT_LOOKUPS_PER_ROUND)
            ->flatMap(fn (Collection $round): Collection => $this->describeRound($round, $token))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $accounts
     * @return Collection<int, array<string, mixed>>
     */
    private function describeRound(Collection $accounts, string $token): Collection
    {
        $accounts = $accounts->values();
        $graphApi = $this->graphApi();

        $responses = Http::pool(fn (Pool $pool) => $accounts
            ->map(fn (array $account) => $pool
                ->timeout(15)
                ->connectTimeout(5)
                ->get("{$graphApi}/".data_get($account, 'id'), [
                    'access_token' => $token,
                    'fields' => 'username,name,profile_picture_url',
                ]))
            ->all());

        return $accounts->map(function (array $account, int $index) use ($responses): array {
            $response = data_get($responses, $index);
            $described = $response instanceof ClientResponse && $response->successful();
            $details = $described ? $response->json() : [];

            return [
                'id' => data_get($account, 'id'),
                'username' => data_get($details, 'username') ?? data_get($account, 'username'),
                'name' => data_get($details, 'name'),
                'picture' => data_get($details, 'profile_picture_url'),
                'described' => $described,
            ];
        });
    }
}
