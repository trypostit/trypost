<?php

declare(strict_types=1);

use App\Enums\Post\Status;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\YouTubePublishException;
use App\Exceptions\TokenExpiredException;
use App\Jobs\PublishPost;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Social\ContentSanitizer;
use App\Services\Social\YouTubePublisher;
use App\Support\YouTubeMetadata;
use Google\Client;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

function fakeYouTubeUpload(array $responses = []): YouTubePublisher
{
    Http::fake(array_replace([
        'https://example.com/video.mp4' => fn () => Http::response(str_repeat('x', 2048)),
        'https://youtube.googleapis.com/upload/youtube/v3/videos*' => Http::response('', 200, [
            'Location' => 'https://upload.example.test/session',
        ]),
        'https://upload.example.test/session' => Http::response(['id' => 'short-id']),
    ], $responses));

    $client = new Client;
    $client->setHttpClient(Http::buildClient());
    test()->instance(Client::class, $client);

    return new YouTubePublisher;
}

test('youtube description rejects stored invalid data before network work', function (mixed $description, string $key) {
    Http::fake();
    $this->socialAccount->update(['token_expires_at' => now()->subHour()]);
    $this->post->update(['meta' => ['description' => $description]]);
    expect(fn () => $this->publisher->publish($this->post->fresh()))
        ->toThrow(YouTubePublishException::class, __($key));
    Http::assertNothingSent();
})->with([
    'multibyte overflow' => [str_repeat('é', 2501), 'posts.form.youtube.description_max'],
    'ascii overflow' => [str_repeat('a', 5001), 'posts.form.youtube.description_max'],
    'emoji overflow' => [str_repeat('😀', 1251), 'posts.form.youtube.description_max'],
    'invalid metadata type' => [['invalid'], 'posts.form.youtube.description_invalid'],
]);

test('youtube description reaches the resumable upload request', function (?string $description, string $expected) {
    $this->post->update([
        'content' => 'Short title',
        'media' => [[
            'id' => 'video-1',
            'type' => 'video',
            'path' => 'medias/video.mp4',
            'url' => 'https://example.com/video.mp4',
            'mime_type' => 'video/mp4',
            'original_filename' => 'video.mp4',
        ]],
    ]);
    $this->post->update(['meta' => ['description' => $description]]);
    $tempFile = null;
    $publisher = fakeYouTubeUpload([
        'https://example.com/video.mp4' => function (Request $request, array $options) use (&$tempFile) {
            $tempFile = $options['sink'];

            return Http::response(str_repeat('x', 2048));
        },
    ]);

    $result = $publisher->publish($this->post->fresh());

    expect($result)->toBe([
        'id' => 'short-id',
        'url' => 'https://www.youtube.com/shorts/short-id',
    ]);
    expect(app(Client::class)->shouldDefer())->toBeFalse();
    $this->assertFileDoesNotExist($tempFile);

    Http::assertSent(function (Request $request) use ($expected): bool {
        if (! str_contains($request->url(), '/upload/youtube/v3/videos')) {
            return false;
        }

        $payload = json_decode($request->body(), true, flags: JSON_THROW_ON_ERROR);

        return $request->method() === 'POST'
            && $payload['snippet']['title'] === 'Short title'
            && $payload['snippet']['description'] === $expected
            && $payload['snippet']['categoryId'] === '22'
            && $payload['status']['privacyStatus'] === 'public'
            && $payload['status']['selfDeclaredMadeForKids'] === false;
    });
})->with([
    'custom multiline description' => ["Full text\nhttps://example.com", "Full text\nhttps://example.com"],
    'programming text' => ['if (a < b && c > d) {}', 'if (a < b && c > d) {}'],
    'literal markup' => ['<p>Text about HTML</p>', '<p>Text about HTML</p>'],
    'multibyte byte limit' => [str_repeat('é', 2500), str_repeat('é', 2500)],
    'emoji byte limit' => [str_repeat('😀', 1250), str_repeat('😀', 1250)],
    'surrounding whitespace' => ["  Full text\nhttps://example.com  ", "  Full text\nhttps://example.com  "],
    'null description' => [null, 'Short title'],
    'empty description' => ['', 'Short title'],
    'blank description' => [" \n ", 'Short title'],
    'non-breaking spaces' => ["\u{00A0}\u{00A0}", 'Short title'],
]);

