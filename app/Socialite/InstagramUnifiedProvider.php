<?php

declare(strict_types=1);

namespace App\Socialite;

use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\ProviderInterface;
use Laravel\Socialite\Two\User;

class InstagramUnifiedProvider extends AbstractProvider implements ProviderInterface
{
    protected function getAuthUrl($state): string
    {
        return config('trypost.platforms.instagram-unified.oauth_url').'/dialog/oauth?'.http_build_query([
            'client_id' => $this->clientId,
            'config_id' => config('trypost.platforms.instagram-unified.config_id'),
            'redirect_uri' => $this->redirectUrl,
            'response_type' => 'code',
            'override_default_response_type' => 'true',
            'prompt' => 'login',
            'state' => $state,
        ]);
    }

    protected function getTokenUrl(): string
    {
        return config('trypost.platforms.instagram-unified.graph_api').'/oauth/access_token';
    }

    public function getAccessTokenResponse($code): array
    {
        return Http::get($this->getTokenUrl(), $this->getTokenFields($code))->throw()->json();
    }

    protected function getTokenFields($code): array
    {
        return [
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'redirect_uri' => $this->redirectUrl,
            'code' => $code,
        ];
    }

    protected function getUserByToken($token): array
    {
        return Http::get(config('trypost.platforms.instagram-unified.graph_api').'/me', [
            'fields' => 'client_business_id',
            'access_token' => $token,
        ])->throw()->json();
    }

    protected function mapUserToObject(array $user): User
    {
        return (new User)->setRaw($user)->map([
            'id' => $user['id'] ?? null,
        ]);
    }
}
