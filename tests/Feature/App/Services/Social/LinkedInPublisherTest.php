<?php

declare(strict_types=1);

use App\Enums\Media\Type as MediaType;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\LinkedInPublishException;
use App\Exceptions\TokenExpiredException;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Media\MediaOptimizer;
use App\Services\Social\ConnectionVerifier;
use App\Services\Social\LinkCard\LinkCardFetcher;
use App\Services\Social\LinkCard\LinkCardMetadata;
use App\Services\Social\LinkedInPublisher;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);

    $this->socialAccount = SocialAccount::factory()->linkedin()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'abc123xyz',
        'username' => 'johndoe',
        'token_expires_at' => now()->addDays(60),
    ]);

    $this->post = Post::factory()->forAccount($this->socialAccount)->create([
        'user_id' => $this->user->id,
        'content' => 'Hello from LinkedIn!',
        'content_type' => ContentType::LinkedInPost,
    ]);
    $this->post->setRelation('socialAccount', $this->socialAccount);

    $this->publisher = new LinkedInPublisher;
});

test('linkedin publisher can publish text-only post', function () {
    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:1234567890',
        ]),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result)->toHaveKey('id');
    expect($result)->toHaveKey('url');
    expect($result['id'])->toBe('urn:li:share:1234567890');
    expect($result['url'])->toContain('linkedin.com/feed/update/urn:li:share:1234567890');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/rest/posts')
            && $request['author'] === 'urn:li:person:abc123xyz'
            && $request['commentary'] === 'Hello from LinkedIn!'
            && $request['visibility'] === 'PUBLIC'
            && ! isset($request['content']);
    });
});

test('a post LinkedIn refuses or fails to create warns that it may already be live', function (Closure $answer, string $messageKey, ErrorCategory $category, ?string $code) {
    Http::fake([config('trypost.platforms.linkedin.api').'/rest/posts' => $answer]);

    expect(fn () => $this->publisher->publish($this->post))->toThrow(function (LinkedInPublishException $exception) use ($messageKey, $category, $code): void {
        expect($exception->userMessage)->toBe(__($messageKey))
            ->and($exception->category)->toBe($category)
            ->and($exception->platformErrorCode)->toBe($code)
            ->and($exception->isNetworkRejection())->toBeFalse();
    });

    Http::assertSentCount(1);
    expect(PublishCheckpoint::linkedInPostIsUnconfirmed($this->post->fresh()->error_context))->toBeTrue();
})->with([
    'a refusal' => [fn () => Http::response(['message' => 'Content is a duplicate of urn:li:share:1'], 422), 'posts.errors.linkedin.post_refused', ErrorCategory::ContentPolicy, '422'],
    'a server error' => [fn () => Http::response(null, 503), 'posts.errors.linkedin.post_unconfirmed', ErrorCategory::ServerError, '503'],
    'a request timeout' => [fn () => Http::response(null, 408), 'posts.errors.linkedin.post_unconfirmed', ErrorCategory::ServerError, '408'],
    'no response' => [fn () => Http::failedConnection(), 'posts.errors.linkedin.post_unconfirmed', ErrorCategory::ServerError, null],
]);

test('a post whose request never reached LinkedIn is left for the queue to retry', function () {
    $connectException = new ConnectException('cURL error 7: Failed to connect', new PsrRequest('POST', config('trypost.platforms.linkedin.api')), handlerContext: ['errno' => CURLE_COULDNT_CONNECT]);
    Http::fake([config('trypost.platforms.linkedin.api').'/rest/posts' => fn () => throw new ConnectionException($connectException->getMessage(), 0, $connectException)]);

    expect(fn () => $this->publisher->publish($this->post))->toThrow(PlatformUnavailableException::class);
    expect(PublishCheckpoint::linkedInPostIsUnconfirmed($this->post->fresh()->error_context))->toBeFalse();
});

test('a post is marked as sent before LinkedIn receives it', function () {
    $wasPending = false;
    Http::fake([config('trypost.platforms.linkedin.api').'/rest/posts' => function () use (&$wasPending) {
        $wasPending = PublishCheckpoint::linkedInPostIsUnconfirmed($this->post->fresh()->error_context);

        return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:1']);
    }]);

    $this->publisher->publish($this->post);

    expect($wasPending)->toBeTrue();
});

test('a post LinkedIn answers without creating it keeps its own message and can be sent again', function (int $status, array $body, string $exception, string $message) {
    Sleep::fake();
    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response($body, $status),
        config('trypost.platforms.linkedin.oauth_api').'/oauth/v2/accessToken' => Http::response(['error' => 'invalid_grant'], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))->toThrow($exception, $message);
    expect(PublishCheckpoint::linkedInPostIsUnconfirmed($this->post->fresh()->error_context))->toBeFalse();
})->with([
    'invalid request' => [400, ['message' => 'Invalid author'], LinkedInPublishException::class, 'Invalid author'],
    'expired token' => [401, ['message' => 'Expired', 'code' => 'EXPIRED_ACCESS_TOKEN'], TokenExpiredException::class, 'Expired'],
    'not authorized' => [403, ['message' => 'Forbidden'], LinkedInPublishException::class, 'Not authorized to post to this account.'],
    'rate limited' => [429, ['message' => 'Too many requests'], LinkedInPublishException::class, 'LinkedIn rate limit reached. Please try again later.'],
]);

test('a post LinkedIn never answers is logged', function () {
    Log::spy();
    Http::fake([config('trypost.platforms.linkedin.api').'/rest/posts' => Http::failedConnection()]);

    expect(fn () => $this->publisher->publish($this->post))->toThrow(LinkedInPublishException::class);

    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message): bool => $message === 'LinkedIn post creation got no response');
});

test('a post LinkedIn fails to create logs the ids of its answer', function () {
    Log::spy();
    Http::fake([config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(['message' => 'Duplicate'], 422, [
        'x-li-uuid' => 'AAYl-request',
        'x-restli-id' => 'urn:li:share:1',
    ])]);

    expect(fn () => $this->publisher->publish($this->post))->toThrow(LinkedInPublishException::class);

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message, array $context): bool => data_get($context, 'request_id') === 'AAYl-request'
            && data_get($context, 'created_id') === 'urn:li:share:1')
        ->once();
});

test('linkedin publisher uses correct headers', function () {
    config(['trypost.platforms.linkedin.api_version' => '202612']);

    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:1234567890',
        ]),
    ]);

    $this->publisher->publish($this->post);

    [$request] = Http::recorded()->sole();

    expect($request->header('LinkedIn-Version'))->toBe(['202612'])
        ->and($request->header('X-Restli-Protocol-Version'))->toBe(['2.0.0'])
        ->and($request->header('Authorization')[0])->toStartWith('Bearer ');
});

test('linkedin publisher throws exception on api error', function () {
    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response([
            'message' => 'Invalid request',
            'status' => 400,
        ], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(Exception::class);
});

test('linkedin publisher throws token expired exception on auth error after retry', function () {
    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response([
            'code' => 'EXPIRED_ACCESS_TOKEN',
            'message' => 'The token used in the request has expired',
        ], 401),
        config('trypost.platforms.linkedin.oauth_api').'/oauth/v2/accessToken' => Http::response([
            'error' => 'invalid_grant',
            'error_description' => 'The refresh token is invalid',
        ], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(TokenExpiredException::class);
});

test('linkedin publisher refreshes token when expired', function () {
    $this->socialAccount->update(['token_expires_at' => now()->subHour()]);

    Http::fake([
        config('trypost.platforms.linkedin.oauth_api').'/oauth/v2/accessToken' => Http::response([
            'access_token' => 'new-access-token',
            'refresh_token' => 'new-refresh-token',
            'expires_in' => 5184000,
        ], 200),
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:1234567890',
        ]),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'oauth/v2/accessToken');
    });

    $this->socialAccount->refresh();
    expect($this->socialAccount->access_token)->toBe('new-access-token');
});

test('linkedin publisher throws exception when no refresh token available', function () {
    $this->socialAccount->update([
        'token_expires_at' => now()->subHour(),
        'refresh_token' => null,
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(TokenExpiredException::class, 'No refresh token available for LinkedIn account');
});

test('linkedin publisher throws TokenExpiredException when refresh_token is rejected', function () {
    $this->socialAccount->update(['token_expires_at' => now()->subHour()]);

    Http::fake([
        config('trypost.platforms.linkedin.oauth_api').'/oauth/v2/accessToken' => Http::response([
            'error' => 'invalid_grant',
            'error_description' => 'The refresh token is invalid',
        ], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(TokenExpiredException::class, 'The refresh token is invalid');
});

test('linkedin publisher handles empty content', function () {
    $this->post->update(['content' => '']);

    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:1234567890',
        ]),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('urn:li:share:1234567890');

    Http::assertSent(function ($request) {
        return $request['commentary'] === '';
    });
});

test('linkedin publisher can publish post with image', function () {
    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-id',
                'path' => 'media/2026-01/test-image.jpg',
                'url' => 'https://example.com/media/2026-01/test-image.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'test.jpg',
            ],
        ],
    ]);

    $uploadUrl = 'https://www.linkedin.com/dms/upload/v2/pic/0/C5622AQFake';

    Http::fake(function ($request) use ($uploadUrl) {
        $url = $request->url();

        if (str_contains($url, '/rest/images')) {
            return Http::response([
                'value' => [
                    'uploadUrl' => $uploadUrl,
                    'image' => 'urn:li:image:C5622AQFakeImageUrn',
                ],
            ], 200);
        }

        if ($url === $uploadUrl) {
            return Http::response(null, 201);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:9876543210']);
        }

        // Media download fallback
        return Http::response('fake-image-content', 200);
    });

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('urn:li:share:9876543210');
    expect($result['url'])->toContain('linkedin.com/feed/update/urn:li:share:9876543210');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/images'));
    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/posts')
        && isset($request['content']['media']['id'])
    );
});

