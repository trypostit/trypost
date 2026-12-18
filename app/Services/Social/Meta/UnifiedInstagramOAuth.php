<?php

declare(strict_types=1);

namespace App\Services\Social\Meta;

use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform;
use App\Support\ChannelPermissions;
use App\Support\OAuthScopes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;
use RuntimeException;

class UnifiedInstagramOAuth
{
    private const STATE_KEY = 'instagram_unified_oauth';

    private const STATE_TTL_SECONDS = 900;

    private array $diagnostics = [];

    public static function enabled(): bool
    {
        return filled(config('services.instagram_unified.config_id'));
    }

    public function diagnostics(): array
    {
        return $this->diagnostics;
    }

    public function start(Request $request): string
    {
        $this->validateConfiguration();
        $state = Str::random(64);
        $request->session()->put(self::STATE_KEY, ['state' => $state, 'started_at' => now()->timestamp]);

        return Uri::of(config('trypost.platforms.instagram-facebook.oauth_url').'/dialog/oauth')->withQuery([
            'client_id' => config('services.instagram_unified.client_id'),
            'config_id' => config('services.instagram_unified.config_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'override_default_response_type' => 'true',
            'prompt' => 'login',
            'state' => $state,
        ])->value();
    }

    public function consumeCode(Request $request): ?string
    {
        $attempt = $request->session()->pull(self::STATE_KEY);
        $state = $request->query('state');
        $code = $request->query('code');
        $savedState = data_get($attempt, 'state');
        $startedAt = data_get($attempt, 'started_at');

        if (! is_string($state) || ! is_string($savedState) || ! hash_equals($savedState, $state)) {
            return null;
        }

        if (! is_int($startedAt) || $startedAt > now()->timestamp || now()->timestamp - $startedAt > self::STATE_TTL_SECONDS) {
            return null;
        }

        if (! is_string($code) || blank($code)) {
            return null;
        }

        return $code;
    }

    /** @return array{token: string, expires_at: ?int, scopes: list<string>, business_id: string, accounts: list<array<string, mixed>>} */
    public function exchange(string $code): array
    {
        $this->validateConfiguration();
        $response = $this->get('/oauth/access_token', [
            'client_id' => config('services.instagram_unified.client_id'),
            'client_secret' => config('services.instagram_unified.client_secret'),
            'redirect_uri' => $this->redirectUri(),
            'code' => $code,
        ]);
        $token = data_get($response, 'access_token');
        if (! is_string($token) || blank($token)) {
            throw new RuntimeException('Meta did not return an access token.');
        }

        $appToken = config('services.instagram_unified.client_id').'|'.config('services.instagram_unified.client_secret');
        $debug = data_get($this->get('/debug_token', ['input_token' => $token], $appToken), 'data', []);
        if (data_get($debug, 'is_valid') !== true || (string) data_get($debug, 'app_id') !== (string) config('services.instagram_unified.client_id')) {
            throw new RuntimeException('Meta returned an invalid token or a token for another app.');
        }

        $scopes = OAuthScopes::parse(OAuthScopes::spaceSeparated(data_get($debug, 'scopes', [])));
        $required = collect(config('trypost.platforms.instagram-facebook.unified_required_scopes'))
            ->merge(ChannelPermissions::scopes(Platform::InstagramFacebook, GatedFeature::Publish));
        if ($required->diff($scopes)->isNotEmpty()) {
            throw new RuntimeException('Meta did not grant the required Instagram permissions.');
        }

        $expiry = collect([data_get($debug, 'expires_at'), data_get($debug, 'data_access_expires_at')])
            ->map(fn (mixed $value): int => (int) $value)
            ->filter(fn (int $value): bool => $value > 0)
            ->min();
        if ($expiry !== null && $expiry <= now()->timestamp) {
            throw new RuntimeException('Meta returned an expired token.');
        }

        $businessId = (string) data_get($this->get('/me', ['fields' => 'client_business_id'], $token), 'client_business_id');
        if (! ctype_digit($businessId)) {
            throw new RuntimeException('Meta did not return the client business portfolio.');
        }

        $this->diagnostics = ['endpoint' => '/me/assigned_instagram_accounts'];
        $accounts = GraphPaginator::all(config('trypost.platforms.instagram-facebook.graph_api').'/me/assigned_instagram_accounts', [
            'access_token' => $token,
            'fields' => 'id,username',
            'limit' => 100,
        ], microtime(true) + (int) config('trypost.meta_page_walk_seconds'));

        $profiles = collect($accounts)->map(function (array $account) use ($token): array {
            $id = (string) data_get($account, 'id');
            if (! ctype_digit($id)) {
                throw new RuntimeException('Meta returned an invalid Instagram account ID.');
            }

            $profile = $this->get("/{$id}", ['fields' => 'id,username,name,profile_picture_url'], $token);
            if ((string) data_get($profile, 'id') !== $id) {
                throw new RuntimeException('Meta returned a different Instagram profile.');
            }

            return $profile;
        })->unique('id')->values()->all();

        return ['token' => $token, 'expires_at' => $expiry, 'scopes' => $scopes, 'business_id' => $businessId, 'accounts' => $profiles];
    }

    private function redirectUri(): string
    {
        return config('services.instagram_unified.redirect') ?: route('app.social.instagram.callback');
    }

    private function validateConfiguration(): void
    {
        foreach (['client_id', 'client_secret', 'config_id'] as $key) {
            if (blank(config("services.instagram_unified.{$key}"))) {
                throw new RuntimeException('Instagram Unified Login configuration is incomplete.');
            }
        }
    }

    /** @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query, ?string $token = null): array
    {
        $endpoint = $path;
        if (ctype_digit(ltrim($path, '/'))) {
            $endpoint = '/instagram_profile';
        }
        $this->diagnostics = ['endpoint' => $endpoint];
        $request = Http::acceptJson()->timeout(20)->connectTimeout(5)->withoutRedirecting();
        if ($token !== null) {
            $request = $request->withToken($token);
        }
        $response = $request->get(config('trypost.platforms.instagram-facebook.graph_api').$path, $query);
        $this->diagnostics += [
            'http_status' => $response->status(),
            'meta_error_code' => (int) $response->json('error.code', 0),
            'meta_error_subcode' => (int) $response->json('error.error_subcode', 0),
        ];
        if (! $response->successful() || ! is_array($response->json()) || filled($response->json('error'))) {
            throw new RuntimeException('Meta Unified Login request failed.');
        }

        return $response->json();
    }
}
