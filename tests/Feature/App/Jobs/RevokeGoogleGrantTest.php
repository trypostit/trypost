<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Jobs\RevokeGoogleGrant;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Social\GoogleGrantUsage;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

function revokeUrl(Platform $platform): string
{
    return config("trypost.platforms.{$platform->value}.oauth_api").'/revoke';
}

test('the revocation posts the token to google', function (): void {
    Http::fake([revokeUrl(Platform::YouTube) => Http::response()]);

    (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->handle();

    Http::assertSent(fn (Request $request): bool => $request->url() === revokeUrl(Platform::YouTube)
        && $request['token'] === 'refresh-secret');
});

test('the revocation is skipped while a channel of the same google user still holds a token', function (Platform $platform): void {
    Http::fake();
    SocialAccount::factory()->create(['platform' => $platform, 'meta' => ['google_user_id' => 'google-user']]);

    (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->handle();

    Http::assertNotSent(fn (Request $request): bool => $request->url() === revokeUrl(Platform::YouTube));
})->with([
    'a youtube channel, or the same one connected again' => Platform::YouTube,
    'a google business location' => Platform::GoogleBusiness,
]);

test('a google business location of the same user holds the youtube grant, whatever the client ids', function (): void {
    config(['services.google.client_id' => 'youtube-client', 'services.google-business.client_id' => 'business-client']);
    Http::fake();
    SocialAccount::factory()->googleBusiness()->create(['meta' => ['google_user_id' => 'google-user']]);

    (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->handle();

    Http::assertNothingSent();
});

test('a youtube channel of the same user holds the google business grant, whatever the client ids', function (): void {
    config(['services.google.client_id' => 'youtube-client', 'services.google-business.client_id' => 'business-client']);
    Http::fake();
    SocialAccount::factory()->youtube()->create(['meta' => ['google_user_id' => 'google-user']]);

    (new RevokeGoogleGrant(Platform::GoogleBusiness, 'google-user', 'business-secret'))->handle();

    Http::assertNotSent(fn (Request $request): bool => $request->url() === revokeUrl(Platform::GoogleBusiness));
});

test('a token-expired sibling that may still come back holds the grant', function (): void {
    Http::fake();
    SocialAccount::factory()->youtube()->create(['status' => Status::TokenExpired, 'meta' => ['google_user_id' => 'google-user']]);

    (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->handle();

    Http::assertNothingSent();
});

test('a disconnected sibling or one without a refresh token does not hold the grant', function (array $attributes): void {
    Http::fake([revokeUrl(Platform::YouTube) => Http::response()]);
    SocialAccount::factory()->youtube()->create([...$attributes, 'meta' => ['google_user_id' => 'google-user']]);

    (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->handle();

    Http::assertSent(fn (Request $request): bool => $request->url() === revokeUrl(Platform::YouTube));
})->with([
    'disconnected' => [['status' => Status::Disconnected]],
    'no refresh token' => [['refresh_token' => null]],
]);

test('signing in with the same google account does not hold the grant, and the sign-in stays', function (): void {
    Http::fake([revokeUrl(Platform::YouTube) => Http::response()]);
    $user = User::factory()->create(['google_id' => 'google-user']);

    (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->handle();

    Http::assertSent(fn (Request $request): bool => $request->url() === revokeUrl(Platform::YouTube));
    expect($user->fresh()->google_id)->toBe('google-user');
});

test('the revocation goes ahead when only another google user or another network is left', function (): void {
    Http::fake([revokeUrl(Platform::GoogleBusiness) => Http::response()]);
    SocialAccount::factory()->youtube()->create(['meta' => ['google_user_id' => 'someone-else']]);
    SocialAccount::factory()->create(['platform' => Platform::Instagram, 'meta' => ['google_user_id' => 'google-user']]);

    (new RevokeGoogleGrant(Platform::GoogleBusiness, 'google-user', 'business-secret'))->handle();

    Http::assertSent(fn (Request $request): bool => $request->url() === revokeUrl(Platform::GoogleBusiness));
});

test('the revocation waits while the same google user is connecting, and never sends meanwhile', function (): void {
    Http::fake();
    GoogleGrantUsage::markPending('google-user');
    $job = (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->withFakeQueueInteractions();

    $job->handle();

    $job->assertReleased(60);
    Http::assertNothingSent();
});

test('the revocation keeps waiting for a day and gives up on a google error after three', function (): void {
    $this->freezeTime();
    $job = new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret');

    expect($job->retryUntil()->getTimestamp())->toBe(now()->addDay()->getTimestamp())
        ->and($job->maxExceptions)->toBe(3)
        ->and($job->tries ?? null)->toBeNull();
});

test('a token google already revoked counts as revoked', function (): void {
    Http::fake([revokeUrl(Platform::YouTube) => Http::response(['error' => 'invalid_token'], 400)]);
    Log::spy();

    (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->handle();

    Log::shouldNotHaveReceived('error');
});

test('the revocation retries when google is unavailable', function (int $status): void {
    Http::fake([revokeUrl(Platform::YouTube) => Http::response(status: $status)]);

    expect(fn () => (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->handle())
        ->toThrow(RequestException::class);
})->with([503, 429]);

test('a revocation that gives up logs an error without the token', function (): void {
    Log::spy();

    (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->failed(new RuntimeException('Google is down'));

    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => ! str_contains(json_encode($context), 'refresh-secret'));
});

test('a refused revocation logs an error without the token', function (): void {
    Http::fake([revokeUrl(Platform::YouTube) => Http::response(status: 403)]);
    Log::spy();

    (new RevokeGoogleGrant(Platform::YouTube, 'google-user', 'refresh-secret'))->handle();

    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => ! str_contains(json_encode($context), 'refresh-secret'));
});

test('the revocation is queued two minutes after the disconnect', function (): void {
    Queue::fake();
    $this->freezeTime();
    $channel = SocialAccount::factory()->youtube()->create(['refresh_token' => 'refresh-secret', 'meta' => ['google_user_id' => 'google-user']]);

    RevokeGoogleGrant::queueFor($channel);

    Queue::assertPushed(RevokeGoogleGrant::class, fn (RevokeGoogleGrant $job): bool => $job->token === 'refresh-secret'
        && $job->delay->equalTo(now()->addMinutes(2)));
});

test('a channel without a refresh token is revoked with its access token', function (): void {
    Queue::fake();
    $channel = SocialAccount::factory()->youtube()->create(['access_token' => 'access-secret', 'refresh_token' => null, 'meta' => ['google_user_id' => 'google-user']]);

    RevokeGoogleGrant::queueFor($channel);

    Queue::assertPushed(RevokeGoogleGrant::class, fn (RevokeGoogleGrant $job): bool => $job->token === 'access-secret');
});

test('nothing is revoked for a channel without its google user, without a token, or of another network', function (array $attributes): void {
    Queue::fake();
    $channel = SocialAccount::factory()->youtube()->create($attributes);

    RevokeGoogleGrant::queueFor($channel);

    Queue::assertNotPushed(RevokeGoogleGrant::class);
})->with([
    'no google user' => [['refresh_token' => 'refresh-secret', 'meta' => []]],
    'no token' => [['access_token' => '', 'refresh_token' => null, 'meta' => ['google_user_id' => 'google-user']]],
    'another network' => [['platform' => Platform::Instagram, 'refresh_token' => 'refresh-secret', 'meta' => ['google_user_id' => 'google-user']]],
]);