test('linkedin publisher uploads an animated gif as it is, without re-encoding it', function () {
    $gif = file_get_contents(base_path('tests/fixtures/1x1.gif'));
    $this->post->update([
        'media' => [[
            'id' => 'gif-1', 'path' => 'medias/loop.gif', 'url' => 'https://example.com/medias/loop.gif',
            'type' => 'image', 'mime_type' => 'image/gif', 'original_filename' => 'loop.gif',
        ]],
    ]);

    $this->mock(MediaOptimizer::class)->shouldNotReceive('optimizeImage');

    $api = config('trypost.platforms.linkedin.api');
    $uploadUrl = 'https://www.linkedin.com/dms/upload/v2/pic/0/gif-upload';
    $uploaded = null;

    Http::fake([
        "{$api}/rest/images*" => Http::response(['value' => ['uploadUrl' => $uploadUrl, 'image' => 'urn:li:image:gifUrn']]),
        "{$api}/rest/posts*" => Http::response(null, 201, ['x-restli-id' => 'urn:li:share:gif']),
        $uploadUrl => function (Request $request) use (&$uploaded) {
            $uploaded = $request->body();

            return Http::response(null, 201);
        },
        'example.com/medias/loop.gif' => Http::response($gif, 200, ['Content-Type' => 'image/gif']),
    ]);

    $this->publisher->publish($this->post);

    expect($uploaded)->toBe($gif);
    Http::assertSent(fn (Request $request) => $request->url() === "{$api}/rest/posts"
        && data_get($request->data(), 'content.media.id') === 'urn:li:image:gifUrn');
});

test('linkedin publisher sends an animated gif in a multi-image post next to a re-encoded jpeg', function () {
    $gif = file_get_contents(base_path('tests/fixtures/1x1.gif'));
    $this->post->update([
        'media' => [
            ['id' => 'gif-1', 'path' => 'medias/loop.gif', 'url' => 'https://example.com/medias/loop.gif', 'type' => 'image', 'mime_type' => 'image/gif', 'original_filename' => 'loop.gif'],
            ['id' => 'jpg-1', 'path' => 'medias/photo.jpg', 'url' => 'https://example.com/medias/photo.jpg', 'type' => 'image', 'mime_type' => 'image/jpeg', 'original_filename' => 'photo.jpg'],
        ],
    ]);

    $this->mock(MediaOptimizer::class)
        ->shouldReceive('optimizeImage')
        ->once()
        ->andReturnUsing(fn () => tap(tempnam(sys_get_temp_dir(), 'li_jpg_'), fn ($path) => file_put_contents($path, 'jpeg-bytes')));

    $api = config('trypost.platforms.linkedin.api');
    $uploaded = [];

    Http::fake([
        "{$api}/rest/images*" => Http::sequence()
            ->push(['value' => ['uploadUrl' => 'https://www.linkedin.com/dms/upload/1', 'image' => 'urn:li:image:img1']])
            ->push(['value' => ['uploadUrl' => 'https://www.linkedin.com/dms/upload/2', 'image' => 'urn:li:image:img2']]),
        "{$api}/rest/posts*" => Http::response(null, 201, ['x-restli-id' => 'urn:li:share:multi']),
        'www.linkedin.com/dms/upload/*' => function (Request $request) use (&$uploaded) {
            $uploaded[] = $request->body();

            return Http::response(null, 201);
        },
        'example.com/medias/loop.gif' => Http::response($gif, 200, ['Content-Type' => 'image/gif']),
        'example.com/medias/photo.jpg' => Http::response(linkedInJpegBytes(), 200, ['Content-Type' => 'image/jpeg']),
    ]);

    $this->publisher->publish($this->post);

    expect($uploaded)->toBe([$gif, 'jpeg-bytes']);
    Http::assertSent(fn (Request $request) => $request->url() === "{$api}/rest/posts"
        && data_get($request->data(), 'content.multiImage.images.*.id') === ['urn:li:image:img1', 'urn:li:image:img2']);
});

test('linkedin publisher sends the real alt text on a single image post', function () {
    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-id',
                'path' => 'media/2026-01/test-image.jpg',
                'url' => 'https://example.com/media/2026-01/test-image.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'test.jpg',
                'meta' => ['alt_text' => 'A golden retriever catching a frisbee in the park'],
            ],
        ],
    ]);

    $uploadUrl = 'https://www.linkedin.com/dms/upload/v2/pic/0/C5622AQFake';

    Http::fake(function ($request) use ($uploadUrl) {
        $url = $request->url();

        if (str_contains($url, '/rest/images')) {
            return Http::response([
                'value' => [
                    'uploadUrl' => $uploadUrl,
                    'image' => 'urn:li:image:C5622AQFakeImageUrn',
                ],
            ], 200);
        }

        if ($url === $uploadUrl) {
            return Http::response(null, 201);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:altsingle']);
        }

        // Media download fallback
        return Http::response('fake-image-content', 200);
    });

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/rest/posts')) {
            return false;
        }

        return data_get($request->data(), 'content.media.altText') === 'A golden retriever catching a frisbee in the park'
            && data_get($request->data(), 'content.media.altText') !== 'test.jpg';
    });
});

test('linkedin publisher omits alt text on a single image post when none is set', function () {
    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-id',
                'path' => 'media/2026-01/test-image.jpg',
                'url' => 'https://example.com/media/2026-01/test-image.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'test.jpg',
            ],
        ],
    ]);

    $uploadUrl = 'https://www.linkedin.com/dms/upload/v2/pic/0/C5622AQFake';

    Http::fake(function ($request) use ($uploadUrl) {
        $url = $request->url();

        if (str_contains($url, '/rest/images')) {
            return Http::response([
                'value' => [
                    'uploadUrl' => $uploadUrl,
                    'image' => 'urn:li:image:C5622AQFakeImageUrn',
                ],
            ], 200);
        }

        if ($url === $uploadUrl) {
            return Http::response(null, 201);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:altnone']);
        }

        // Media download fallback
        return Http::response('fake-image-content', 200);
    });

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/rest/posts')) {
            return false;
        }

        $media = data_get($request->data(), 'content.media');

        return is_array($media)
            && $media['id'] === 'urn:li:image:C5622AQFakeImageUrn'
            && ! array_key_exists('altText', $media);
    });
});

test('linkedin publisher truncates single image alt text to the platform max length', function () {
    $longAlt = str_repeat('a', 4200);

    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-id',
                'path' => 'media/2026-01/test-image.jpg',
                'url' => 'https://example.com/media/2026-01/test-image.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'test.jpg',
                'meta' => ['alt_text' => $longAlt],
            ],
        ],
    ]);

    $uploadUrl = 'https://www.linkedin.com/dms/upload/v2/pic/0/C5622AQFake';

    Http::fake(function ($request) use ($uploadUrl) {
        $url = $request->url();

        if (str_contains($url, '/rest/images')) {
            return Http::response([
                'value' => [
                    'uploadUrl' => $uploadUrl,
                    'image' => 'urn:li:image:C5622AQFakeImageUrn',
                ],
            ], 200);
        }

        if ($url === $uploadUrl) {
            return Http::response(null, 201);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:alttrunc']);
        }

        // Media download fallback
        return Http::response('fake-image-content', 200);
    });

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/rest/posts')) {
            return false;
        }

        return data_get($request->data(), 'content.media.altText') === str_repeat('a', 4086);
    });
});

test('linkedin publisher can publish carousel with multiple images', function () {
    $this->post->update(['content_type' => ContentType::LinkedInPost]);
    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-1',
                'path' => 'media/2026-01/carousel-1.jpg',
                'url' => 'https://example.com/media/2026-01/carousel-1.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'carousel-1.jpg',
            ],
            [
                'id' => 'test-media-2',
                'path' => 'media/2026-01/carousel-2.jpg',
                'url' => 'https://example.com/media/2026-01/carousel-2.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'carousel-2.jpg',
            ],
            [
                'id' => 'test-media-3',
                'path' => 'media/2026-01/carousel-3.jpg',
                'url' => 'https://example.com/media/2026-01/carousel-3.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'carousel-3.jpg',
            ],
        ],
    ]);

    $uploadUrls = [
        'https://www.linkedin.com/dms/upload/v2/pic/carousel/1',
        'https://www.linkedin.com/dms/upload/v2/pic/carousel/2',
        'https://www.linkedin.com/dms/upload/v2/pic/carousel/3',
    ];

    $imageUrns = [
        'urn:li:image:CarouselImageUrn1',
        'urn:li:image:CarouselImageUrn2',
        'urn:li:image:CarouselImageUrn3',
    ];

    $initCallCount = 0;

    Http::fake(function ($request) use ($uploadUrls, $imageUrns, &$initCallCount) {
        $url = $request->url();

        if (str_contains($url, '/rest/images')) {
            $idx = $initCallCount % 3;
            $initCallCount++;

            return Http::response([
                'value' => [
                    'uploadUrl' => $uploadUrls[$idx],
                    'image' => $imageUrns[$idx],
                ],
            ], 200);
        }

        // Image PUT upload
        foreach ($uploadUrls as $uploadUrl) {
            if ($url === $uploadUrl) {
                return Http::response(null, 201);
            }
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:carousel999']);
        }

        // Media download fallback
        return Http::response('fake-image-content', 200);
    });

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('urn:li:share:carousel999');
    expect($result['url'])->toContain('linkedin.com/feed/update/urn:li:share:carousel999');

    // Each multiImage entry must carry the image URN under `id` (LinkedIn rejects `media`).
    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/rest/posts')) {
            return false;
        }
        $images = data_get($request->data(), 'content.multiImage.images');

        return is_array($images)
            && count($images) === 3
            && data_get($images, '0.id') === 'urn:li:image:CarouselImageUrn1'
            && ! array_key_exists('media', $images[0]);
    });
});