test('youtube description builds independent upload metadata', function () {
    $media = [[
        'id' => 'video-1',
        'type' => 'video',
        'path' => 'medias/video.mp4',
        'url' => 'https://example.com/video.mp4',
        'mime_type' => 'video/mp4',
        'original_filename' => 'video.mp4',
    ]];
    $this->post->update([
        'content' => 'Short title',
        'media' => $media,
        'meta' => ['description' => 'First channel description'],
    ]);
    $secondAccount = SocialAccount::factory()->youtube()->create([
        'workspace_id' => $this->workspace->id,
        'token_expires_at' => now()->addDays(7),
    ]);
    $secondPost = Post::factory()->forAccount($secondAccount, ContentType::YouTubeShort)->create([
        'user_id' => $this->user->id,
        'content' => 'Short title',
        'media' => $media,
        'meta' => ['description' => 'Second channel description'],
    ]);
    $publisher = fakeYouTubeUpload();

    $publisher->publish($this->post->fresh());
    $publisher->publish($secondPost);

    foreach (['First channel description', 'Second channel description'] as $description) {
        Http::assertSent(function (Request $request) use ($description): bool {
            if (! str_contains($request->url(), '/upload/youtube/v3/videos')) {
                return false;
            }

            $payload = json_decode($request->body(), true, flags: JSON_THROW_ON_ERROR);

            return $payload['snippet']['title'] === 'Short title'
                && $payload['snippet']['description'] === $description;
        });
    }
});

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);

    $this->socialAccount = SocialAccount::factory()->youtube()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'UC_channel_123',
        'username' => 'mychannel',
        'token_expires_at' => now()->addDays(7),
        'meta' => [
            'channel_id' => 'UC_channel_123',
            'google_user_id' => 'google_user_123',
        ],
    ]);

    $this->post = Post::factory()->forAccount($this->socialAccount)->create([
        'user_id' => $this->user->id,
        'content' => 'Check out this YouTube Short!',
        'content_type' => ContentType::YouTubeShort,
    ]);
    $this->post->setRelation('socialAccount', $this->socialAccount);

    $this->publisher = new YouTubePublisher;
});

test('youtube publisher throws exception when no media', function () {
    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(Exception::class, 'YouTube Shorts requires a video to publish.');
});

test('youtube publisher cleans up unusable downloads without starting an upload', function (int $status, string $body, string $message) {
    $this->post->update([
        'media' => [[
            'id' => 'video-1',
            'path' => 'medias/video.mp4',
            'url' => 'https://example.com/video.mp4',
            'mime_type' => 'video/mp4',
            'original_filename' => 'video.mp4',
        ]],
    ]);
    $tempFile = null;
    $publisher = fakeYouTubeUpload([
        'https://example.com/video.mp4' => function (Request $request, array $options) use (&$tempFile, $status, $body) {
            $tempFile = $options['sink'];

            return Http::response($body, $status);
        },
    ]);

    expect(fn () => $publisher->publish($this->post->fresh()))
        ->toThrow(YouTubePublishException::class, $message);

    $this->assertFileDoesNotExist($tempFile);
    Http::assertSentCount(1);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/upload/youtube/v3/videos'));
})->with([
    'refused download' => [404, '', 'We could not fetch the media to send to YouTube Shorts. Please try again.'],
    'empty download' => [200, '', 'We could not fetch the media to send to YouTube Shorts. Please try again.'],
    'incomplete download' => [200, 'video', 'Downloaded video is too small or empty'],
]);

test('a dropped video download waits for the publish retry ladder', function () {
    Log::spy();
    $this->post->update(['media' => [[
        'id' => 'v', 'url' => 'https://example.com/video.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'v.mp4',
    ]]]);
    $publisher = fakeYouTubeUpload([
        'https://example.com/video.mp4' => Http::failedConnection('cURL error 18: transfer closed with 33104435 bytes remaining to read'),
    ]);

    expect(fn () => $publisher->publish($this->post->fresh()))
        ->toThrow(PlatformUnavailableException::class, 'Media download dropped');

    Http::assertSentCount(1);
    Log::shouldNotHaveReceived('error', ['YouTube upload failed', Mockery::any()]);
});

test('youtube publisher throws exception for non-video content', function () {
    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-image',
                'path' => 'media/2026-01/image.jpg',
                'url' => 'https://example.com/media/2026-01/image.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'image.jpg',
            ],
        ],
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(Exception::class, 'YouTube Shorts only supports video content.');
});

test('youtube publisher refreshes token when expired', function () {
    $this->socialAccount->update(['token_expires_at' => now()->subHour()]);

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

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'new-access-token',
            'refresh_token' => 'new-refresh-token',
            'expires_in' => 3600,
        ], 200),
        '*' => Http::response(['error' => ['message' => 'Test']], 400),
    ]);

    try {
        $this->publisher->publish($this->post);
    } catch (Exception $e) {
        // Expected to fail on upload, but token should be refreshed
    }

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'oauth2.googleapis.com/token');
    });

    $this->socialAccount->refresh();
    expect($this->socialAccount->access_token)->toBe('new-access-token');
});

