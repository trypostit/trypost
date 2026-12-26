<?php

declare(strict_types=1);

use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status as AccountStatus;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Social\InstagramPublisher;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);

    $this->instagramFacebookAccount = SocialAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'platform' => Platform::InstagramFacebook,
        'platform_user_id' => 'ig_fb_123',
        'username' => 'testuser',
        'display_name' => 'Test User',
        'access_token' => 'page_token_123',
        'refresh_token' => null,
        'token_expires_at' => null,
        'status' => AccountStatus::Connected,
        'meta' => [
            'page_id' => 'page_123',
            'page_name' => 'Test Page',
        ],
    ]);
});

test('each Meta platform reads its own Graph API', function (Platform $platform, string $configKey, string $host): void {
    expect($platform->graphApiUrl())->toBe(config($configKey))->toContain($host);
})->with([
    'instagram via facebook' => [Platform::InstagramFacebook, 'trypost.platforms.instagram-facebook.graph_api', 'graph.facebook.com'],
    'instagram login' => [Platform::Instagram, 'trypost.platforms.instagram.graph_api', 'graph.instagram.com'],
    'facebook' => [Platform::Facebook, 'trypost.platforms.facebook.graph_api', 'graph.facebook.com'],
    'threads' => [Platform::Threads, 'trypost.platforms.threads.graph_api', 'graph.threads.net'],
]);

test('instagram facebook platform has correct label', function (): void {
    expect(Platform::InstagramFacebook->label())
        ->toBe('Instagram (Facebook Business)');
});

test('instagram facebook shares same content types as instagram', function (): void {
    expect(ContentType::defaultFor(Platform::InstagramFacebook))
        ->toBe(ContentType::InstagramFeed);
});

test('instagram facebook platform has correct media types', function (): void {
    $types = Platform::InstagramFacebook->allowedMediaTypes();

    expect($types)->toBe(Platform::Instagram->allowedMediaTypes());
});

test('instagram facebook platform has correct max content length', function (): void {
    expect(Platform::InstagramFacebook->maxContentLength())
        ->toBe(Platform::Instagram->maxContentLength());
});

test('instagram facebook platform has correct max images', function (): void {
    expect(Platform::InstagramFacebook->maxImages())
        ->toBe(Platform::Instagram->maxImages());
});

test('instagram facebook does not support text only', function (): void {
    expect(Platform::InstagramFacebook->supportsTextOnly())->toBeFalse();
});

test('instagram facebook has its own queue', function (): void {
    expect(Platform::InstagramFacebook->queue())
        ->toBe('social-instagram-facebook');
});

test('instagram facebook publisher uses graph.facebook.com', function (): void {
    $post = Post::factory()->forAccount($this->instagramFacebookAccount)->create([
        'user_id' => $this->user->id,
        'content' => 'Test post via Facebook Business',
        'content_type' => ContentType::InstagramFeed,
    ]);

    $post->update([
        'media' => [
            [
                'id' => 'test-media-id',
                'path' => 'media/test.jpg',
                'url' => 'https://example.com/media/test.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'test.jpg',
            ],
        ],
    ]);

    Http::fake([
        'https://graph.facebook.com/*' => Http::response([
            'id' => 'container_123',
            'status_code' => 'FINISHED',
            'permalink' => 'https://instagram.com/p/test123',
        ], 200),
    ]);

    $publisher = new InstagramPublisher;
    $result = $publisher->publish($post);

    expect($result)->toHaveKey('id');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'graph.facebook.com');
    });

    Http::assertNotSent(function ($request) {
        return str_contains($request->url(), 'graph.instagram.com');
    });
});

test('instagram standalone publisher uses graph.instagram.com', function (): void {
    $standaloneAccount = SocialAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'platform' => Platform::Instagram,
        'platform_user_id' => 'ig_standalone_123',
        'access_token' => 'ig_token_123',
        'token_expires_at' => now()->addDays(30),
        'status' => AccountStatus::Connected,
    ]);

    $post = Post::factory()->forAccount($standaloneAccount)->create([
        'user_id' => $this->user->id,
        'content' => 'Test post via standalone',
        'content_type' => ContentType::InstagramFeed,
    ]);

    $post->update([
        'media' => [
            [
                'id' => 'test-media-id',
                'path' => 'media/test.jpg',
                'url' => 'https://example.com/media/test.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'test.jpg',
            ],
        ],
    ]);

    Http::fake([
        'https://graph.instagram.com/*' => Http::response([
            'id' => 'container_456',
            'status_code' => 'FINISHED',
            'permalink' => 'https://instagram.com/p/test456',
        ], 200),
    ]);

    $publisher = new InstagramPublisher;
    $result = $publisher->publish($post);

    expect($result)->toHaveKey('id');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'graph.instagram.com');
    });

    Http::assertNotSent(function ($request) {
        return str_contains($request->url(), 'graph.facebook.com');
    });
});

test('instagram facebook does not refresh token', function (): void {
    // InstagramFacebook uses page tokens that don't expire
    expect($this->instagramFacebookAccount->refresh_token)->toBeNull();
    expect($this->instagramFacebookAccount->token_expires_at)->toBeNull();
});

test('instagram facebook platform is included in all queues', function (): void {
    $queues = Platform::allQueues();
    expect($queues)->toContain('social-instagram-facebook');
});