test('linkedin publisher sends per-image alt text on a carousel, not the filename', function () {
    $this->post->update(['content_type' => ContentType::LinkedInPost]);
    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-1',
                'path' => 'media/2026-01/carousel-1.jpg',
                'url' => 'https://example.com/media/2026-01/carousel-1.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'carousel-1.jpg',
                'meta' => ['alt_text' => 'A sunset over the mountains'],
            ],
            [
                'id' => 'test-media-2',
                'path' => 'media/2026-01/carousel-2.jpg',
                'url' => 'https://example.com/media/2026-01/carousel-2.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'carousel-2.jpg',
            ],
        ],
    ]);

    $uploadUrls = [
        'https://www.linkedin.com/dms/upload/v2/pic/carousel/alt/1',
        'https://www.linkedin.com/dms/upload/v2/pic/carousel/alt/2',
    ];

    $imageUrns = [
        'urn:li:image:CarouselAltUrn1',
        'urn:li:image:CarouselAltUrn2',
    ];

    $initCallCount = 0;

    Http::fake(function ($request) use ($uploadUrls, $imageUrns, &$initCallCount) {
        $url = $request->url();

        if (str_contains($url, '/rest/images')) {
            $idx = $initCallCount % 2;
            $initCallCount++;

            return Http::response([
                'value' => [
                    'uploadUrl' => $uploadUrls[$idx],
                    'image' => $imageUrns[$idx],
                ],
            ], 200);
        }

        foreach ($uploadUrls as $uploadUrl) {
            if ($url === $uploadUrl) {
                return Http::response(null, 201);
            }
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:carouselalt']);
        }

        // Media download fallback
        return Http::response('fake-image-content', 200);
    });

    $this->publisher->publish($this->post);

    // The first image carries the user's real alt text (not the filename); the
    // second has no alt_text set, so its `altText` key is omitted entirely.
    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/rest/posts')) {
            return false;
        }

        $images = data_get($request->data(), 'content.multiImage.images');

        return is_array($images)
            && count($images) === 2
            && data_get($images, '0.altText') === 'A sunset over the mountains'
            && ! array_key_exists('altText', $images[1]);
    });
});

test('linkedin publisher caps a carousel at the platform max images', function () {
    $media = [];
    for ($i = 1; $i <= 12; $i++) {
        $media[] = [
            'id' => "test-media-{$i}",
            'path' => "media/2026-01/carousel-{$i}.jpg",
            'url' => "https://example.com/media/2026-01/carousel-{$i}.jpg",
            'mime_type' => 'image/jpeg',
            'original_filename' => "carousel-{$i}.jpg",
        ];
    }
    $this->post->update(['media' => $media]);

    $initCallCount = 0;

    Http::fake(function ($request) use (&$initCallCount) {
        $url = $request->url();

        if (str_contains($url, '/rest/images')) {
            $initCallCount++;

            return Http::response([
                'value' => [
                    'uploadUrl' => "https://www.linkedin.com/dms/upload/v2/pic/carousel/{$initCallCount}",
                    'image' => "urn:li:image:CarouselImageUrn{$initCallCount}",
                ],
            ], 200);
        }

        if (str_contains($url, '/dms/upload/v2/pic/carousel/')) {
            return Http::response(null, 201);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:capped']);
        }

        return Http::response('fake-image-content', 200);
    });

    $this->publisher->publish($this->post);

    // Only the first 10 images (LinkedIn::maxImages) are uploaded; the extra 2 are dropped.
    expect($initCallCount)->toBe(10);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/rest/posts')) {
            return false;
        }

        return count(data_get($request->data(), 'content.multiImage.images', [])) === 10;
    });
});

test('linkedin publisher can publish post with video', function () {
    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-video',
                'path' => 'media/2026-01/test-video.mp4',
                'url' => 'https://example.com/media/2026-01/test-video.mp4',
                'mime_type' => 'video/mp4',
                'original_filename' => 'test-video.mp4',
            ],
        ],
    ]);

    $chunkUploadUrl = 'https://www.linkedin.com/dms/upload/v2/chunk/video/1';

    Http::fake(function ($request) use ($chunkUploadUrl) {
        $url = $request->url();

        if (str_contains($url, 'initializeUpload') && str_contains($url, '/rest/videos')) {
            return Http::response([
                'value' => [
                    'video' => 'urn:li:video:FakeVideoUrn',
                    'uploadToken' => 'upload-token-abc',
                    'uploadInstructions' => [
                        [
                            'uploadUrl' => $chunkUploadUrl,
                            'firstByte' => 0,
                            'lastByte' => 1023,
                        ],
                    ],
                ],
            ], 200);
        }

        if ($url === $chunkUploadUrl) {
            return Http::response(null, 200, ['etag' => '"etag-abc123"']);
        }

        if (str_contains($url, 'finalizeUpload') && str_contains($url, '/rest/videos')) {
            return Http::response(null, 200);
        }

        if (str_contains($url, '/rest/videos/')) {
            return Http::response(['status' => 'AVAILABLE'], 200);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:1111111111']);
        }

        // Media download fallback
        return Http::response(str_repeat('x', 1024), 200);
    });

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('urn:li:share:1111111111');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'initializeUpload'));
    Http::assertSent(fn ($request) => str_contains($request->url(), 'finalizeUpload'));
    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/posts'));
});

test('linkedin publisher never sends altText on a single video post even if the video carries alt text', function () {
    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-video',
                'path' => 'media/2026-01/test-video.mp4',
                'url' => 'https://example.com/media/2026-01/test-video.mp4',
                'mime_type' => 'video/mp4',
                'original_filename' => 'test-video.mp4',
                'meta' => ['alt_text' => 'alt text must not be sent on a video payload'],
            ],
        ],
    ]);

    $chunkUploadUrl = 'https://www.linkedin.com/dms/upload/v2/chunk/video/1';

    Http::fake(function ($request) use ($chunkUploadUrl) {
        $url = $request->url();

        if (str_contains($url, 'initializeUpload') && str_contains($url, '/rest/videos')) {
            return Http::response([
                'value' => [
                    'video' => 'urn:li:video:FakeVideoUrn',
                    'uploadToken' => 'upload-token-abc',
                    'uploadInstructions' => [
                        ['uploadUrl' => $chunkUploadUrl, 'firstByte' => 0, 'lastByte' => 1023],
                    ],
                ],
            ], 200);
        }

        if ($url === $chunkUploadUrl) {
            return Http::response(null, 200, ['etag' => '"etag-abc123"']);
        }

        if (str_contains($url, 'finalizeUpload') && str_contains($url, '/rest/videos')) {
            return Http::response(null, 200);
        }

        if (str_contains($url, '/rest/videos/')) {
            return Http::response(['status' => 'AVAILABLE'], 200);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:videonoalt']);
        }

        return Http::response(str_repeat('x', 1024), 200);
    });

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/rest/posts')) {
            return false;
        }

        $media = data_get($request->data(), 'content.media');

        return is_array($media)
            && data_get($media, 'id') === 'urn:li:video:FakeVideoUrn'
            && ! array_key_exists('altText', $media);
    });
});

test('linkedin publisher uploads a video across multiple chunks', function () {
    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-video',
                'path' => 'media/2026-01/test-video.mp4',
                'url' => 'https://example.com/media/2026-01/test-video.mp4',
                'mime_type' => 'video/mp4',
                'original_filename' => 'test-video.mp4',
            ],
        ],
    ]);

    $chunkBase = 'https://www.linkedin.com/dms/upload/v2/chunk/video/';
    $chunkPuts = 0;

    Http::fake(function ($request) use ($chunkBase, &$chunkPuts) {
        $url = $request->url();

        if (str_contains($url, 'initializeUpload') && str_contains($url, '/rest/videos')) {
            return Http::response([
                'value' => [
                    'video' => 'urn:li:video:FakeVideoUrn',
                    'uploadToken' => 'upload-token-abc',
                    'uploadInstructions' => [
                        ['uploadUrl' => $chunkBase.'0', 'firstByte' => 0, 'lastByte' => 1023],
                        ['uploadUrl' => $chunkBase.'1', 'firstByte' => 1024, 'lastByte' => 2047],
                        ['uploadUrl' => $chunkBase.'2', 'firstByte' => 2048, 'lastByte' => 3071],
                    ],
                ],
            ], 200);
        }

        if (str_starts_with($url, $chunkBase)) {
            $chunkPuts++;

            return Http::response(null, 200, ['etag' => '"etag-'.$chunkPuts.'"']);
        }

        if (str_contains($url, 'finalizeUpload') && str_contains($url, '/rest/videos')) {
            return Http::response(null, 200);
        }

        if (str_contains($url, '/rest/videos/')) {
            return Http::response(['status' => 'AVAILABLE'], 200);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:multichunk']);
        }

        return Http::response(str_repeat('x', 4096), 200);
    });

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('urn:li:share:multichunk');
    expect($chunkPuts)->toBe(3);

    // All three chunk etags are collected and sent to finalize.
    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'finalizeUpload')) {
            return false;
        }

        return count(data_get($request->data(), 'finalizeUploadRequest.uploadedPartIds', [])) === 3;
    });
});