test('youtube publisher throws exception when no refresh token available', function () {
    $this->socialAccount->update([
        'token_expires_at' => now()->subHour(),
        'refresh_token' => null,
    ]);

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

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(TokenExpiredException::class, 'No refresh token available for YouTube account');
});

test('youtube publisher reports Google upload errors', function (string $url, int $status, string $reason, string $exception, string $message) {
    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-video',
                'path' => 'media/2026-01/test-video.mp4',
                'url' => 'https://example.com/video.mp4',
                'mime_type' => 'video/mp4',
                'original_filename' => 'test-video.mp4',
            ],
        ],
    ]);

    $tempFile = null;
    $publisher = fakeYouTubeUpload([
        'https://example.com/video.mp4' => function (Request $request, array $options) use (&$tempFile) {
            $tempFile = $options['sink'];

            return Http::response(str_repeat('x', 2048));
        },
        $url => Http::response([
            'error' => [
                'code' => $status,
                'message' => 'Invalid request',
                'errors' => [['reason' => $reason, 'message' => 'Invalid request']],
            ],
        ], $status),
    ]);

    expect(fn () => $publisher->publish($this->post->fresh()))
        ->toThrow($exception, $message);
    expect(app(Client::class)->shouldDefer())->toBeFalse();
    $this->assertFileDoesNotExist($tempFile);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/upload/youtube/v3/videos'));
})->with([
    'invalid description at initialization' => [
        'https://youtube.googleapis.com/upload/youtube/v3/videos*', 400, 'invalidDescription', YouTubePublishException::class, 'Video description is invalid.',
    ],
    'expired token at initialization' => [
        'https://youtube.googleapis.com/upload/youtube/v3/videos*', 401, 'authError', TokenExpiredException::class, 'Invalid request',
    ],
    'invalid description during upload' => [
        'https://upload.example.test/session', 400, 'invalidDescription', YouTubePublishException::class, 'Video description is invalid.',
    ],
]);

