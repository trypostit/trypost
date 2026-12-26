<?php

declare(strict_types=1);

use App\Models\SocialAccount;
use App\Services\Social\BlueskyPdsResolver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

test('a did:web account reads its DID document from its host', function (string $did, string $documentUrl): void {
    $account = SocialAccount::factory()->bluesky()->create(['platform_user_id' => $did]);
    Http::fake([$documentUrl => Http::response(['service' => [['id' => '#atproto_pds', 'type' => 'AtprotoPersonalDataServer', 'serviceEndpoint' => 'https://pds.example.com']]])]);

    $endpoint = app(BlueskyPdsResolver::class)->resolve($account, 'https://bsky.social', Http::withOptions([]));

    expect($endpoint)->toBe('https://pds.example.com');
    Http::assertSent(fn (Request $request): bool => $request->url() === $documentUrl);
})->with([
    'a bare host' => ['did:web:example.com', 'https://example.com/.well-known/did.json'],
    'a host with a path' => ['did:web:example.com:users:alice', 'https://example.com/users/alice/did.json'],
    'an encoded port' => ['did:web:localhost%3A8080', 'https://localhost:8080/.well-known/did.json'],
]);

test('an account whose DID method has no document falls back to its stored service without a request', function (): void {
    Http::fake();
    $account = SocialAccount::factory()->bluesky()->create(['platform_user_id' => 'did:key:z6Mk']);

    expect(app(BlueskyPdsResolver::class)->resolve($account, 'https://bsky.social', Http::withOptions([])))->toBe('https://bsky.social');
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'did.json'));
});