test('linkedin publisher can publish a document (pdf carousel) with a title', function () {
    $this->post->update([
        'content_type' => ContentType::LinkedInPost,
        'meta' => ['document_title' => 'My Slides'],
    ]);
    $this->post->update([
        'media' => [
            [
                'id' => 'doc-media-1',
                'path' => 'media/2026-01/deck.pdf',
                'url' => 'https://example.com/media/2026-01/deck.pdf',
                'mime_type' => 'application/pdf',
                'original_filename' => 'deck.pdf',
            ],
        ],
    ]);

    $uploadUrl = 'https://www.linkedin.com/dms-uploads/document/0';

    Http::fake(function ($request) use ($uploadUrl) {
        $url = $request->url();

        if (str_contains($url, '/rest/documents') && str_contains($url, 'initializeUpload')) {
            return Http::response([
                'value' => [
                    'uploadUrl' => $uploadUrl,
                    'document' => 'urn:li:document:FakeDocUrn',
                ],
            ], 200);
        }

        if ($url === $uploadUrl) {
            return Http::response(null, 201);
        }

        if (str_contains($url, '/rest/documents/')) {
            return Http::response(['status' => 'AVAILABLE'], 200);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:doc999']);
        }

        return Http::response('fake-pdf-bytes', 200);
    });

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('urn:li:share:doc999');
    expect($result['url'])->toContain('linkedin.com/feed/update/urn:li:share:doc999');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/documents') && str_contains($request->url(), 'initializeUpload'));
    Http::assertSent(function ($request) use ($uploadUrl) {
        return $request->url() === $uploadUrl
            && $request->hasHeader('Content-Type', 'application/pdf');
    });
    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/rest/posts')) {
            return false;
        }

        return data_get($request->data(), 'content.media.id') === 'urn:li:document:FakeDocUrn'
            && data_get($request->data(), 'content.media.title') === 'My Slides';
    });
});

test('linkedin publisher document title falls back to the file name', function () {
    $this->post->update(['content_type' => ContentType::LinkedInPost]);
    $this->post->update([
        'media' => [
            [
                'id' => 'doc-media-1',
                'path' => 'media/2026-01/whitepaper.pdf',
                'url' => 'https://example.com/media/2026-01/whitepaper.pdf',
                'mime_type' => 'application/pdf',
                'original_filename' => 'whitepaper.pdf',
            ],
        ],
    ]);

    $uploadUrl = 'https://www.linkedin.com/dms-uploads/document/1';

    Http::fake(function ($request) use ($uploadUrl) {
        $url = $request->url();

        if (str_contains($url, '/rest/documents') && str_contains($url, 'initializeUpload')) {
            return Http::response(['value' => ['uploadUrl' => $uploadUrl, 'document' => 'urn:li:document:Doc2']], 200);
        }

        if ($url === $uploadUrl) {
            return Http::response(null, 201);
        }

        if (str_contains($url, '/rest/documents/')) {
            return Http::response(['status' => 'AVAILABLE'], 200);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:doc2']);
        }

        return Http::response('fake-pdf-bytes', 200);
    });

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/rest/posts')) {
            return false;
        }

        return data_get($request->data(), 'content.media.title') === 'whitepaper.pdf';
    });
});

test('linkedin publisher waits for document processing before posting', function () {
    $this->post->update(['content_type' => ContentType::LinkedInPost]);
    $this->post->update([
        'media' => [
            [
                'id' => 'doc-media-1',
                'path' => 'media/2026-01/deck.pdf',
                'url' => 'https://example.com/media/2026-01/deck.pdf',
                'mime_type' => 'application/pdf',
                'original_filename' => 'deck.pdf',
            ],
        ],
    ]);

    $uploadUrl = 'https://www.linkedin.com/dms-uploads/document/2';

    Http::fake(function ($request) use ($uploadUrl) {
        $url = $request->url();

        if (str_contains($url, '/rest/documents') && str_contains($url, 'initializeUpload')) {
            return Http::response(['value' => ['uploadUrl' => $uploadUrl, 'document' => 'urn:li:document:Doc3']], 200);
        }

        if ($url === $uploadUrl) {
            return Http::response(null, 201);
        }

        if (str_contains($url, '/rest/documents/')) {
            return Http::response(['status' => 'AVAILABLE'], 200);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:doc3']);
        }

        return Http::response('fake-pdf-bytes', 200);
    });

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/documents/urn'));
});

test('linkedin publisher throws and does not post when document processing fails', function () {
    $this->post->update(['content_type' => ContentType::LinkedInPost]);
    $this->post->update([
        'media' => [
            [
                'id' => 'doc-media-1',
                'path' => 'media/2026-01/deck.pdf',
                'url' => 'https://example.com/media/2026-01/deck.pdf',
                'mime_type' => 'application/pdf',
                'original_filename' => 'deck.pdf',
            ],
        ],
    ]);

    $uploadUrl = 'https://www.linkedin.com/dms-uploads/document/fail';

    Http::fake(function ($request) use ($uploadUrl) {
        $url = $request->url();

        if (str_contains($url, '/rest/documents') && str_contains($url, 'initializeUpload')) {
            return Http::response(['value' => ['uploadUrl' => $uploadUrl, 'document' => 'urn:li:document:Fail']], 200);
        }

        if ($url === $uploadUrl) {
            return Http::response(null, 201);
        }

        if (str_contains($url, '/rest/documents/')) {
            return Http::response(['status' => 'PROCESSING_FAILED'], 200);
        }

        return Http::response('fake-pdf-bytes', 200);
    });

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(Exception::class, 'LinkedIn document processing failed');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/rest/posts'));
});

test('a linkedin upload still processing waits in the queue with its urn', function (string $mimeType, string $file, string $resource) {
    $this->post->update(['media' => [linkedInMediaFile($mimeType, $file)]]);
    fakeLinkedInMedia(fn () => Http::response(['status' => 'PROCESSING']));

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (PlatformUnavailableException $exception) use ($resource) {
            expect($exception->retryLadderSeconds)->toBe([5, 15, 30, 60, 120, 300, 600, 900, 1800])
                ->and($exception->getMessage())->toBe("LinkedIn {$resource} urn:li:{$resource}:1 is not ready: PROCESSING")
                ->and($exception->failure->userMessage)->toBe("LinkedIn {$resource} processing did not complete in time.")
                ->and($exception->failure->category)->toBe(ErrorCategory::ServerError)
                ->and($exception->failure->platformErrorCode)->toBe('PROCESSING')
                ->and($exception->failure->rawResponse)->toBe('{"status":"PROCESSING"}');
        });

    expect(data_get($this->post->fresh()->error_context, PublishCheckpoint::LINKEDIN_MEDIA))
        ->toEqual(['key' => PublishCheckpoint::uploadedMediaKey('media-1', "https://example.com/media/2026-01/{$file}"), 'urn' => "urn:li:{$resource}:1"]);
    expect(linkedInStatusReads())->toHaveCount(1);
    expect(linkedInPostRequests())->toBeEmpty();
})->with('linkedin processed media');

test('a linkedin upload resumes on its urn without uploading again', function (string $mimeType, string $file, string $resource) {
    $media = linkedInMediaFile($mimeType, $file);
    $this->post->update(['media' => [$media], 'error_context' => linkedInUploadCheckpoint($media, "urn:li:{$resource}:1")]);
    fakeLinkedInMedia(fn () => Http::response(['status' => 'AVAILABLE']));

    $this->publisher->publish($this->post);

    expect(linkedInUploads())->toBeEmpty()
        ->and(linkedInStatusReads())->toHaveCount(1);
    Http::assertSent(fn (Request $request): bool => Str::endsWith($request->url(), "/rest/{$resource}s/urn%3Ali%3A{$resource}%3A1"));
    Http::assertSent(fn (Request $request): bool => Str::endsWith($request->url(), '/rest/posts')
        && data_get($request->data(), 'content.media.id') === "urn:li:{$resource}:1");
})->with('linkedin processed media');

test('a linkedin upload keeps waiting while its status is unknown', function (Closure $status, string $answer) {
    Sleep::fake();
    $media = linkedInMediaFile('video/mp4', 'clip.mp4');
    $checkpoint = linkedInUploadCheckpoint($media, 'urn:li:video:1');
    $this->post->update(['media' => [$media], 'error_context' => $checkpoint]);
    fakeLinkedInMedia($status);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(PlatformUnavailableException::class, "LinkedIn video urn:li:video:1 is not ready: {$answer}");

    expect($this->post->fresh()->error_context)->toEqual($checkpoint)
        ->and(linkedInUploads())->toBeEmpty();
})->with([
    'rate limit' => [fn () => Http::response(['message' => 'Too many requests'], 429), 'HTTP 429'],
    'server error' => [fn () => Http::response(['message' => 'Unavailable', 'status' => 503], 503), 'HTTP 503'],
    'server error without a body' => [fn () => Http::response(null, 502), 'HTTP 502'],
    'not found' => [fn () => Http::response(['message' => 'Not found', 'status' => 404], 404), 'HTTP 404'],
    'connection lost' => [fn () => throw new ConnectionException('cURL error 28'), 'no response'],
    'waiting upload' => [fn () => Http::response(['status' => 'WAITING_UPLOAD']), 'WAITING_UPLOAD'],
    'status not documented' => [fn () => Http::response(['status' => 'SOMETHING_NEW']), 'SOMETHING_NEW'],
    'no status' => [fn () => Http::response([]), 'HTTP 200'],
]);

