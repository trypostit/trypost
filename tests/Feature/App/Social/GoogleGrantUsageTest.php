<?php

declare(strict_types=1);

use App\Enums\SocialAccount\GoogleService;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Social\GoogleGrantUsage;
use App\Support\Social\PendingConnection;

test('a connected youtube or google business channel of the same google user uses the grant, in any workspace', function (Platform $platform, GoogleService $service): void {
    SocialAccount::factory()->create(['platform' => $platform, 'meta' => ['google_user_id' => 'google-user']]);

    expect(GoogleGrantUsage::servicesUsing('google-user'))->toBe([$service]);
})->with([
    'youtube' => [Platform::YouTube, GoogleService::YouTube],
    'google business' => [Platform::GoogleBusiness, GoogleService::GoogleBusiness],
]);

test('a token-expired channel that still holds a refresh token uses the grant, a disconnected one does not', function (): void {
    SocialAccount::factory()->youtube()->create(['status' => Status::TokenExpired, 'meta' => ['google_user_id' => 'google-user']]);
    SocialAccount::factory()->youtube()->create(['status' => Status::Disconnected, 'meta' => ['google_user_id' => 'other-user']]);

    expect(GoogleGrantUsage::isUsed('google-user'))->toBeTrue()
        ->and(GoogleGrantUsage::isUsed('other-user'))->toBeFalse();
});

test('a channel without a refresh token does not use the grant', function (Status $status, ?string $refreshToken): void {
    SocialAccount::factory()->youtube()->create(['status' => $status, 'refresh_token' => $refreshToken, 'meta' => ['google_user_id' => 'google-user']]);

    expect(GoogleGrantUsage::isUsed('google-user'))->toBeFalse();
})->with([
    'connected, none' => [Status::Connected, null],
    'connected, empty' => [Status::Connected, ''],
    'token expired, none' => [Status::TokenExpired, null],
]);

test('another google user, another network or a google sign-in never uses the grant', function (): void {
    SocialAccount::factory()->youtube()->create(['meta' => ['google_user_id' => 'someone-else']]);
    SocialAccount::factory()->create(['platform' => Platform::Instagram, 'meta' => ['google_user_id' => 'google-user']]);
    User::factory()->create(['google_id' => 'google-user']);

    expect(GoogleGrantUsage::isUsed('google-user'))->toBeFalse();
});

test('a google connection in progress uses the grant for five minutes past its pending connection', function (): void {
    GoogleGrantUsage::markPending('google-user');

    expect(GoogleGrantUsage::servicesUsing('google-user'))->toBe([GoogleService::PendingConnection])
        ->and(GoogleGrantUsage::isPending('google-user'))->toBeTrue();

    $this->travel(PendingConnection::TTL_MINUTES + 4)->minutes();

    expect(GoogleGrantUsage::isUsed('google-user'))->toBeTrue();

    $this->travel(2)->minutes();

    expect(GoogleGrantUsage::isUsed('google-user'))->toBeFalse();
});
