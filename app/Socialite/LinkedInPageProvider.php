<?php

declare(strict_types=1);

namespace App\Socialite;

use GuzzleHttp\RequestOptions;
use Laravel\Socialite\Two\User;
use SocialiteProviders\LinkedIn\Provider;

/**
 * LinkedIn login for an app whose only product is the Community Management API.
 * LinkedIn refuses to add "Sign In with LinkedIn using OpenID Connect" to such an
 * app, so it asks for no `openid` scope and reads the member from `/v2/me`
 * (`r_basicprofile`) instead of `/v2/userinfo`.
 */
class LinkedInPageProvider extends Provider
{
    /**
     * Only the scopes the connect asks for, never the OpenID defaults.
     *
     * @var array<int, string>
     */
    protected $scopes = [];

    protected function getBasicProfile($token)
    {
        $response = $this->getHttpClient()->get('https://api.linkedin.com/v2/me', [
            RequestOptions::HEADERS => [
                'Authorization' => 'Bearer '.$token,
                'X-RestLi-Protocol-Version' => '2.0.0',
            ],
            RequestOptions::QUERY => [
                'projection' => '(id,localizedFirstName,localizedLastName)',
            ],
        ]);

        return (array) json_decode((string) $response->getBody(), true);
    }

    protected function mapUserToObject(array $user)
    {
        $first = (string) data_get($user, 'localizedFirstName', '');
        $last = (string) data_get($user, 'localizedLastName', '');

        return (new User)->setRaw($user)->map([
            'id' => $user['id'],
            'nickname' => null,
            'name' => trim("{$first} {$last}"),
            'first_name' => $first,
            'last_name' => $last,
            'email' => null,
            'avatar' => null,
            'avatar_original' => null,
        ]);
    }
}