test('a linkedin upload of another media is ignored', function () {
    $checkpoint = linkedInUploadCheckpoint(linkedInMediaFile('video/mp4', 'replaced.mp4'), 'urn:li:video:old');
    $this->post->update(['media' => [linkedInMediaFile('video/mp4', 'clip.mp4')], 'error_context' => $checkpoint]);
    fakeLinkedInMedia(fn () => Http::response(['status' => 'AVAILABLE']));

    $this->publisher->publish($this->post);

    expect(linkedInUploads())->toHaveCount(1);
    Http::assertSent(fn (Request $request): bool => Str::endsWith($request->url(), '/rest/posts')
        && data_get($request->data(), 'content.media.id') === 'urn:li:video:1');
});

test('a linkedin token that expires while the upload processes resumes on the same urn', function () {
    $this->post->update(['media' => [linkedInMediaFile('video/mp4', 'clip.mp4')]]);
    $this->mock(ConnectionVerifier::class)->shouldReceive('refreshToken')->once();
    $statuses = Http::sequence()->push(['message' => 'Expired token'], 401)->push(['status' => 'AVAILABLE']);
    fakeLinkedInMedia($statuses(...));

    $this->publisher->publish($this->post);

    expect(linkedInUploads())->toHaveCount(1);
    expect(linkedInPostRequests())->toHaveCount(1);
});

test('a linkedin status read refused by the network fails at once', function () {
    $this->post->update(['media' => [linkedInMediaFile('video/mp4', 'clip.mp4')]]);
    fakeLinkedInMedia(fn () => Http::response(['message' => 'Not enough permissions'], 403));

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(fn (LinkedInPublishException $exception) => expect($exception->category)->toBe(ErrorCategory::Permission));

    expect(linkedInStatusReads())->toHaveCount(1);
});

test('a linkedin upload that fails processing keeps the reason linkedin gave', function () {
    $this->post->update(['media' => [linkedInMediaFile('video/mp4', 'clip.mp4')]]);
    fakeLinkedInMedia(fn () => Http::response(['status' => 'PROCESSING_FAILED', 'processingFailureReason' => 'Unsupported codec']));

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (LinkedInPublishException $exception) {
            expect($exception->userMessage)->toBe('LinkedIn video processing failed.')
                ->and($exception->category)->toBe(ErrorCategory::ServerError)
                ->and($exception->platformErrorCode)->toBe('PROCESSING_FAILED')
                ->and($exception->rawResponse)->toContain('Unsupported codec');
        });

    expect(linkedInPostRequests())->toBeEmpty();
});

test('linkedin publisher throws and does not post when document init fails', function () {
    $this->post->update(['content_type' => ContentType::LinkedInPost]);
    $this->post->update([
        'media' => [[
            'id' => 'doc-media-1', 'path' => 'media/2026-01/deck.pdf',
            'url' => 'https://example.com/media/2026-01/deck.pdf',
            'mime_type' => 'application/pdf', 'original_filename' => 'deck.pdf',
        ]],
    ]);

    Http::fake(function ($request) {
        if (str_contains($request->url(), '/rest/documents') && str_contains($request->url(), 'initializeUpload')) {
            return Http::response(['message' => 'Invalid request', 'status' => 400], 400);
        }

        return Http::response('fake-pdf-bytes', 200);
    });

    expect(fn () => $this->publisher->publish($this->post))->toThrow(Exception::class);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/rest/posts'));
});

test('a dropped linkedin media download waits for the publish retry ladder', function (string $mimeType, string $file) {
    $this->post->update([
        'media' => [[
            'id' => 'media-1', 'path' => "media/2026-01/{$file}",
            'url' => "https://example.com/media/2026-01/{$file}",
            'mime_type' => $mimeType, 'original_filename' => $file,
        ]],
    ]);

    Http::fake([
        'https://example.com/*' => Http::failedConnection('cURL error 18: transfer closed with 33104435 bytes remaining to read'),
        '*/rest/documents*' => Http::response(['value' => ['uploadUrl' => 'https://upload.example.test/doc', 'document' => 'urn:li:document:1']], 200),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(PlatformUnavailableException::class, 'Media download dropped');

    Http::assertNotSent(fn (Request $request): bool => Str::contains($request->url(), '/rest/posts'));
})->with([
    'image' => ['image/jpeg', 'photo.jpg'],
    'video' => ['video/mp4', 'clip.mp4'],
    'document' => ['application/pdf', 'deck.pdf'],
]);

test('a refused linkedin media download fails without creating the post', function (string $mimeType, string $file) {
    $this->post->update([
        'media' => [[
            'id' => 'media-1', 'path' => "media/2026-01/{$file}",
            'url' => "https://example.com/media/2026-01/{$file}",
            'mime_type' => $mimeType, 'original_filename' => $file,
        ]],
    ]);

    Http::fake([
        'https://example.com/*' => Http::response('missing', 404),
        '*/rest/documents*' => Http::response(['value' => ['uploadUrl' => 'https://upload.example.test/doc', 'document' => 'urn:li:document:1']], 200),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(LinkedInPublishException::class, __('posts.errors.media_unavailable', ['platform' => Platform::LinkedIn->label()]));

    Http::assertNotSent(fn (Request $request): bool => Str::contains($request->url(), '/rest/posts'));
})->with([
    'image' => ['image/jpeg', 'photo.jpg'],
    'video' => ['video/mp4', 'clip.mp4'],
    'document' => ['application/pdf', 'deck.pdf'],
]);

test('linkedin publisher retries a LinkedIn 5xx while uploading media before the post exists', function (string $initPath, string $mimeType, string $file) {
    $this->post->update([
        'media' => [[
            'id' => 'media-1', 'path' => "media/2026-01/{$file}",
            'url' => "https://example.com/media/2026-01/{$file}",
            'mime_type' => $mimeType, 'original_filename' => $file,
        ]],
    ]);

    Http::fake(function ($request) use ($initPath) {
        if (str_contains($request->url(), $initPath)) {
            return Http::response(['message' => 'RestException{_response=RestResponse[status=500]}', 'status' => 500], 500);
        }

        return Http::response('fake-bytes', 200);
    });

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(fn (PlatformUnavailableException $exception) => expect($exception->httpStatus)->toBe(500));

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/rest/posts'));
    expect(PublishCheckpoint::linkedInMedia($this->post->fresh()->error_context))->toBeNull();
})->with([
    'image' => ['/rest/images', 'image/jpeg', 'photo.jpg'],
    'video' => ['/rest/videos', 'video/mp4', 'clip.mp4'],
    'document' => ['/rest/documents', 'application/pdf', 'deck.pdf'],
]);

test('media LinkedIn refuses before the post exists never says the post may be live', function () {
    $this->post->update([
        'media' => [[
            'id' => 'media-1', 'path' => 'media/2026-01/photo.jpg',
            'url' => 'https://example.com/media/2026-01/photo.jpg',
            'mime_type' => 'image/jpeg', 'original_filename' => 'photo.jpg',
        ]],
    ]);
    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/images*' => Http::response(['message' => 'Rejected'], 422),
        '*' => Http::response('fake-bytes'),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(LinkedInPublishException::class, 'Invalid post data. Please check your content.');

    Http::assertNotSent(fn (Request $request): bool => Str::contains($request->url(), '/rest/posts'));
});

test('linkedin publisher retries a LinkedIn 5xx after the media upload starts and before the post exists', function (string $failingStep, string $mimeType, string $file) {
    $this->post->update([
        'media' => [[
            'id' => 'media-1', 'path' => "media/2026-01/{$file}",
            'url' => "https://example.com/media/2026-01/{$file}",
            'mime_type' => $mimeType, 'original_filename' => $file,
        ]],
    ]);

    $uploadUrls = [
        'image upload' => 'https://www.linkedin.com/dms/upload/image/1',
        'video chunk' => 'https://www.linkedin.com/dms/upload/video/1',
        'document upload' => 'https://www.linkedin.com/dms/upload/document/1',
    ];

    Http::fake(function ($request) use ($failingStep, $uploadUrls) {
        $url = $request->url();
        $failingUrl = $failingStep === 'video finalize' ? 'finalizeUpload' : $uploadUrls[$failingStep];

        if (str_contains($url, $failingUrl)) {
            return Http::response(['message' => 'RestException{_response=RestResponse[status=503]}', 'status' => 503], 503);
        }

        if (str_contains($url, '/rest/images')) {
            return Http::response(['value' => ['uploadUrl' => $uploadUrls['image upload'], 'image' => 'urn:li:image:1']], 200);
        }

        if (str_contains($url, '/rest/videos') && str_contains($url, 'initializeUpload')) {
            return Http::response(['value' => [
                'video' => 'urn:li:video:1',
                'uploadToken' => 'upload-token',
                'uploadInstructions' => [['uploadUrl' => $uploadUrls['video chunk'], 'firstByte' => 0, 'lastByte' => 9]],
            ]], 200);
        }

        if (str_contains($url, '/rest/documents') && str_contains($url, 'initializeUpload')) {
            return Http::response(['value' => ['uploadUrl' => $uploadUrls['document upload'], 'document' => 'urn:li:document:1']], 200);
        }

        if (in_array($url, $uploadUrls, true)) {
            return Http::response(null, 201, ['etag' => '"etag-1"']);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:1']);
        }

        return Http::response('fake-bytes', 200);
    });

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(fn (PlatformUnavailableException $exception) => expect($exception->httpStatus)->toBe(503));

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/rest/posts'));
})->with([
    'image upload' => ['image upload', 'image/jpeg', 'photo.jpg'],
    'video chunk' => ['video chunk', 'video/mp4', 'clip.mp4'],
    'video finalize' => ['video finalize', 'video/mp4', 'clip.mp4'],
    'document upload' => ['document upload', 'application/pdf', 'deck.pdf'],
]);

test('linkedin publisher throws when document init response is missing the urn', function () {
    $this->post->update(['content_type' => ContentType::LinkedInPost]);
    $this->post->update([
        'media' => [[
            'id' => 'doc-media-1', 'path' => 'media/2026-01/deck.pdf',
            'url' => 'https://example.com/media/2026-01/deck.pdf',
            'mime_type' => 'application/pdf', 'original_filename' => 'deck.pdf',
        ]],
    ]);

    Http::fake(function ($request) {
        if (str_contains($request->url(), '/rest/documents') && str_contains($request->url(), 'initializeUpload')) {
            return Http::response(['value' => []], 200); // no uploadUrl / document
        }

        return Http::response('fake-pdf-bytes', 200);
    });

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(LinkedInPublishException::class, 'did not accept the document upload');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/rest/posts'));
});

test('linkedin publisher treats a 401 response without an error code as a token error', function () {
    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(['message' => 'Unauthorized'], 401),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(TokenExpiredException::class);
});

test('linkedin publisher does NOT rotate the token when it is only expiring soon but still valid', function () {
    $this->socialAccount->update([
        'token_expires_at' => now()->addMinutes(5),
        'refresh_token' => 'refresh-token-123',
    ]);
    $originalAccessToken = $this->socialAccount->access_token;

    Http::fake([
        config('trypost.platforms.linkedin.oauth_api').'/oauth/v2/accessToken' => Http::response([
            'access_token' => 'new-access-token',
            'refresh_token' => 'new-refresh-token',
            'expires_in' => 3600,
        ], 200),
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(null, 201, ['x-restli-id' => 'urn:li:share:soon']),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('urn:li:share:soon');

    // A still-valid token is used as-is — the single-use refresh_token is not rotated.
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'oauth/v2/accessToken'));
    $this->socialAccount->refresh();
    expect($this->socialAccount->access_token)->toBe($originalAccessToken);
});

test('linkedin publisher falls back to an empty id and null url when the post id header is missing', function () {
    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(null, 201),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('');
    expect($result['url'])->toBeNull();
});

test('linkedin publisher keeps links intact', function () {

    $this->post->update(['content' => 'New post: https://trypost.it/blog']);

    $this->mock(LinkCardFetcher::class)->shouldReceive('fetch')->once()->andReturn(null);

    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:1234567890',
        ]),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/posts')
        && $request['commentary'] === 'New post: https://trypost.it/blog'
        && ! isset($request['content']));
});

test('linkedin publisher sends an article card for a text post that contains a link', function () {
    $this->post->update(['content' => 'Read this https://example.com/article today.']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: 'The Article',
            description: 'A great read',
            imageUrl: null,
        ));

    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:article1',
        ]),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        $article = $request['content']['article'] ?? null;

        return str_contains($request->url(), '/rest/posts')
            && $request['commentary'] === 'Read this https://example.com/article today.'
            && $article['source'] === 'https://example.com/article'
            && $article['title'] === 'The Article'
            && $article['description'] === 'A great read'
            && ! isset($article['thumbnail']);
    });
});