test('youtube publisher throws exception with null content', function () {
    $this->post->update(['meta' => ['description' => 'A valid description is not a title']]);
    $this->post->update([
        'content' => null,
        'media' => [
            [
                'id' => 'test-media-video',
                'path' => 'media/2026-01/test-video.mp4',
                'url' => 'https://example.com/media/2026-01/test-video.mp4',
                'mime_type' => 'video/mp4',
                'original_filename' => 'test.mp4',
            ],
        ],
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(Exception::class, __('posts.form.youtube.title_required'));
});

test('youtube publisher derives the title from the first non-empty line like the composer', function (string $content, string $expected) {
    expect(YouTubeMetadata::title(null, $content))->toBe($expected);
})->with([
    'single line' => ['My awesome short video', 'My awesome short video'],
    'keeps every sentence of the line' => ["First sentence. Second part.\nSecond line", 'First sentence. Second part.'],
    'first non-empty line' => ["\n\n  Title line  \nMore content here", 'Title line'],
    'strips angle brackets' => ['Video <tips> & more', 'Video tips & more'],
    'cuts at 100 characters' => [str_repeat('A', 200), str_repeat('A', 100)],
]);

test('youtube publisher counts an accented title in characters, not bytes', function () {
    foreach (range(0, 11) as $pad) {
        $title = YouTubeMetadata::title(null, str_repeat('a', $pad).str_repeat('ação ', 30));

        expect(mb_check_encoding($title, 'UTF-8'))->toBeTrue()
            ->and(mb_strlen($title))->toBeLessThanOrEqual(100);
    }

    $accented = str_repeat('ção', 40);

    expect(strlen($accented))->toBeGreaterThan(100)
        ->and(YouTubeMetadata::title(null, $accented))->toBe(mb_substr($accented, 0, 100));
});

test('the published fallback title matches the title the composer fills in for the same caption', function () {
    $caption = '<p></p><p>First &amp; best</p><p>Second</p>';

    expect(YouTubeMetadata::title(null, app(ContentSanitizer::class)->sanitize($caption, Platform::YouTube)))
        ->toBe('First & best');
});

function youtubeVideoPost(mixed $test, array $meta): void
{
    $test->post->update([
        'content' => 'Short title. More text',
        'media' => [[
            'id' => 'video-1', 'type' => 'video', 'path' => 'medias/video.mp4',
            'url' => 'https://example.com/video.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'video.mp4',
        ]],
        'meta' => $meta,
    ]);
}

test('youtube metadata reaches videos.insert', function () {
    youtubeVideoPost($this, [
        'title' => 'My explicit title',
        'category_id' => '27',
        'privacy_status' => 'unlisted',
        'license' => 'creativeCommon',
        'notify_subscribers' => false,
        'embeddable' => false,
        'made_for_kids' => true,
        'is_ai_generated' => true,
    ]);
    $publisher = fakeYouTubeUpload();

    $publisher->publish($this->post->fresh());

    Http::assertSent(function (Request $request): bool {
        if (! str_contains($request->url(), '/upload/youtube/v3/videos')) {
            return false;
        }

        $payload = json_decode($request->body(), true, flags: JSON_THROW_ON_ERROR);

        return str_contains($request->url(), 'notifySubscribers=false')
            && $payload['snippet']['title'] === 'My explicit title'
            && $payload['snippet']['categoryId'] === '27'
            && $payload['status']['privacyStatus'] === 'unlisted'
            && $payload['status']['license'] === 'creativeCommon'
            && $payload['status']['embeddable'] === false
            && $payload['status']['selfDeclaredMadeForKids'] === true
            && $payload['status']['containsSyntheticMedia'] === true;
    });
});

test('the youtube upload sends separate keywords and the text language without changing the title or description', function (bool $scheduled) {
    youtubeVideoPost($this, [
        'title' => 'My Short',
        'description' => "Details\n#AI",
        'tags' => ['AI agents', 'MCP'],
        'default_language' => 'pt-BR',
    ]);
    fakeYouTubeUpload();

    if ($scheduled) {
        $this->post->update(['status' => Status::Scheduled, 'scheduled_at' => now()->subMinute()]);
        $this->artisan('posts:process-scheduled')->assertSuccessful();
    } else {
        PublishPost::dispatchSync($this->post);
    }

    expect($this->post->fresh()->status)->toBe(Status::Published);
    Http::assertSent(function (Request $request): bool {
        if (! str_contains($request->url(), '/upload/youtube/v3/videos')) {
            return false;
        }

        $snippet = json_decode($request->body(), true, flags: JSON_THROW_ON_ERROR)['snippet'];

        return $request->method() === 'POST'
            && $snippet['title'] === 'My Short'
            && $snippet['description'] === "Details\n#AI"
            && $snippet['tags'] === ['AI agents', 'MCP']
            && $snippet['defaultLanguage'] === 'pt-BR'
            && ! array_key_exists('defaultAudioLanguage', $snippet);
    });
})->with(['publish now' => false, 'scheduled' => true]);

test('a youtube post with omitted or cleared keywords publishes with the defaults', function (array $meta) {
    youtubeVideoPost($this, $meta);
    $publisher = fakeYouTubeUpload();

    $publisher->publish($this->post->fresh());

    Http::assertSent(function (Request $request): bool {
        if (! str_contains($request->url(), '/upload/youtube/v3/videos')) {
            return false;
        }

        $payload = json_decode($request->body(), true, flags: JSON_THROW_ON_ERROR);

        return ! str_contains($request->url(), 'notifySubscribers')
            && ! array_key_exists('tags', $payload['snippet'])
            && ! array_key_exists('defaultLanguage', $payload['snippet'])
            && $payload['snippet']['title'] === 'Short title. More text'
            && $payload['snippet']['categoryId'] === '22'
            && $payload['status']['privacyStatus'] === 'public'
            && $payload['status']['license'] === 'youtube'
            && $payload['status']['embeddable'] === true
            && $payload['status']['selfDeclaredMadeForKids'] === false
            && $payload['status']['containsSyntheticMedia'] === false;
    });
})->with(['omitted' => [[]], 'cleared' => [['tags' => [], 'default_language' => null]]]);

test('youtube rejects invalid stored keywords or language before token refresh or upload', function (array $meta, string $key) {
    youtubeVideoPost($this, $meta);
    $this->socialAccount->update(['token_expires_at' => now()->subHour()]);
    Http::fake();

    expect(fn () => $this->publisher->publish($this->post->fresh()))
        ->toThrow(YouTubePublishException::class, __($key));
    Http::assertNothingSent();
})->with([
    'not a list' => [['tags' => 'MCP'], 'posts.form.youtube.tags_invalid'],
    'single Latin-1 character' => [['tags' => ['é']], 'posts.form.youtube.tag_short'],
    'too long' => [['tags' => [str_repeat('a', 101)]], 'posts.form.youtube.tag_max'],
    'over budget' => [['tags' => array_fill(0, 5, str_repeat('a', 100))], 'posts.form.youtube.tags_max'],
    'unknown language' => [['default_language' => 'xx'], 'posts.form.youtube.language_invalid'],
]);

test('a stored invalid youtube title fails before any upload', function () {
    youtubeVideoPost($this, ['title' => 'a <b> title']);
    Http::fake();

    expect(fn () => $this->publisher->publish($this->post->fresh()))
        ->toThrow(YouTubePublishException::class, __('posts.form.youtube.title_invalid'));
    Http::assertNothingSent();
});

test('an explicit youtube title publishes a post without content', function () {
    youtubeVideoPost($this, ['title' => 'Only a title']);
    $this->post->update(['content' => null]);
    $publisher = fakeYouTubeUpload();

    $publisher->publish($this->post->fresh());

    Http::assertSent(function (Request $request): bool {
        if (! str_contains($request->url(), '/upload/youtube/v3/videos')) {
            return false;
        }

        $payload = json_decode($request->body(), true, flags: JSON_THROW_ON_ERROR);

        return $payload['snippet']['title'] === 'Only a title';
    });
});

test('a long youtube content becomes the description while the title stays short', function () {
    youtubeVideoPost($this, []);
    $this->post->update(['content' => str_repeat('word ', 400)]);
    $publisher = fakeYouTubeUpload();

    $publisher->publish($this->post->fresh());

    Http::assertSent(function (Request $request): bool {
        if (! str_contains($request->url(), '/upload/youtube/v3/videos')) {
            return false;
        }

        $payload = json_decode($request->body(), true, flags: JSON_THROW_ON_ERROR);

        return mb_strlen($payload['snippet']['title']) <= 100
            && $payload['snippet']['description'] === trim(str_repeat('word ', 400));
    });
});

test('a Google server error before the final chunk retries the upload', function (string $url, array $video) {
    Log::spy();
    $this->post->update(['media' => [$video]]);
    $publisher = fakeYouTubeUpload([
        'https://example.com/video.mp4' => fn () => Http::response(str_repeat('x', $video['size'])),
        $url => Http::response([
            'error' => ['code' => 503, 'message' => 'Backend Error', 'errors' => [['reason' => 'backendError', 'message' => 'Backend Error']]],
        ], 503),
    ]);

    expect(fn () => $publisher->publish($this->post->fresh()))
        ->toThrow(fn (PlatformUnavailableException $exception) => expect($exception->httpStatus)->toBe(503));

    Log::shouldNotHaveReceived('error', ['YouTube upload failed', Mockery::any()]);
})->with([
    'starting the upload session' => [
        'https://youtube.googleapis.com/upload/youtube/v3/videos*',
        ['id' => 'v', 'url' => 'https://example.com/video.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'v.mp4', 'size' => 2048],
    ],
    'a chunk before the last one' => [
        'https://upload.example.test/session',
        ['id' => 'v', 'url' => 'https://example.com/video.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'v.mp4', 'size' => 10 * 1024 * 1024 + 2048],
    ],
]);

test('a Google backendError below 500 retries the upload without an http status', function () {
    $publisher = fakeYouTubeUpload([
        'https://youtube.googleapis.com/upload/youtube/v3/videos*' => Http::response([
            'error' => ['code' => 400, 'message' => 'Backend Error', 'errors' => [['reason' => 'backendError', 'message' => 'Backend Error']]],
        ], 400),
    ]);
    $this->post->update(['media' => [[
        'id' => 'v', 'url' => 'https://example.com/video.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'v.mp4',
    ]]]);

    expect(fn () => $publisher->publish($this->post->fresh()))
        ->toThrow(fn (PlatformUnavailableException $exception) => expect($exception->httpStatus)->toBeNull());
});

test('a Google server error on the final chunk fails without retrying because the video may exist', function () {
    $this->post->update(['media' => [[
        'id' => 'v', 'url' => 'https://example.com/video.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'v.mp4',
    ]]]);
    $publisher = fakeYouTubeUpload([
        'https://upload.example.test/session' => Http::response([
            'error' => ['code' => 503, 'message' => 'Backend Error', 'errors' => [['reason' => 'backendError', 'message' => 'Backend Error']]],
        ], 503),
    ]);

    expect(fn () => $publisher->publish($this->post->fresh()))
        ->toThrow(function (YouTubePublishException $exception) {
            expect($exception->category)->toBe(ErrorCategory::ServerError)
                ->and($exception->userMessage)->toBe(__('posts.errors.youtube.upload_unconfirmed'))
                ->and($exception->platformErrorCode)->toBe('backendError');
        });
});
