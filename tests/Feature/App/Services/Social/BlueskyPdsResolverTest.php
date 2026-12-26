<?php

declare(strict_types=1);

use App\Models\SocialAccount;
use App\Services\Social\BlueskyPdsResolver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

dataset('did web documents', [
    'a bare host' => ['did:web:pds.example.com', 'https://pds.example.com/.well-known/did.json'],
    'a host with a path' => ['did:web:example.com:users:ana', 'https://example.com/users/ana/did.json'],
    'an encoded port' => ['did:web:localhost%3A8080:ana', 'https://localhost:8080/ana/did.json'],
]);

test('a did:web account reads its PDS from the document its DID names', function (string $did, string $documentUrl): void {
    $account = SocialAccount::factory()->bluesky()->create(['platform_user_id' => $did]);
    Http::fake([
        $documentUrl => Http::response(['service' => [['id' => '#atproto_pds', 'type' => 'AtprotoPersonalDataServer', 'serviceEndpoint' => 'https://pds.example.net']]]),
    ]);

    $endpoint = app(BlueskyPdsResolver::class)->resolve($account, 'https://entryway.example.org', Http::createPendingRequest());

    expect($endpoint)->toBe('https://pds.example.net');
    Http::assertSent(fn (Request $request): bool => $request->url() === $documentUrl);
})->with('did web documents');