test('linkedin publisher sends no article when the user dropped the link preview', function () {
    $this->post->update(['content' => 'Read this https://example.com/article today.']);
    $this->post->update(['meta' => ['link_preview' => false]]);

    $this->mock(LinkCardFetcher::class)->shouldReceive('fetch')->never();

    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:1234567890',
        ]),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/posts')
        && $request['commentary'] === 'Read this https://example.com/article today.'
        && ! isset($request['content']));
});

test('linkedin publisher skips the article card when the page has no title', function () {
    $this->post->update(['content' => 'Read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: '   ',
            description: 'Only a description',
            imageUrl: null,
        ));

    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:notitle',
        ]),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/posts')
        && ! isset($request['content']));
});

test('linkedin publisher prefers attached media over a link card', function () {
    $this->post->update([
        'content' => 'see https://example.com/article',
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    $this->mock(LinkCardFetcher::class)->shouldNotReceive('fetch');

    $uploadUrl = 'https://www.linkedin.com/dms/upload/v2/pic/0/C5622AQFake';

    Http::fake(function ($request) use ($uploadUrl) {
        $url = $request->url();

        if (str_contains($url, '/rest/images')) {
            return Http::response([
                'value' => [
                    'uploadUrl' => $uploadUrl,
                    'image' => 'urn:li:image:C5622AQFakeImageUrn',
                ],
            ], 200);
        }

        if ($url === $uploadUrl) {
            return Http::response(null, 201);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:mediawins']);
        }

        return Http::response('fake-image-content', 200);
    });

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/posts')
        && isset($request['content']['media']['id'])
        && ! isset($request['content']['article']));
});

test('linkedin publisher uploads the article thumbnail', function () {
    $this->post->update(['content' => 'Read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: 'The Article',
            description: 'A great read',
            imageUrl: 'https://93.184.216.34/card.jpg',
        ));

    $this->mock(MediaOptimizer::class)
        ->shouldReceive('optimizeImage')
        ->once()
        ->andReturnUsing(fn () => tap(tempnam(sys_get_temp_dir(), 'li_thumb_'), fn ($path) => file_put_contents($path, 'thumb-bytes')));

    $jpeg = linkedInJpegBytes();
    $uploadUrl = 'https://www.linkedin.com/dms/upload/v2/pic/0/article-thumb';

    Http::fake(function ($request) use ($uploadUrl, $jpeg) {
        $url = $request->url();

        if (str_contains($url, '/rest/images')) {
            return Http::response([
                'value' => [
                    'uploadUrl' => $uploadUrl,
                    'image' => 'urn:li:image:articleThumb',
                ],
            ], 200);
        }

        if ($url === $uploadUrl) {
            return Http::response(null, 201);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:withthumb']);
        }

        return Http::response($jpeg, 200);
    });

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        $article = $request['content']['article'] ?? null;

        return str_contains($request->url(), '/rest/posts')
            && $article['thumbnail'] === 'urn:li:image:articleThumb'
            && $article['source'] === 'https://example.com/article';
    });
});

test('linkedin publisher still publishes the article when the thumbnail cannot be fetched', function () {
    $this->post->update(['content' => 'Read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: 'The Article',
            description: 'A great read',
            imageUrl: 'https://93.184.216.34/missing.jpg',
        ));

    Http::fake(function ($request) {
        if (str_contains($request->url(), '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:nothumb']);
        }

        return Http::response('', 404);
    });

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        $article = $request['content']['article'] ?? null;

        return str_contains($request->url(), '/rest/posts')
            && $article['title'] === 'The Article'
            && ! isset($article['thumbnail']);
    });
});

test('linkedin publisher stops downloading an oversized article thumbnail', function () {
    config()->set('trypost.media.max_size_mb.image', 1);

    $this->post->update(['content' => 'Read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: 'The Article',
            description: 'A great read',
            imageUrl: 'https://93.184.216.34/oversized.jpg',
        ));

    Http::fake(function ($request) {
        if (str_contains($request->url(), '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:oversized']);
        }

        return Http::response(str_repeat('x', (1024 * 1024) + 1), 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => (string) ((1024 * 1024) + 1),
        ]);
    });

    $this->publisher->publish($this->post);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/rest/images'));
    Http::assertSent(function ($request) {
        $article = $request['content']['article'] ?? null;

        return str_contains($request->url(), '/rest/posts')
            && $article['title'] === 'The Article'
            && ! isset($article['thumbnail']);
    });
});

test('linkedin publisher downloads the article thumbnail uncompressed and size-capped', function () {
    $this->post->update(['content' => 'Read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: 'The Article',
            description: 'A great read',
            imageUrl: 'https://93.184.216.34/card.jpg',
        ));

    $thumb = null;
    Http::fake(function ($request, array $options) use (&$thumb) {
        if (str_contains($request->url(), 'card.jpg')) {
            $thumb = ['options' => $options, 'encoding' => $request->header('Accept-Encoding')];

            return Http::response('', 500);
        }

        return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:capped']);
    });

    $this->publisher->publish($this->post);

    expect(data_get($thumb, 'options.decode_content'))->toBeFalse()
        ->and(data_get($thumb, 'options.allow_redirects'))->toBeFalse()
        ->and(data_get($thumb, 'encoding'))->toBe(['identity'])
        ->and(fn () => $thumb['options']['progress'](MediaType::Image->maxSizeInBytes() + 1, 0))->toThrow(RuntimeException::class);
});

