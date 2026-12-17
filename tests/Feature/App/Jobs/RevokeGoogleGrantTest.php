<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Jobs\RevokeGoogleGrant;
use App\Models\SocialAccount;
use App\Support\Social\PendingConnection;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

function revokeUrl(Platform $platform): string
{
    return config("trypost.platforms.{$platform->value}.oauth_api").'/revoke';
}

test('the revocation posts the token to google', function () {
    Http::fake([revokeUrl(Platform::YouTube) => Http::response()]);

    (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->handle();

    Http::assertSent(fn (Request $request): bool => $request->url() === revokeUrl(Platform::YouTube)
        && $request['token'] === 'refresh-secret');
});

test('the revocation is skipped while a channel on the same oauth app still uses the same google user', function (Platform $platform) {
    config(['services.google.client_id' => 'shared-client', 'services.google-business.client_id' => 'shared-client']);
    Http::fake();
    SocialAccount::factory()->create(['platform' => $platform, 'meta' => ['google_user_id' => 'google-user']]);

    (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->handle();

    Http::assertNotSent(fn (Request $request): bool => $request->url() === revokeUrl(Platform::YouTube));
})->with([
    'a youtube channel, or the same one connected again' => Platform::YouTube,
    'a google business location, on a self-hosted install sharing one oauth app' => Platform::GoogleBusiness,
]);

test('the youtube revocation goes ahead while a google business location of the same user uses its own oauth app', function () {
    config(['services.google.client_id' => 'youtube-client', 'services.google-business.client_id' => 'business-client']);
    Http::fake([revokeUrl(Platform::YouTube) => Http::response()]);
    SocialAccount::factory()->create(['platform' => Platform::GoogleBusiness, 'meta' => ['google_user_id' => 'google-user']]);

    (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->handle();

    Http::assertSent(fn (Request $request): bool => $request->url() === revokeUrl(Platform::YouTube));
});

test('the revocation goes ahead when only another google user or another network is left', function () {
    Http::fake([revokeUrl(Platform::GoogleBusiness) => Http::response()]);
    SocialAccount::factory()->youtube()->create(['meta' => ['google_user_id' => 'someone-else']]);
    SocialAccount::factory()->create(['platform' => Platform::Instagram, 'meta' => ['google_user_id' => 'google-user']]);

    (new RevokeGoogleGrant(Platform::GoogleBusiness, 'google-user', 'business-secret'))->handle();

    Http::assertSent(fn (Request $request): bool => $request->url() === revokeUrl(Platform::GoogleBusiness));
});

test('a token google already revoked counts as revoked', function () {
    Http::fake([revokeUrl(Platform::YouTube) => Http::response(['error' => 'invalid_token'], 400)]);
    Log::spy();

    (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->handle();

    Log::shouldNotHaveReceived('error');
});

test('the revocation retries when google is unavailable', function (int $status) {
    Http::fake([revokeUrl(Platform::YouTube) => Http::response(status: $status)]);

    expect(fn () => (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->handle())
        ->toThrow(RequestException::class);
})->with([503, 429]);

test('a refused revocation logs an error without the token', function () {
    Http::fake([revokeUrl(Platform::YouTube) => Http::response(status: 403)]);
    Log::spy();

    (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->handle();

    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => ! str_contains(json_encode($context), 'refresh-secret'));
});

test('a revocation waits until a reconnect of the same google account would be saved, so it never kills the new tokens', function () {
    Queue::fake();
    $this->freezeTime();
    $channel = SocialAccount::factory()->youtube()->create(['refresh_token' => 'refresh-secret', 'meta' => ['google_user_id' => 'google-user']]);

    RevokeGoogleGrant::queueFor($channel);

    Queue::assertPushed(RevokeGoogleGrant::class, fn (RevokeGoogleGrant $job): bool => $job->token === 'refresh-secret'
        && $job->delay->greaterThan(now()->addMinutes(PendingConnection::TTL_MINUTES)));
});

test('a channel without a refresh token is revoked with its access token', function () {
    Queue::fake();
    $channel = SocialAccount::factory()->youtube()->create(['access_token' => 'access-secret', 'refresh_token' => null, 'meta' => ['google_user_id' => 'google-user']]);

    RevokeGoogleGrant::queueFor($channel);

    Queue::assertPushed(RevokeGoogleGrant::class, fn (RevokeGoogleGrant $job): bool => $job->token === 'access-secret');
});

test('nothing is revoked for a channel without its google user, without a token, or of another network', function (array $attributes) {
    Queue::fake();
    $channel = SocialAccount::factory()->youtube()->create($attributes);

    RevokeGoogleGrant::queueFor($channel);

    Queue::assertNotPushed(RevokeGoogleGrant::class);
})->with([
    'no google user' => [['refresh_token' => 'refresh-secret', 'meta' => []]],
    'no token' => [['access_token' => '', 'refresh_token' => null, 'meta' => ['google_user_id' => 'google-user']]],
    'another network' => [['platform' => Platform::Instagram, 'refresh_token' => 'refresh-secret', 'meta' => ['google_user_id' => 'google-user']]],
]);