test('linkedin publisher publishes the text when the link preview lookup fails', function () {
    $this->post->update(['content' => 'Read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andThrow(new RuntimeException('scrape failed'));

    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:lookupfailed',
        ]),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('urn:li:share:lookupfailed');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/posts')
        && $request['commentary'] === 'Read this https://example.com/article'
        && ! isset($request['content']));
});

test('linkedin publisher blocks the article thumbnail when the image points at a private address', function () {
    $this->post->update(['content' => 'Read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: 'The Article',
            description: 'A great read',
            imageUrl: 'http://127.0.0.1/evil.jpg',
        ));

    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:private',
        ]),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        $article = $request['content']['article'] ?? null;

        return str_contains($request->url(), '/rest/posts')
            && $article['title'] === 'The Article'
            && ! isset($article['thumbnail']);
    });

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '127.0.0.1'));
});

test('linkedin publisher does not follow a redirect on the article thumbnail', function () {
    $this->post->update(['content' => 'Read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: 'The Article',
            description: 'A great read',
            imageUrl: 'https://93.184.216.34/card.jpg',
        ));

    Http::fake([
        'https://93.184.216.34/card.jpg' => Http::response('', 302, ['Location' => 'http://127.0.0.1/internal.jpg']),
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:noredirect',
        ]),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        $article = $request['content']['article'] ?? null;

        return str_contains($request->url(), '/rest/posts')
            && $article['title'] === 'The Article'
            && ! isset($article['thumbnail']);
    });

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '127.0.0.1'));
});

test('linkedin publisher trims the article title and description to what the api accepts', function () {
    $this->post->update(['content' => 'Read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: str_repeat('t', 500),
            description: str_repeat('d', 5000),
            imageUrl: null,
        ));

    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(null, 201, [
            'x-restli-id' => 'urn:li:share:trimmed',
        ]),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        $article = $request['content']['article'] ?? null;

        return str_contains($request->url(), '/rest/posts')
            && mb_strlen($article['title']) === 399
            && mb_strlen($article['description']) === 4085;
    });
});

test('linkedin publisher skips the thumbnail when og:image does not point at an image', function () {
    $this->post->update(['content' => 'Read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->once()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: 'The Article',
            description: 'A great read',
            imageUrl: 'https://93.184.216.34/card.jpg',
        ));

    Http::fake(function ($request) {
        if (str_contains($request->url(), '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:html']);
        }

        return Http::response('<html><body>Not an image</body></html>', 200, ['Content-Type' => 'text/html']);
    });

    $this->publisher->publish($this->post);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/rest/images'));
    Http::assertSent(function ($request) {
        $article = $request['content']['article'] ?? null;

        return str_contains($request->url(), '/rest/posts')
            && $article['title'] === 'The Article'
            && ! isset($article['thumbnail']);
    });
});

test('linkedin publisher refreshes the token when the thumbnail upload is rejected', function () {
    $this->post->update(['content' => 'Read this https://example.com/article']);

    $this->mock(LinkCardFetcher::class)
        ->shouldReceive('fetch')
        ->twice()
        ->andReturn(new LinkCardMetadata(
            uri: 'https://example.com/article',
            title: 'The Article',
            description: 'A great read',
            imageUrl: 'https://93.184.216.34/card.jpg',
        ));

    $this->mock(MediaOptimizer::class)
        ->shouldReceive('optimizeImage')
        ->twice()
        ->andReturnUsing(fn () => tap(tempnam(sys_get_temp_dir(), 'li_thumb_'), fn ($path) => file_put_contents($path, 'thumb-bytes')));

    $jpeg = linkedInJpegBytes();
    $uploadUrl = 'https://www.linkedin.com/dms/upload/v2/pic/0/article-thumb';
    $imageInitCalls = 0;

    Http::fake(function ($request) use ($uploadUrl, $jpeg, &$imageInitCalls) {
        $url = $request->url();

        if (str_contains($url, '/rest/images')) {
            return ++$imageInitCalls === 1
                ? Http::response(['message' => 'Expired token'], 401)
                : Http::response(['value' => ['uploadUrl' => $uploadUrl, 'image' => 'urn:li:image:afterRefresh']], 200);
        }

        if ($url === $uploadUrl) {
            return Http::response(null, 201);
        }

        if (str_contains($url, '/oauth/v2/accessToken')) {
            return Http::response(['access_token' => 'new-access-token', 'refresh_token' => 'new-refresh-token', 'expires_in' => 5184000], 200);
        }

        if (str_contains($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:refreshed']);
        }

        return Http::response($jpeg, 200);
    });

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/oauth/v2/accessToken'));
    Http::assertSent(function ($request) {
        $article = $request['content']['article'] ?? null;

        return str_contains($request->url(), '/rest/posts')
            && $request->hasHeader('Authorization', 'Bearer new-access-token')
            && $article['thumbnail'] === 'urn:li:image:afterRefresh';
    });
});

function linkedInJpegBytes(): string
{
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    imagejpeg($image);
    $bytes = ob_get_clean();
    imagedestroy($image);

    return $bytes === false ? '' : $bytes;
}

function linkedInCommentFake(array $comment): void
{
    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::response(null, 201, ['x-restli-id' => 'urn:li:share:123']),
        config('trypost.platforms.linkedin.api').'/v2/socialActions/*' => Http::sequence($comment),
        config('trypost.platforms.linkedin.oauth_api').'/oauth/v2/accessToken' => Http::response([
            'access_token' => 'refreshed-token',
            'refresh_token' => 'new-refresh-token',
            'expires_in' => 5184000,
        ], 200),
    ]);
}

function linkedInCommentRequests(): Collection
{
    return Http::recorded(fn ($request) => str_contains($request->url(), '/v2/socialActions/'))->map(fn (array $pair) => $pair[0]);
}

function linkedInPostRequests(): Collection
{
    return Http::recorded(fn ($request) => str_ends_with($request->url(), '/rest/posts'));
}

test('a linkedin thread posts its reply as a comment from the member on the new post', function () {
    linkedInCommentFake([Http::response(['id' => '999'], 201, ['x-restli-id' => '999'])]);
    $this->post->update(['meta' => ['thread_replies' => ['Docs (here) @team #php']]]);

    $result = $this->publisher->publish($this->post->fresh());

    expect($result)->toBe([
        'id' => 'urn:li:share:123',
        'url' => 'https://www.linkedin.com/feed/update/urn:li:share:123',
        'thread_reply_ids' => ['999'],
    ]);

    $request = linkedInCommentRequests()->sole();
    expect($request->method())->toBe('POST')
        ->and($request->url())->toBe(config('trypost.platforms.linkedin.api').'/v2/socialActions/urn%3Ali%3Ashare%3A123/comments')
        ->and($request->header('X-Restli-Protocol-Version'))->toBe(['2.0.0'])
        ->and($request->data())->toBe([
            'actor' => 'urn:li:person:abc123xyz',
            'object' => 'urn:li:share:123',
            'message' => ['text' => 'Docs (here) @team #php'],
        ]);
});

test('a linkedin comment is sent as text only, even when a stored reply still carries media', function () {
    linkedInCommentFake([Http::response([], 201, ['x-restli-id' => '999'])]);
    $image = ['id' => 'comment-image', 'path' => 'medias/photo.jpg', 'url' => 'https://example.com/medias/photo.jpg', 'type' => 'image', 'mime_type' => 'image/jpeg', 'original_filename' => 'photo.jpg'];
    $this->post->update(['meta' => ['thread_replies' => [['text' => 'The chart', 'media' => [$image]]]]]);

    $this->publisher->publish($this->post->fresh());

    expect(linkedInCommentRequests()->sole()->data())->toBe([
        'actor' => 'urn:li:person:abc123xyz',
        'object' => 'urn:li:share:123',
        'message' => ['text' => 'The chart'],
    ]);
});

test('a linkedin post without a reply sends no comment request', function () {
    linkedInCommentFake([Http::response([], 201, ['x-restli-id' => '999'])]);

    $result = $this->publisher->publish($this->post->fresh());

    expect($result)->not->toHaveKey('thread_reply_ids')
        ->and(linkedInCommentRequests())->toBeEmpty();
});

test('a linkedin thread resumed after the post went live only posts the comment', function () {
    linkedInCommentFake([Http::response([], 201, ['x-restli-id' => '999'])]);
    $this->post->update(['meta' => ['thread_replies' => ['Link below']]]);
    $this->post->forceFill(['error_context' => [ThreadProgress::KEY => [
        ['hash' => 'stored-root', 'id' => 'urn:li:share:123', 'url' => 'https://www.linkedin.com/feed/update/urn:li:share:123'],
    ]]])->save();

    $result = $this->publisher->publish($this->post->fresh());

    expect($result['thread_reply_ids'])->toBe(['999'])
        ->and(linkedInPostRequests())->toBeEmpty()
        ->and(linkedInCommentRequests())->toHaveCount(1);
});

test('a linkedin comment that is not confirmed is never sent again on its own', function (Closure $answer, ?string $code, ?string $rawResponse) {
    linkedInCommentFake([$answer()]);
    $this->post->update(['meta' => ['thread_replies' => ['Link below']]]);

    expect(fn () => $this->publisher->publish($this->post->fresh()))->toThrow(function (LinkedInPublishException $exception) use ($code, $rawResponse): void {
        expect($exception->userMessage)->toBe(__('posts.errors.linkedin.comment_unconfirmed'))
            ->and($exception->category)->toBe(ErrorCategory::ServerError)
            ->and($exception->platformErrorCode)->toBe($code)
            ->and($exception->rawResponse)->toBe($rawResponse);
    });
    expect(fn () => $this->publisher->publish($this->post->fresh()))
        ->toThrow(LinkedInPublishException::class, __('posts.errors.linkedin.comment_unconfirmed'));

    $context = $this->post->fresh()->error_context;
    expect(data_get($context, ThreadProgress::KEY.'.0.id'))->toBe('urn:li:share:123')
        ->and(PublishCheckpoint::linkedInPostIsUnconfirmed($context))->toBeFalse()
        ->and(PublishCheckpoint::linkedInCommentIsUnconfirmed($context))->toBeTrue()
        ->and(linkedInPostRequests())->toHaveCount(1)
        ->and(linkedInCommentRequests())->toHaveCount(1);
})->with([
    'a server error' => [fn () => Http::response(['message' => 'Internal error'], 500), '500', '{"message":"Internal error"}'],
    'a request timeout' => [fn () => Http::response(null, 408), '408', ''],
    'no response' => [fn () => Http::failedConnection(), null, null],
]);

test('a linkedin comment is marked as sent before LinkedIn receives it and cleared once it answers', function () {
    $wasPending = false;
    $api = config('trypost.platforms.linkedin.api');
    Http::fake([
        "{$api}/rest/posts" => Http::response(null, 201, ['x-restli-id' => 'urn:li:share:123']),
        "{$api}/v2/socialActions/*" => function () use (&$wasPending) {
            $wasPending = PublishCheckpoint::linkedInCommentIsUnconfirmed($this->post->fresh()->error_context);

            return Http::response([], 201, ['x-restli-id' => '999']);
        },
    ]);
    $this->post->update(['meta' => ['thread_replies' => ['Link below']]]);

    $this->publisher->publish($this->post->fresh());

    expect($wasPending)->toBeTrue()
        ->and(PublishCheckpoint::linkedInCommentIsUnconfirmed($this->post->fresh()->error_context))->toBeFalse();
});

test('a linkedin comment refused after the post went live keeps its own message and can be sent again', function (int $status, string $message) {
    linkedInCommentFake([Http::response(['message' => 'Comment refused'], $status)]);
    $this->post->update(['meta' => ['thread_replies' => ['Link below']]]);

    expect(fn () => $this->publisher->publish($this->post->fresh()))->toThrow(LinkedInPublishException::class, $message);

    $context = $this->post->fresh()->error_context;
    expect(data_get($context, ThreadProgress::KEY.'.0.id'))->toBe('urn:li:share:123')
        ->and(PublishCheckpoint::linkedInCommentIsUnconfirmed($context))->toBeFalse();
})->with([
    'invalid request' => [400, 'Comment refused'],
    'not authorized' => [403, 'Not authorized to post to this account.'],
    'invalid content' => [422, 'Invalid post data. Please check your content.'],
]);

test('a linkedin comment whose request never reached LinkedIn is left for the queue to retry', function () {
    $connectException = new ConnectException('cURL error 7: Failed to connect', new PsrRequest('POST', config('trypost.platforms.linkedin.api')), handlerContext: ['errno' => CURLE_COULDNT_CONNECT]);
    linkedInCommentFake([fn () => throw new ConnectionException($connectException->getMessage(), 0, $connectException)]);
    $this->post->update(['meta' => ['thread_replies' => ['Link below']]]);

    expect(fn () => $this->publisher->publish($this->post->fresh()))->toThrow(PlatformUnavailableException::class);
    expect(PublishCheckpoint::linkedInCommentIsUnconfirmed($this->post->fresh()->error_context))->toBeFalse();
});

test('a linkedin token that expires on the comment is refreshed without creating the post again', function () {
    linkedInCommentFake([
        Http::response(['code' => 'EXPIRED_ACCESS_TOKEN'], 401),
        Http::response([], 201, ['x-restli-id' => '999']),
    ]);
    $this->post->update(['meta' => ['thread_replies' => ['Link below']]]);

    $result = $this->publisher->publish($this->post->fresh());

    expect($result['thread_reply_ids'])->toBe(['999'])
        ->and(linkedInPostRequests())->toHaveCount(1)
        ->and(linkedInCommentRequests())->toHaveCount(2)
        ->and(linkedInCommentRequests()->last()->header('Authorization'))->toBe(['Bearer refreshed-token']);
});

test('a linkedin comment refused after a token refresh surfaces the real error, not an expired token', function () {
    linkedInCommentFake([
        Http::response(['code' => 'EXPIRED_ACCESS_TOKEN'], 401),
        Http::response(['message' => 'Comment refused'], 403),
    ]);
    $this->post->update(['meta' => ['thread_replies' => ['Link below']]]);

    expect(fn () => $this->publisher->publish($this->post->fresh()))->toThrow(LinkedInPublishException::class, 'Not authorized to post to this account.');

    expect(linkedInPostRequests())->toHaveCount(1)
        ->and(linkedInCommentRequests())->toHaveCount(2);
});

test('a linkedin token that expires on the post is refreshed and the comment still posts', function () {
    Http::fake([
        config('trypost.platforms.linkedin.api').'/rest/posts' => Http::sequence()
            ->push(['code' => 'EXPIRED_ACCESS_TOKEN'], 401)
            ->push(null, 201, ['x-restli-id' => 'urn:li:share:123']),
        config('trypost.platforms.linkedin.api').'/v2/socialActions/*' => Http::response([], 201, ['x-restli-id' => '999']),
        config('trypost.platforms.linkedin.oauth_api').'/oauth/v2/accessToken' => Http::response([
            'access_token' => 'refreshed-token',
            'refresh_token' => 'new-refresh-token',
            'expires_in' => 5184000,
        ], 200),
    ]);
    $this->post->update(['meta' => ['thread_replies' => ['Link below']]]);

    $result = $this->publisher->publish($this->post->fresh());

    expect($result['thread_reply_ids'])->toBe(['999'])
        ->and(linkedInPostRequests())->toHaveCount(2)
        ->and(linkedInCommentRequests()->sole()->header('Authorization'))->toBe(['Bearer refreshed-token']);
});

test('a linkedin post not ready for its comment waits and retries the comment for up to five minutes', function () {
    linkedInCommentFake([Http::response(['message' => "Unable to obtain activity for urn: 'urn:li:share:123'", 'status' => 404], 404)]);
    $this->post->update(['meta' => ['thread_replies' => ['Link below']]]);

    try {
        $this->publisher->publish($this->post->fresh());
        $this->fail('The comment was not deferred.');
    } catch (PlatformUnavailableException $e) {
        expect($e->httpStatus)->toBe(404)
            ->and($e->retryDelaySeconds)->toBe(30)
            ->and($e->maxRetries)->toBe(10);
    }

    expect(data_get($this->post->fresh()->error_context, ThreadProgress::KEY.'.0.id'))->toBe('urn:li:share:123')
        ->and(PublishCheckpoint::linkedInCommentIsUnconfirmed($this->post->fresh()->error_context))->toBeFalse();
});

dataset('linkedin processed media', [
    'video' => ['video/mp4', 'clip.mp4', 'video'],
    'document' => ['application/pdf', 'deck.pdf', 'document'],
]);

/**
 * @return array<string, string>
 */
function linkedInMediaFile(string $mimeType, string $file): array
{
    return [
        'id' => 'media-1',
        'path' => "media/2026-01/{$file}",
        'url' => "https://example.com/media/2026-01/{$file}",
        'mime_type' => $mimeType,
        'original_filename' => $file,
    ];
}

/**
 * @param  array<string, string>  $media
 * @return array<string, array{key: string, urn: string}>
 */
function linkedInUploadCheckpoint(array $media, string $urn): array
{
    return [PublishCheckpoint::LINKEDIN_MEDIA => [
        'key' => PublishCheckpoint::uploadedMediaKey(data_get($media, 'id'), data_get($media, 'url')),
        'urn' => $urn,
    ]];
}

function fakeLinkedInMedia(Closure $status): void
{
    $uploadUrl = 'https://www.linkedin.com/dms/upload/1';

    Http::fake(function (Request $request) use ($status, $uploadUrl) {
        $url = $request->url();

        if (Str::contains($url, '/rest/videos?action=initializeUpload')) {
            return Http::response(['value' => [
                'video' => 'urn:li:video:1',
                'uploadToken' => '',
                'uploadInstructions' => [['uploadUrl' => $uploadUrl, 'firstByte' => 0, 'lastByte' => 9]],
            ]]);
        }

        if (Str::contains($url, '/rest/documents?action=initializeUpload')) {
            return Http::response(['value' => ['uploadUrl' => $uploadUrl, 'document' => 'urn:li:document:1']]);
        }

        if (Str::contains($url, ['/rest/videos/', '/rest/documents/'])) {
            return $status($request);
        }

        if (Str::endsWith($url, '/rest/posts')) {
            return Http::response(null, 201, ['x-restli-id' => 'urn:li:share:1']);
        }

        return Http::response('fake-bytes', 200, ['etag' => 'etag-1']);
    });
}

function linkedInUploads(): Collection
{
    return Http::recorded(fn (Request $request): bool => Str::contains($request->url(), 'initializeUpload'));
}

function linkedInStatusReads(): Collection
{
    return Http::recorded(fn (Request $request): bool => Str::contains($request->url(), ['/rest/videos/', '/rest/documents/']));
}
