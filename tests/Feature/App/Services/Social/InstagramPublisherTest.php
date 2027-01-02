<?php

declare(strict_types=1);

use App\Actions\Post\RetryFailedPost;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\RetryOutcome;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform;
use App\Exceptions\PlatformUnavailableException;
use App\Exceptions\Social\ContentLimitException;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\InstagramPublishException;
use App\Exceptions\TokenExpiredException;
use App\Jobs\PublishToSocialPlatform;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Media\MediaOptimizer;
use App\Services\Social\InstagramPublisher;
use App\Support\ChannelPermissions;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

function fakeJpegBytes(int $width = 1200, int $height = 800): string
{
    $manager = new ImageManager(Driver::class);
    $image = $manager->createImage($width, $height)->fill('888888');

    return (string) $image->encodeUsingMediaType('image/jpeg', quality: 80);
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);

    $this->socialAccount = SocialAccount::factory()->instagram()->create([
        'workspace_id' => $this->workspace->id,
        'platform_user_id' => 'ig_123456789',
        'username' => 'testuser',
        'token_expires_at' => now()->addDays(60),
    ]);

    $this->post = Post::factory()->forAccount($this->socialAccount)->create([
        'user_id' => $this->user->id,
        'content' => 'Hello from Instagram!',
        'content_type' => ContentType::InstagramFeed,
    ]);
    $this->post->setRelation('socialAccount', $this->socialAccount);

    $this->publisher = new InstagramPublisher;
});

test('instagram publisher throws exception without media', function () {
    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(Exception::class, 'Instagram requires at least one image or video');
});

test('instagram creates a first comment only after the published media id is known', function (Platform $platform, array $scopes, ContentType $type, array $files) {
    config(["trypost.platforms.{$platform->value}.scopes" => $scopes]);
    $this->socialAccount->update(['platform' => $platform, 'scopes' => $scopes]);
    $this->post->update([
        'platform' => $platform,
        'content_type' => $type,
        'meta' => ['thread_replies' => ['More details in the bio']],
        'media' => collect($files)->map(fn (string $file): array => [
            'id' => $file,
            'url' => "https://example.com/{$file}",
            'path' => "media/{$file}",
            'mime_type' => Str::endsWith($file, '.mp4') ? 'video/mp4' : 'image/jpeg',
            'original_filename' => $file,
        ])->all(),
    ]);

    $graph = $platform->graphApiUrl();
    $containers = Http::sequence();
    if (count($files) > 1) {
        $containers->push(['id' => 'child-one'])->push(['id' => 'child-two']);
    }
    $containers->push(['id' => 'container']);

    Http::fake([
        "{$graph}/ig_123456789/media" => $containers,
        "{$graph}/child-*" => Http::response(['status_code' => 'FINISHED']),
        "{$graph}/container?*" => Http::response(['status_code' => 'FINISHED']),
        "{$graph}/ig_123456789/media_publish" => Http::response(['id' => 'published-media']),
        "{$graph}/published-media/comments" => Http::response(['id' => 'first-comment']),
        "{$graph}/published-media?*" => Http::response(['permalink' => 'https://www.instagram.com/p/PUBLISHED/']),
    ]);

    expect($this->publisher->publish($this->post->fresh()))->toBe([
        'id' => 'published-media',
        'url' => 'https://www.instagram.com/p/PUBLISHED/',
        'thread_reply_ids' => ['first-comment'],
    ]);
    $writes = Http::recorded(fn (Request $request): bool => $request->method() === 'POST')->pluck('0')->values();
    expect($writes->slice(-2)->map(fn (Request $request): string => $request->url())->values()->all())->toBe([
        "{$graph}/ig_123456789/media_publish", "{$graph}/published-media/comments",
    ]);
    expect($writes->last()->data())->toMatchArray([
        'message' => 'More details in the bio',
        'access_token' => $this->socialAccount->access_token,
    ]);
})->with([
    'instagram login' => [Platform::Instagram, ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_comments']],
    'facebook login' => [Platform::InstagramFacebook, ['instagram_basic', 'pages_read_engagement', 'instagram_content_publish', 'instagram_manage_comments']],
])->with([
    'feed image' => [ContentType::InstagramFeed, ['photo.jpg']],
    'feed carousel' => [ContentType::InstagramFeed, ['one.jpg', 'two.jpg']],
    'feed video' => [ContentType::InstagramFeed, ['clip.mp4']],
    'reel' => [ContentType::InstagramReel, ['reel.mp4']],
]);

test('instagram receives the first comment as the plain text the composer previews', function () {
    $this->socialAccount->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_comments']]);
    $this->post->update([
        'meta' => ['thread_replies' => ['<p>Link in <strong>bio</strong> &amp; more</p><p>I <3 it</p>']],
        'media' => [['id' => 'photo', 'url' => 'https://example.com/photo.jpg', 'path' => 'media/photo.jpg', 'mime_type' => 'image/jpeg', 'original_filename' => 'photo.jpg']],
    ]);
    $graph = Platform::Instagram->graphApiUrl();
    Http::fake([
        "{$graph}/ig_123456789/media" => Http::response(['id' => 'container']),
        "{$graph}/container?*" => Http::response(['status_code' => 'FINISHED']),
        "{$graph}/ig_123456789/media_publish" => Http::response(['id' => 'published-media']),
        "{$graph}/published-media/comments" => Http::response(['id' => 'first-comment']),
        "{$graph}/published-media?*" => Http::response(['permalink' => 'https://www.instagram.com/p/PUBLISHED/']),
    ]);

    $this->publisher->publish($this->post->fresh());

    Http::assertSent(fn (Request $request): bool => Str::endsWith($request->url(), '/published-media/comments')
        && $request['message'] === "Link in bio & more\nI <3 it");
});

test('a known first comment rejection resumes from the confirmed instagram media without publishing it again', function () {
    $this->socialAccount->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_comments']]);
    $this->post->update([
        'meta' => ['thread_replies' => ['More details in the bio']],
        'error_context' => ['instagram_workflow' => [
            'stage' => 'final_container',
            'container_id' => 'container',
            PublishCheckpoint::PUBLISH_SENT => true,
            'media_id' => 'published-media',
        ]],
    ]);

    Http::fake([
        '*/published-media?*' => Http::response(['permalink' => 'https://www.instagram.com/p/PUBLISHED/']),
        '*/published-media/comments' => Http::sequence()
            ->push(['error' => ['code' => 100, 'message' => 'Comments are disabled']], 400)
            ->push(['id' => 'first-comment']),
    ]);

    expect(fn () => $this->publisher->publish($this->post->fresh()))
        ->toThrow(InstagramPublishException::class, 'Comments are disabled');
    expect(ThreadProgress::hasPublishedRoot($this->post->fresh()->error_context))->toBeTrue();
    expect($this->publisher->publish($this->post->fresh()))->toMatchArray(['id' => 'published-media', 'thread_reply_ids' => ['first-comment']]);
    Http::assertSentCount(3);
});

test('an instagram post live without its media id publishes without the first comment and warns', function () {
    Queue::fake();
    $this->socialAccount->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_comments']]);
    $this->post->forceFill([
        'status' => PostStatus::Publishing,
        'publish_status' => PublishStatus::Pending,
        'meta' => ['thread_replies' => ['More details in the bio']],
        'media' => [[
            'id' => 'first-comment-photo',
            'path' => 'media/photo.jpg',
            'url' => 'https://example.com/photo.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'photo.jpg',
            'meta' => ['width' => 1080, 'height' => 1080],
        ]],
        'error_context' => ['instagram_workflow' => ['stage' => 'final_container', 'container_id' => 'container']],
    ])->save();
    Http::fake(['*/container?*' => Http::response(['status_code' => 'PUBLISHED'])]);

    (new PublishToSocialPlatform($this->post))->handle();

    $published = $this->post->fresh();
    expect($published->status)->toBe(PostStatus::Published)
        ->and($published->publish_status)->toBe(PublishStatus::Published)
        ->and($published->platform_post_id)->toBe('container')
        ->and($published->thread_reply_ids)->toBeNull()
        ->and($published->error_message)->toBeNull()
        ->and(data_get($published->error_context, InstagramPublisher::COMMENT_SKIPPED))->toBeTrue();
    Http::assertSentCount(1);
    Http::assertNotSent(fn (Request $request): bool => Str::contains($request->url(), '/comments'));
});

test('instagram refuses a first comment that is blank after sanitizing before publishing the media', function (string $text) {
    $this->socialAccount->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_comments']]);
    $this->post->update(['meta' => ['thread_replies' => [$text]]]);

    expect(fn () => $this->publisher->publish($this->post->fresh()))
        ->toThrow(ContentLimitException::class, __('posts.form.thread.comment_empty'));
    Http::assertNothingSent();
})->with(['empty markup' => '<br>', 'encoded whitespace' => '&nbsp;']);

test('an unconfirmed instagram comment becomes an incomplete publication without automatic replay', function (string $outcome) {
    Queue::fake();
    $this->socialAccount->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_comments']]);
    $this->post->forceFill([
        'status' => PostStatus::Publishing,
        'publish_status' => PublishStatus::Pending,
        'meta' => ['thread_replies' => ['More details in the bio']],
        'error_context' => ['instagram_workflow' => [
            'stage' => 'final_container',
            'container_id' => 'container',
            PublishCheckpoint::PUBLISH_SENT => true,
            'media_id' => 'published-media',
        ]],
    ])->save();

    $comment = match ($outcome) {
        'connection' => Http::failedConnection(),
        'server error' => Http::response(['error' => ['code' => 2, 'message' => 'Unavailable']], 503),
        'graph error' => Http::response(['error' => ['code' => 2, 'message' => 'Unavailable']], 400),
        'gateway error' => Http::response('Upstream did not respond', 400),
        'missing id' => Http::response([]),
    };
    Http::fake([
        '*/published-media?*' => Http::response(['permalink' => 'https://www.instagram.com/p/PUBLISHED/']),
        '*/published-media/comments' => $comment,
    ]);

    (new PublishToSocialPlatform($this->post))->handle();

    $failed = $this->post->fresh();
    expect($failed)->status->toBe(PostStatus::Failed)
        ->and($failed->error_message)->toBe(__('posts.errors.thread_incomplete', [
            'published' => 1,
            'total' => 2,
            'error' => __('posts.errors.instagram.comment_unconfirmed'),
        ]))
        ->and(ThreadProgress::hasPublishedRoot($failed->error_context))->toBeTrue();
    Http::assertSentCount(2);
    Queue::assertNotPushed(PublishToSocialPlatform::class);
})->with(['connection', 'server error', 'graph error', 'gateway error', 'missing id']);

test('a successful media publish with no id resumes the existing instagram container', function () {
    $this->socialAccount->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_comments']]);
    $this->post->update([
        'meta' => ['thread_replies' => ['More details in the bio']],
        'error_context' => ['instagram_workflow' => ['stage' => 'final_container', 'container_id' => 'container']],
    ]);
    Http::fake([
        '*/container?*' => Http::response(['status_code' => 'FINISHED']),
        '*/media_publish' => Http::response([]),
    ]);

    expect(fn () => $this->publisher->publish($this->post->fresh()))->toThrow(function (PlatformUnavailableException $exception): void {
        expect(data_get($exception->context, 'instagram_workflow.container_id'))->toBe('container');
    });
    Http::assertSentCount(2);
});

test('a redelivered job does not repeat an instagram comment write interrupted before its response', function () {
    Queue::fake();
    $this->socialAccount->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_comments']]);
    $this->post->forceFill([
        'status' => PostStatus::Publishing,
        'publish_status' => PublishStatus::Publishing,
        'meta' => ['thread_replies' => ['More details in the bio']],
        'error_context' => [
            'thread_progress' => [['hash' => 'root', 'id' => 'published-media']],
            'instagram_workflow' => ['stage' => 'final_container', 'container_id' => 'container', 'media_id' => 'published-media'],
            'instagram_comment_pending' => true,
        ],
    ])->save();
    Http::fake(['*/published-media/comments' => Http::response(['id' => 'duplicate-comment'])]);

    (new PublishToSocialPlatform($this->post))->handle();

    expect($this->post->fresh()->status)->toBe(PostStatus::Failed)
        ->and($this->post->fresh()->error_message)->toContain(__('posts.errors.instagram.comment_unconfirmed'));
    Http::assertNothingSent();
});

test('manual retry refuses an unconfirmed instagram comment after an interrupted worker', function (string $recovery) {
    Queue::fake();
    $this->socialAccount->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_comments']]);
    $this->post->forceFill([
        'status' => PostStatus::Publishing,
        'publish_status' => PublishStatus::Publishing,
        'updated_at' => now()->subHours(2),
        'publication_updated_at' => now()->subHours(2),
        'meta' => ['thread_replies' => ['More details in the bio']],
        'error_context' => [
            ThreadProgress::KEY => [['hash' => 'root', 'id' => 'published-media']],
            PublishCheckpoint::INSTAGRAM_COMMENT_PENDING => true,
        ],
    ])->save();

    if ($recovery === 'worker failure') {
        (new PublishToSocialPlatform($this->post))->failed(new RuntimeException('Worker timed out'));
    } else {
        $this->artisan('social:recover-stuck-posts')->assertSuccessful();
    }

    $failed = $this->post->fresh();
    expect($failed->status)->toBe(PostStatus::Failed);
    expect(app(RetryFailedPost::class)->execute($failed->fresh()))->toBe(RetryOutcome::AwaitsNetworkCheck);

    expect($failed->fresh()->error_message)->toContain(__('posts.errors.instagram.comment_unconfirmed'))
        ->and($failed->fresh()->error_context)->toHaveKey(PublishCheckpoint::INSTAGRAM_COMMENT_PENDING, true);
    Queue::assertNotPushed(PublishToSocialPlatform::class);
    Http::assertNothingSent();
})->with(['worker failure', 'stale publication']);

test('a stuck instagram post whose comment was already checkpointed times out instead of asking to check the comment', function () {
    $this->post->forceFill([
        'status' => PostStatus::Publishing,
        'publish_status' => PublishStatus::Publishing,
        'updated_at' => now()->subHours(2),
        'publication_updated_at' => now()->subHours(2),
        'meta' => ['thread_replies' => ['More details in the bio']],
        'error_context' => [
            ThreadProgress::KEY => [['hash' => 'root', 'id' => 'published-media'], ['hash' => 'comment', 'id' => 'first-comment']],
            PublishCheckpoint::INSTAGRAM_COMMENT_PENDING => true,
        ],
    ])->save();

    $this->artisan('social:recover-stuck-posts')->assertSuccessful();

    expect($this->post->fresh()->error_message)->toBe(__('posts.errors.publishing_timed_out'));
});

test('manual retry refuses an unconfirmed instagram comment whose post was never checkpointed', function () {
    Queue::fake();
    $this->post->forceFill([
        'status' => PostStatus::Failed,
        'publish_status' => PublishStatus::Failed,
        'meta' => ['thread_replies' => ['More details in the bio']],
        'error_context' => [PublishCheckpoint::INSTAGRAM_COMMENT_PENDING => true],
    ])->save();

    expect(app(RetryFailedPost::class)->execute($this->post->fresh(), networkChecked: true))->toBe(RetryOutcome::CommentPendingWithoutPost);

    expect($this->post->fresh()->status)->toBe(PostStatus::Failed);
    Queue::assertNotPushed(PublishToSocialPlatform::class);
});

test('manual retry uses the instagram comment checkpoint to choose the confirmation and resume', function (bool $commentAlreadyPublished) {
    Queue::fake();
    $this->socialAccount->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_comments']]);
    $comment = 'More details in the bio';
    $progress = [['hash' => 'root', 'id' => 'published-media']];

    if ($commentAlreadyPublished) {
        $progress[] = ['hash' => ThreadProgress::hash($comment), 'id' => 'first-comment'];
    }

    $this->post->forceFill([
        'status' => PostStatus::Failed,
        'publish_status' => PublishStatus::Failed,
        'meta' => ['thread_replies' => [$comment]],
        'media' => [[
            'id' => 'first-comment-photo',
            'path' => 'media/photo.jpg',
            'url' => 'https://example.com/photo.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'photo.jpg',
            'meta' => ['width' => 1080, 'height' => 1080],
        ]],
        'error_context' => [
            ThreadProgress::KEY => $progress,
            PublishCheckpoint::INSTAGRAM_COMMENT_PENDING => true,
        ],
    ])->save();
    Http::fake(['*/published-media/comments' => Http::response(['id' => 'first-comment'])]);

    $retry = app(RetryFailedPost::class);

    expect(filled($retry->check($this->post)))->toBe(! $commentAlreadyPublished)
        ->and($retry->execute($this->post->fresh(), networkChecked: true))->toBe(RetryOutcome::Queued);
    Queue::pushed(PublishToSocialPlatform::class)->sole()->handle();

    $published = $this->post->fresh();
    expect($published->error_message)->toBeNull()
        ->and($published->status)->toBe(PostStatus::Published)
        ->and($published->platform_post_id)->toBe('published-media')
        ->and($published->thread_reply_ids)->toBe(['first-comment']);
    if ($commentAlreadyPublished) {
        Http::assertNothingSent();
    } else {
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && Str::endsWith($request->url(), '/published-media/comments'));
    }
})->with(['confirmed checkpoint' => true, 'unconfirmed checkpoint' => false]);

test('manual retry leaves a newer instagram checkpoint intact when the failure changes after it is loaded', function () {
    Queue::fake();
    $this->post->forceFill([
        'status' => PostStatus::Failed,
        'publish_status' => PublishStatus::Failed,
        'error_context' => ['category' => ErrorCategory::ContentPolicy->value],
    ])->save();
    $newContext = [
        'category' => ErrorCategory::Timeout->value,
        PublishCheckpoint::INSTAGRAM_WORKFLOW => ['stage' => 'final_container', 'container_id' => 'new-container'],
    ];
    Event::listen('eloquent.retrieved: '.Post::class, function (Post $loaded) use ($newContext): void {
        if ($loaded->is($this->post) && $loaded->error_context === ['category' => ErrorCategory::ContentPolicy->value]) {
            $this->post->writePublication(['error_context' => $newContext]);
        }
    });

    expect(app(RetryFailedPost::class)->execute($this->post->fresh()))->toBe(RetryOutcome::ChangedMeanwhile);

    $post = $this->post->fresh();
    expect($post->status)->toBe(PostStatus::Failed)
        ->and($post->error_context)->toEqual($newContext);
    Queue::assertNotPushed(PublishToSocialPlatform::class);
});

test('an instagram comment rate limit retries the comment without republishing the media', function (array $body, int $status) {
    Queue::fake();
    Sleep::fake();
    $this->freezeSecond();
    $this->socialAccount->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_comments']]);
    $this->post->forceFill([
        'status' => PostStatus::Publishing,
        'publish_status' => PublishStatus::Pending,
        'meta' => ['thread_replies' => ['More details in the bio']],
        'error_context' => ['instagram_workflow' => ['stage' => 'final_container', 'container_id' => 'container']],
        'media' => [[
            'id' => 'first-comment-photo',
            'path' => 'media/photo.jpg',
            'url' => 'https://example.com/photo.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'photo.jpg',
            'meta' => ['width' => 1080, 'height' => 1080],
        ]],
    ])->save();
    Http::fake([
        '*/container?*' => Http::response(['status_code' => 'FINISHED']),
        '*/media_publish' => Http::response(['id' => 'published-media']),
        '*/published-media?*' => Http::response(['permalink' => 'https://www.instagram.com/p/PUBLISHED/']),
        '*/published-media/comments' => Http::sequence()
            ->push($body, $status, ['Retry-After' => '7200'])
            ->push(['id' => 'first-comment']),
    ]);

    (new PublishToSocialPlatform($this->post))->handle();

    $retry = $this->post->fresh();
    expect($retry->publish_status)->toBe(PublishStatus::Retrying)
        ->and($retry->retry_at?->toIso8601String())->toBe(now()->addHours(2)->toIso8601String())
        ->and($retry->error_context)->not->toHaveKey(PublishCheckpoint::INSTAGRAM_COMMENT_PENDING);
    $this->artisan('posts:process-scheduled')->assertSuccessful();
    Queue::assertNotPushed(PublishToSocialPlatform::class);

    $this->travelTo($retry->retry_at);
    $this->artisan('posts:process-scheduled')->assertSuccessful();
    Queue::assertPushed(PublishToSocialPlatform::class, 1);
    Queue::pushed(PublishToSocialPlatform::class)->sole()->handle();

    $published = $this->post->fresh();
    expect($published->status)->toBe(PostStatus::Published)
        ->and($published->platform_post_id)->toBe('published-media')
        ->and($published->thread_reply_ids)->toBe(['first-comment']);
    $writes = Http::recorded(fn (Request $request): bool => $request->method() === 'POST')->pluck('0');
    expect($writes->filter(fn (Request $request): bool => Str::endsWith($request->url(), '/media_publish')))->toHaveCount(1)
        ->and($writes->filter(fn (Request $request): bool => Str::endsWith($request->url(), '/comments')))->toHaveCount(2);
})->with([
    'graph rate limit' => [['error' => ['code' => 4, 'message' => 'Too many calls']], 400],
    'http rate limit' => [[], 429],
]);

test('a first comment rejected for an expired instagram token uses the refreshed token without republishing media', function () {
    $this->socialAccount->update([
        'access_token' => 'expired-comment-token',
        'scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_comments'],
    ]);
    $this->post->forceFill([
        'status' => PostStatus::Publishing,
        'publish_status' => PublishStatus::Pending,
        'meta' => ['thread_replies' => ['More details in the bio']],
        'error_context' => ['instagram_workflow' => [
            'stage' => 'final_container',
            'container_id' => 'container',
            PublishCheckpoint::PUBLISH_SENT => true,
            'media_id' => 'published-media',
        ]],
    ])->save();

    Http::fake([
        '*/published-media?*' => Http::response(['permalink' => 'https://www.instagram.com/p/PUBLISHED/']),
        '*/published-media/comments' => Http::sequence()
            ->push(['error' => ['code' => 190, 'message' => 'Invalid OAuth access token']], 400)
            ->push(['id' => 'first-comment']),
        '*/me?*' => Http::sequence()
            ->push(['error' => ['code' => 190, 'message' => 'Invalid OAuth access token']], 400)
            ->push(['id' => 'ig_123456789', 'user_id' => 'ig_123456789']),
        '*/refresh_access_token?*' => Http::response(['access_token' => 'refreshed-comment-token', 'expires_in' => 5184000]),
    ]);

    (new PublishToSocialPlatform($this->post))->handle();

    $published = $this->post->fresh();
    $tokens = Http::recorded(fn (Request $request): bool => Str::endsWith($request->url(), '/published-media/comments'))
        ->pluck('0')->map(fn (Request $request): string => data_get($request->data(), 'access_token'))->values()->all();

    expect($published->status)->toBe(PostStatus::Published)
        ->and($published->platform_post_id)->toBe('published-media')
        ->and($published->thread_reply_ids)->toBe(['first-comment'])
        ->and($published->error_context)->toBeNull()
        ->and($tokens)->toBe(['expired-comment-token', 'refreshed-comment-token']);
    Http::assertNotSent(fn (Request $request): bool => Str::endsWith($request->url(), '/media_publish'));
});

test('instagram publisher can publish single image', function () {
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

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response([
            'id' => 'container-123',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response([
            'status_code' => 'FINISHED',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response([
            'id' => 'media-123456789',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/media-123456789*' => Http::response([
            'permalink' => 'https://www.instagram.com/p/ABC123/',
        ], 200),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result)->toHaveKey('id');
    expect($result)->toHaveKey('url');
    expect($result['id'])->toBe('media-123456789');
    expect($result['url'])->toBe('https://www.instagram.com/p/ABC123/');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/ig_123456789/media');
    });
});

test('instagram publisher can publish reel', function () {
    $this->post->update(['content_type' => ContentType::InstagramReel]);

    $this->post->update([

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

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response([
            'id' => 'container-123',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response([
            'status_code' => 'FINISHED',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response([
            'id' => 'reel-123456789',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/reel-123456789*' => Http::response([
            'permalink' => 'https://www.instagram.com/reel/ABC123/',
        ], 200),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('reel-123456789');
    expect($result['url'])->toBe('https://www.instagram.com/reel/ABC123/');

    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/ig_123456789/media')
            && (str_contains($request->body(), 'REELS') || str_contains($request->url(), 'media_publish'));
    });
});

test('instagram publisher sends no alt text on a reel, which takes none', function () {
    $this->post->update(['content_type' => ContentType::InstagramReel]);
    $this->post->update(['media' => [[
        'id' => 'test-media-video',
        'path' => 'media/2026-01/test-video.mp4',
        'url' => 'https://example.com/media/2026-01/test-video.mp4',
        'mime_type' => 'video/mp4',
        'original_filename' => 'test.mp4',
        'meta' => ['alt_text' => 'a cyclist crossing a bridge'],
    ]]]);

    $graph = config('trypost.platforms.instagram.graph_api');
    Http::fake([
        "{$graph}/ig_123456789/media" => Http::response(['id' => 'container-123'], 200),
        "{$graph}/container-123*" => Http::response(['status_code' => 'FINISHED'], 200),
        "{$graph}/ig_123456789/media_publish" => Http::response(['id' => 'reel-123456789'], 200),
        "{$graph}/reel-123456789*" => Http::response(['permalink' => 'https://www.instagram.com/reel/ABC123/'], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/ig_123456789/media')
        && data_get($request->data(), 'media_type') === 'REELS'
        && ! array_key_exists('alt_text', $request->data()));
});

test('instagram publisher fits an image story to 9:16 and posts the hosted copy', function () {
    Storage::fake();
    $this->post->update(['content_type' => ContentType::InstagramStory]);

    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-story',
                'path' => 'media/2026-01/story.jpg',
                'url' => 'https://example.com/media/2026-01/story.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'story.jpg',
            ],
        ],
    ]);

    // The fit itself is covered by MediaOptimizerTest; here we only assert the
    // story is built from the hosted, fitted copy (9:16 canvas).
    $mockOptimizer = Mockery::mock(MediaOptimizer::class);
    $mockOptimizer->shouldReceive('fitToCanvas')->once()->with(Mockery::type('string'), 1080, 1920)->andReturnUsing(function (string $tempFile) {
        $out = tempnam(sys_get_temp_dir(), 'ig_fit_');
        copy($tempFile, $out);

        return $out;
    });
    app()->instance(MediaOptimizer::class, $mockOptimizer);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response([
            'id' => 'story-container-123',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/story-container-123*' => Http::response([
            'status_code' => 'FINISHED',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response([
            'id' => 'story-123456789',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/story-123456789*' => Http::response([
            'permalink' => 'https://www.instagram.com/stories/testuser/123/',
        ], 200),
        '*' => Http::response(file_get_contents(base_path('tests/fixtures/1x1.png')), 200, ['Content-Type' => 'image/png']),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('story-123456789');

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/ig_123456789/media') || str_contains($request->url(), 'media_publish')) {
            return false;
        }
        $imageUrl = (string) data_get($request->data(), 'image_url', '');

        return str_contains($imageUrl, 'social-crops/') && ! str_contains($imageUrl, 'example.com');
    });
});

test('instagram publisher sends no collaborators on a story that still has them in its meta', function () {
    Storage::fake();
    $this->post->update([
        'content_type' => ContentType::InstagramStory,
        'meta' => ['collaborators' => ['alice', 'bob']],
        'media' => [[
            'id' => 'test-media-story',
            'path' => 'media/2026-01/story.jpg',
            'url' => 'https://example.com/media/2026-01/story.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'story.jpg',
        ]],
    ]);
    $optimizer = Mockery::mock(MediaOptimizer::class);
    $optimizer->shouldReceive('fitToCanvas')->andReturnUsing(function (string $tempFile): string {
        $out = tempnam(sys_get_temp_dir(), 'ig_fit_');
        copy($tempFile, $out);

        return $out;
    });
    app()->instance(MediaOptimizer::class, $optimizer);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'story-container-123'], 200),
        config('trypost.platforms.instagram.graph_api').'/story-container-123*' => Http::response(['status_code' => 'FINISHED'], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response(['id' => 'story-123456789'], 200),
        config('trypost.platforms.instagram.graph_api').'/story-123456789*' => Http::response(['permalink' => 'https://www.instagram.com/stories/testuser/123/'], 200),
        '*' => Http::response(file_get_contents(base_path('tests/fixtures/1x1.png')), 200, ['Content-Type' => 'image/png']),
    ]);

    expect($this->publisher->publish($this->post)['id'])->toBe('story-123456789');

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/ig_123456789/media'));
    Http::assertNotSent(fn (Request $request): bool => data_get($request->data(), 'collaborators') !== null);
});

test('a story carrying thread replies is refused before anything is sent, though a story sends no text', function () {
    Http::fake();
    $this->socialAccount->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_comments']]);
    $this->post->update([
        'content_type' => ContentType::InstagramStory,
        'meta' => ['thread_replies' => [['text' => 'First comment', 'media' => []]]],
        'media' => [[
            'id' => 'test-media-story',
            'path' => 'media/2026-01/story.jpg',
            'url' => 'https://example.com/media/2026-01/story.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'story.jpg',
        ]],
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(ContentLimitException::class, __('posts.form.thread.instagram_story'));

    Http::assertNothingSent();
});

test('instagram publisher fits a real off-ratio story image to a 1080x1920 jpeg', function () {
    Storage::fake();
    $this->post->update(['content_type' => ContentType::InstagramStory]);

    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-story',
                'path' => 'media/2026-01/story.jpg',
                'url' => 'https://example.com/media/2026-01/story.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'story.jpg',
            ],
        ],
    ]);

    Http::fake([
        'https://example.com/media/2026-01/story.jpg' => Http::response(fakeJpegBytes(1200, 800), 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'story-container-123'], 200),
        config('trypost.platforms.instagram.graph_api').'/story-container-123*' => Http::response(['status_code' => 'FINISHED'], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response(['id' => 'story-123456789'], 200),
        config('trypost.platforms.instagram.graph_api').'/story-123456789*' => Http::response(['permalink' => 'https://www.instagram.com/stories/testuser/123/'], 200),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('story-123456789');

    $hosted = collect(Storage::allFiles())->first(fn (string $path) => str_starts_with($path, 'social-crops/'));
    expect($hosted)->not->toBeNull();

    $tempFile = tempnam(sys_get_temp_dir(), 'verify_story_');
    file_put_contents($tempFile, Storage::get($hosted));
    $fitted = (new ImageManager(Driver::class))->decodePath($tempFile);
    expect($fitted->width())->toBe(1080)
        ->and($fitted->height())->toBe(1920);
    @unlink($tempFile);
});

test('instagram publisher throws a clean exception when the story image is not decodable', function () {
    Storage::fake();
    $this->post->update(['content_type' => ContentType::InstagramStory]);

    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-story',
                'path' => 'media/story.jpg',
                'url' => 'https://example.com/media/story.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'story.jpg',
            ],
        ],
    ]);

    Http::fake([
        'https://example.com/media/story.jpg' => Http::response('<html>error</html>', 200, ['Content-Type' => 'text/html']),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(InstagramPublishException::class, 'Failed to process image for story fitting');
});

test('instagram publisher surfaces a publish exception when the story container fails to create', function () {
    Storage::fake();
    $this->post->update(['content_type' => ContentType::InstagramStory]);

    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-story',
                'path' => 'media/story.jpg',
                'url' => 'https://example.com/media/story.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'story.jpg',
            ],
        ],
    ]);

    Http::fake([
        'https://example.com/media/story.jpg' => Http::response(fakeJpegBytes(1200, 800), 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['error' => ['message' => 'Invalid media', 'code' => 100]], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(InstagramPublishException::class);
});

test('instagram publisher does not leak the fitted temp file when hosting the story image fails', function () {
    $this->post->update(['content_type' => ContentType::InstagramStory]);

    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-story',
                'path' => 'media/story.jpg',
                'url' => 'https://example.com/media/story.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'story.jpg',
            ],
        ],
    ]);

    Http::fake([
        'https://example.com/media/story.jpg' => Http::response(fakeJpegBytes(1200, 800), 200),
    ]);

    $fittedPath = null;
    $mockOptimizer = Mockery::mock(MediaOptimizer::class);
    $mockOptimizer->shouldReceive('fitToCanvas')->once()->andReturnUsing(function (string $tempFile) use (&$fittedPath) {
        $fittedPath = tempnam(sys_get_temp_dir(), 'media_fit_');
        copy($tempFile, $fittedPath);

        return $fittedPath;
    });
    app()->instance(MediaOptimizer::class, $mockOptimizer);

    Storage::shouldReceive('put')->once()->andThrow(new RuntimeException('disk full'));

    expect(fn () => $this->publisher->publish($this->post))->toThrow(RuntimeException::class);

    expect($fittedPath)->not->toBeNull()
        ->and(file_exists($fittedPath))->toBeFalse();
});

test('instagram publisher can publish video story', function () {
    $this->post->update(['content_type' => ContentType::InstagramStory]);

    $this->post->update([

        'media' => [
            [
                'id' => 'test-media-video-story',
                'path' => 'media/2026-01/story.mp4',
                'url' => 'https://example.com/media/2026-01/story.mp4',
                'mime_type' => 'video/mp4',
                'original_filename' => 'story.mp4',
            ],
        ],

    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response([
            'id' => 'story-container-123',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/story-container-123*' => Http::response([
            'status_code' => 'FINISHED',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response([
            'id' => 'story-video-123456789',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/story-video-123456789*' => Http::response([
            'permalink' => 'https://www.instagram.com/stories/testuser/456/',
        ], 200),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('story-video-123456789');
});

test('instagram publisher can publish carousel', function () {
    $mediaItems = [];
    for ($i = 0; $i < 3; $i++) {
        $mediaItems[] = [
            'id' => "test-media-{$i}",
            'path' => "media/2026-01/test-image-{$i}.jpg",
            'url' => "https://example.com/media/2026-01/test-image-{$i}.jpg",
            'mime_type' => 'image/jpeg',
            'original_filename' => "test-{$i}.jpg",
        ];
    }
    $this->post->update([
        'media' => $mediaItems]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::sequence()
            ->push(['id' => 'child-1'], 200)
            ->push(['id' => 'child-2'], 200)
            ->push(['id' => 'child-3'], 200)
            ->push(['id' => 'carousel-container-123'], 200),
        config('trypost.platforms.instagram.graph_api').'/carousel-container-123*' => Http::response([
            'status_code' => 'FINISHED',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response([
            'id' => 'carousel-123456789',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/carousel-123456789*' => Http::response([
            'permalink' => 'https://www.instagram.com/p/CAROUSEL123/',
        ], 200),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('carousel-123456789');
    expect($result['url'])->toBe('https://www.instagram.com/p/CAROUSEL123/');
});

test('instagram publisher can publish carousel with videos', function () {
    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-image',
                'path' => 'media/2026-01/test-image.jpg',
                'url' => 'https://example.com/media/2026-01/test-image.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'test.jpg',
            ],
            [
                'id' => 'test-media-video',
                'path' => 'media/2026-01/test-video.mp4',
                'url' => 'https://example.com/media/2026-01/test-video.mp4',
                'mime_type' => 'video/mp4',
                'original_filename' => 'test.mp4',
            ],
        ],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::sequence()
            ->push(['id' => 'child-1'], 200)
            ->push(['id' => 'child-2'], 200)
            ->push(['id' => 'carousel-container-123'], 200),
        config('trypost.platforms.instagram.graph_api').'/child-2*' => Http::response([
            'status_code' => 'FINISHED',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/carousel-container-123*' => Http::response([
            'status_code' => 'FINISHED',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response([
            'id' => 'carousel-mix-123456789',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/carousel-mix-123456789*' => Http::response([
            'permalink' => 'https://www.instagram.com/p/CAROUSELMIX/',
        ], 200),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('carousel-mix-123456789');
});

test('instagram publisher resumes a processing carousel child without recreating child containers', function () {
    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-image',
                'path' => 'media/2026-01/test-image.jpg',
                'url' => 'https://example.com/media/2026-01/test-image.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'test.jpg',
            ],
            [
                'id' => 'test-media-video',
                'path' => 'media/2026-01/test-video.mp4',
                'url' => 'https://example.com/media/2026-01/test-video.mp4',
                'mime_type' => 'video/mp4',
                'original_filename' => 'test.mp4',
            ],
        ],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::sequence()
            ->push(['id' => 'child-1'], 200)
            ->push(['id' => 'child-2'], 200)
            ->push(['id' => 'carousel-container-123'], 200),
        config('trypost.platforms.instagram.graph_api').'/child-2*' => Http::sequence()
            ->push(['status_code' => 'IN_PROGRESS'], 200)
            ->push(['status_code' => 'FINISHED'], 200),
        config('trypost.platforms.instagram.graph_api').'/carousel-container-123*' => Http::response([
            'status_code' => 'FINISHED',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response([
            'id' => 'carousel-resumed-123456789',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/carousel-resumed-123456789*' => Http::response([
            'permalink' => 'https://www.instagram.com/p/CAROUSELRESUMED/',
        ], 200),
    ]);

    try {
        $this->publisher->publish($this->post);
        test()->fail('Expected the processing carousel child to be rescheduled.');
    } catch (PlatformUnavailableException $exception) {
        expect($exception->context)->toBe([
            'instagram_workflow' => [
                'stage' => 'carousel_children',
                'child_container_ids' => ['child-1', 'child-2'],
                'processing_child_container_ids' => ['child-2'],
            ],
            'instagram_status' => 'IN_PROGRESS',
        ])->and($exception->retryDelaySeconds)->toBe(60)
            ->and($exception->maxRetries)->toBe(120);

        $this->post->update(['error_context' => $exception->context]);
    }

    $result = $this->publisher->publish($this->post->fresh());

    expect($result['id'])->toBe('carousel-resumed-123456789')
        ->and(collect(Http::recorded())->filter(
            fn (array $pair) => $pair[0]->method() === 'POST' && str_ends_with($pair[0]->url(), '/ig_123456789/media')
        ))->toHaveCount(3);
});

test('instagram publisher throws exception on api error', function () {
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

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response([
            'error' => [
                'message' => 'Invalid parameter',
                'type' => 'GraphMethodException',
                'code' => 100,
            ],
        ], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(Exception::class);
});

test('instagram publisher throws token expired exception on oauth error', function () {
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

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response([
            'error' => [
                'message' => 'Error validating access token',
                'type' => 'OAuthException',
                'code' => 190,
            ],
        ], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(TokenExpiredException::class);
});

test('instagram publisher throws token expired exception on session expired subcode', function () {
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

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response([
            'error' => [
                'message' => 'Session has expired',
                'type' => 'OAuthException',
                'code' => 190,
                'error_subcode' => 463,
            ],
        ], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(TokenExpiredException::class);
});

test('instagram publisher throws exception for unsupported content type', function () {
    $this->post->update(['content_type' => ContentType::LinkedInPost]);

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

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(Exception::class, 'Unsupported Instagram content type');
});

test('instagram publisher throws exception when no container id returned', function () {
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

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response([
            'success' => true,
            // No id returned
        ], 200),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(Exception::class, 'No container ID returned');
});

test('instagram publisher handles media processing error', function () {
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

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response([
            'id' => 'container-123',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response([
            'status_code' => 'ERROR',
            'status' => 'Media download has failed. Please check the video URL.',
        ], 200),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (InstagramPublishException $exception): void {
            expect($exception->getMessage())->toBe(__('posts.errors.instagram.processing_failed'))
                ->and($exception->category)->toBe(ErrorCategory::Unknown)
                ->and($exception->rawResponse)->toContain('Media download has failed')
                ->and($exception->rawResponse)->toContain('ERROR');
        });

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'container-123')
        && str_contains((string) data_get($request->data(), 'fields', ''), 'status'));
});

test('instagram publisher explains a container error reported as an error subcode', function (string $status) {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    $graph = config('trypost.platforms.instagram.graph_api');

    Http::fake([
        "{$graph}/ig_123456789/media" => Http::response(['id' => 'container-123']),
        "{$graph}/container-123*" => Http::response(['status_code' => 'ERROR', 'status' => $status]),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (InstagramPublishException $exception): void {
            expect($exception->userMessage)->toBe('Unsupported video format. Please upload MP4 or MOV.')
                ->and($exception->category)->toBe(ErrorCategory::MediaFormat)
                ->and($exception->platformErrorCode)->toBe('2207026');
        });
})->with([
    'bare subcode' => '2207026',
    'padded subcode' => ' 2207026 ',
]);

test('instagram publisher maps only a bare subcode in a container status', function (string $status, ?string $code) {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    $graph = config('trypost.platforms.instagram.graph_api');

    Http::fake([
        "{$graph}/ig_123456789/media" => Http::response(['id' => 'container-123']),
        "{$graph}/container-123*" => Http::response(['status_code' => 'ERROR', 'status' => $status]),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (InstagramPublishException $exception) use ($status, $code): void {
            expect($exception->userMessage)->toBe(__('posts.errors.instagram.processing_failed'))
                ->and($exception->userMessage)->not->toContain($status)
                ->and($exception->category)->toBe(ErrorCategory::Unknown)
                ->and($exception->platformErrorCode)->toBe($code);
        });
})->with([
    'subcode in a sentence' => ['Error: Media upload has failed with error code 2207026', null],
    'scientific notation' => ['2.207026e6', null],
    'decimal notation' => ['2207026.0', null],
    'unmapped bare subcode' => ['2207999', '2207999'],
]);

test('instagram publisher says processing failed when the container gives no reason', function () {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    $graph = config('trypost.platforms.instagram.graph_api');

    Http::fake([
        "{$graph}/ig_123456789/media" => Http::response(['id' => 'container-123']),
        "{$graph}/container-123*" => Http::response(['status_code' => 'ERROR']),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(fn (InstagramPublishException $exception) => expect($exception->userMessage)
            ->toBe(__('posts.errors.instagram.processing_failed')));
});

test('instagram publisher resumes media processing without creating another container', function () {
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

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response([
            'id' => 'container-123',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::sequence()
            ->push(['status_code' => 'IN_PROGRESS'], 200)
            ->push(['status_code' => 'IN_PROGRESS'], 200)
            ->push(['status_code' => 'FINISHED'], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response([
            'id' => 'media-123456789',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/media-123456789*' => Http::response([
            'permalink' => 'https://www.instagram.com/p/ABC123/',
        ], 200),
    ]);

    try {
        $this->publisher->publish($this->post);
        test()->fail('Expected the in-progress container to be rescheduled.');
    } catch (PlatformUnavailableException $exception) {
        expect($exception->context)->toBe([
            'instagram_workflow' => [
                'stage' => 'final_container',
                'container_id' => 'container-123',
                PublishCheckpoint::PUBLISH_SENT => false,
            ],
            'instagram_status' => 'IN_PROGRESS',
        ])->and($exception->retryDelaySeconds)->toBe(60)
            ->and($exception->maxRetries)->toBe(120);

        $this->post->update(['error_context' => $exception->context]);
    }

    expect(fn () => $this->publisher->publish($this->post->fresh()))
        ->toThrow(PlatformUnavailableException::class);

    $result = $this->publisher->publish($this->post->fresh());

    expect($result['id'])->toBe('media-123456789');

    Http::assertSentCount(6);
    expect(collect(Http::recorded())->filter(
        fn (array $pair) => $pair[0]->method() === 'POST' && str_ends_with($pair[0]->url(), '/ig_123456789/media')
    ))->toHaveCount(1);
});

test('instagram publisher does not publish a container that never finishes processing', function () {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'container-123']),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response(['status_code' => 'IN_PROGRESS']),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (PlatformUnavailableException $exception): void {
            expect($exception->context)->toBe([
                'instagram_workflow' => [
                    'stage' => 'final_container',
                    'container_id' => 'container-123',
                    PublishCheckpoint::PUBLISH_SENT => false,
                ],
                'instagram_status' => 'IN_PROGRESS',
            ]);
        });

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/media_publish'));
});

test('instagram retries long interruptions without abandoning or duplicating the container', function (int $minutes, string $interruption, bool $recovers, array $retryingWorkflow) {
    Queue::fake();
    $this->freezeTime();
    $startedAt = now();
    $availableAt = $startedAt->copy()->addMinutes($minutes);
    $workflow = ['stage' => 'final_container', 'container_id' => 'container-123', PublishCheckpoint::PUBLISH_SENT => false];
    $this->post->update(['status' => PostStatus::Publishing]);
    $this->post->update(['error_context' => ['instagram_workflow' => $workflow]]);

    Http::fake(function (Request $request) use ($availableAt, $interruption, $recovers) {
        $unavailable = ! $recovers || now()->lt($availableAt);

        if (str_contains($request->url(), '/container-123')) {
            if ($unavailable && $interruption === 'connection') {
                throw new ConnectionException('Instagram is unreachable');
            }

            if ($unavailable && $interruption === 'status') {
                return Http::response(['error' => ['code' => 2, 'is_transient' => true]], 503);
            }

            return Http::response(['status_code' => $unavailable && $interruption === 'processing' ? 'IN_PROGRESS' : 'FINISHED']);
        }

        if (str_ends_with($request->url(), '/media_publish')) {
            if ($unavailable && $interruption === 'publish') {
                return Http::response(['error' => ['code' => 2, 'is_transient' => true]], 503);
            }

            return Http::response(['id' => 'media-123456789']);
        }

        if (str_contains($request->url(), '/media-123456789')) {
            return Http::response(['permalink' => 'https://www.instagram.com/p/ABC123/']);
        }

        throw new RuntimeException('Unexpected Instagram request: '.$request->url());
    });

    $job = new PublishToSocialPlatform($this->post);

    for ($minute = 0; $minute < $minutes; $minute++) {
        $job->withFakeQueueInteractions()->handle();

        expect($this->post->refresh()->publish_status)->toBe(PublishStatus::Retrying)
            ->and($this->post->error_context['instagram_workflow'])->toBe($retryingWorkflow)
            ->and($this->post->error_context['processing_retry_count'])->toBe($minute + 1);

        $job->assertReleased(delay: 60);

        $this->travel(1)->minute();

        if ($minute >= 59) {
            $this->artisan('social:recover-stuck-posts')->assertSuccessful();

            expect($this->post->refresh()->publish_status)->toBe(PublishStatus::Retrying)
                ->and($this->post->refresh()->status)->toBe(PostStatus::Publishing);
        }
    }

    expect(now()->equalTo($availableAt))->toBeTrue();
    $job->handle();

    expect($this->post->refresh()->publish_status)->toBe($recovers ? PublishStatus::Published : PublishStatus::Failed)
        ->and($this->post->refresh()->status)->toBe($recovers ? PostStatus::Published : PostStatus::Failed);
    Queue::assertNotPushed(PublishToSocialPlatform::class);
    Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/media'));
    expect(Http::recorded(fn (Request $request, $response) => str_ends_with($request->url(), '/media_publish')
        && $response->successful()))->toHaveCount($recovers ? 1 : 0);

    if (! $recovers) {
        expect($this->post->error_message)->toBe(__('posts.errors.platform_unavailable_exhausted'))
            ->and($this->post->error_context['instagram_workflow'])->toBe($retryingWorkflow);
    }
})->with([
    'processing for 30 minutes' => [30, 'processing', true, ['stage' => 'final_container', 'container_id' => 'container-123', PublishCheckpoint::PUBLISH_SENT => false]],
    'status unavailable for over an hour' => [61, 'status', true, ['stage' => 'final_container', 'container_id' => 'container-123', PublishCheckpoint::PUBLISH_SENT => false]],
    'connection unavailable for over an hour' => [61, 'connection', true, ['stage' => 'final_container', 'container_id' => 'container-123', PublishCheckpoint::PUBLISH_SENT => false]],
    'publish unavailable for over an hour' => [61, 'publish', true, ['stage' => 'final_container', 'container_id' => 'container-123', PublishCheckpoint::PUBLISH_SENT => true]],
    'ready on the last retry' => [120, 'processing', true, ['stage' => 'final_container', 'container_id' => 'container-123', PublishCheckpoint::PUBLISH_SENT => false]],
    'still processing after two hours' => [120, 'processing', false, ['stage' => 'final_container', 'container_id' => 'container-123', PublishCheckpoint::PUBLISH_SENT => false]],
]);

test('instagram publisher retries a transient Graph rate-limit on container status', function (int $code) {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'container-123']),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response([
            'error' => [
                'message' => 'Instagram Platform rate limit reached.',
                'code' => $code,
            ],
        ], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (PlatformUnavailableException $exception): void {
            expect($exception->httpStatus)->toBe(400)
                ->and($exception->context)->toBe([
                    'instagram_workflow' => [
                        'stage' => 'final_container',
                        'container_id' => 'container-123',
                        PublishCheckpoint::PUBLISH_SENT => false,
                    ],
                ]);
        });

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/media_publish'));
})->with([
    'app rate limit' => [4],
    'user rate limit' => [17],
    'instagram buc' => [80002],
]);

test('instagram publisher retries a transient Graph failure on media_publish', function () {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'container-123']),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response(['status_code' => 'FINISHED']),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response([
            'error' => [
                'message' => 'An unexpected error has occurred. Please retry your request later.',
                'type' => 'OAuthException',
                'is_transient' => true,
                'code' => 2,
            ],
        ], 500),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (PlatformUnavailableException $exception): void {
            expect($exception->httpStatus)->toBe(500)
                ->and($exception->context)->toBe([
                    'instagram_workflow' => [
                        'stage' => 'final_container',
                        'container_id' => 'container-123',
                        PublishCheckpoint::PUBLISH_SENT => true,
                    ],
                ]);
        });
});

test('instagram publisher fails at once on a documented rejection sent under a transient Graph code', function (string $edge, int $code, int $subcode, ErrorCategory $category) {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    $rejection = Http::response(['error' => ['message' => 'Rejected', 'code' => $code, 'error_subcode' => $subcode]], 400);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => $edge === 'media' ? $rejection : Http::response(['id' => 'container-123']),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response(['status_code' => 'FINISHED']),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => $rejection,
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (InstagramPublishException $exception) use ($subcode, $category): void {
            expect($exception->platformErrorCode)->toBe((string) $subcode)
                ->and($exception->category)->toBe($category);
        });
})->with([
    'activity restricted on media_publish' => ['media_publish', 4, 2207051, ErrorCategory::ContentPolicy],
    'thumbnail offset on the container' => ['media', 1, 2207057, ErrorCategory::MediaFormat],
]);

test('instagram publisher asks to reconnect when Graph cannot load the channel while publishing', function (string $edge) {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    $missing = Http::response(['error' => [
        'message' => 'Unsupported get request. Object with ID 17841453434555681 does not exist, cannot be loaded due to missing permissions, or does not support this operation.',
        'code' => 100,
        'error_subcode' => 33,
    ]], 400);
    $graph = config('trypost.platforms.instagram.graph_api');

    Http::fake([
        "{$graph}/ig_123456789/media" => $edge === 'media' ? $missing : Http::response(['id' => 'container-123']),
        "{$graph}/container-123*" => Http::response(['status_code' => 'FINISHED']),
        "{$graph}/ig_123456789/media_publish" => $missing,
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (InstagramPublishException $exception): void {
            expect($exception->userMessage)->toBe('Instagram could not access this channel. Reconnect it and try again.')
                ->and($exception->category)->toBe(ErrorCategory::Permission)
                ->and($exception->isNetworkRejection())->toBeTrue();
        });
})->with(['media', 'media_publish']);

test('instagram publisher keeps Graph\'s message when a container poll cannot load the container', function () {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    $graph = config('trypost.platforms.instagram.graph_api');

    Http::fake([
        "{$graph}/ig_123456789/media" => Http::response(['id' => 'container-123']),
        "{$graph}/container-123*" => Http::response(['error' => [
            'message' => 'Unsupported get request. Object with ID container-123 does not exist, cannot be loaded due to missing permissions, or does not support this operation.',
            'code' => 100,
            'error_subcode' => 33,
        ]], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (InstagramPublishException $exception): void {
            expect($exception->userMessage)->toBe('Unsupported get request. Object with ID container-123 does not exist, cannot be loaded due to missing permissions, or does not support this operation.')
                ->and($exception->category)->toBe(ErrorCategory::Unknown)
                ->and($exception->isNetworkRejection())->toBeFalse();
        });
});

test('instagram publisher keeps Graph\'s message when the first comment cannot load the published media', function () {
    $this->socialAccount->update(['scopes' => ['instagram_business_basic', 'instagram_business_content_publish', 'instagram_business_manage_comments']]);
    $this->post->update([
        'meta' => ['thread_replies' => ['More details in the bio']],
        'error_context' => ['instagram_workflow' => [
            'stage' => 'final_container',
            'container_id' => 'container',
            PublishCheckpoint::PUBLISH_SENT => true,
            'media_id' => 'published-media',
        ]],
    ]);

    Http::fake([
        '*/published-media?*' => Http::response(['permalink' => 'https://www.instagram.com/p/PUBLISHED/']),
        '*/published-media/comments' => Http::response(['error' => [
            'message' => 'Unsupported get request. Object with ID published-media does not exist, cannot be loaded due to missing permissions, or does not support this operation.',
            'code' => 100,
            'error_subcode' => 33,
        ]], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post->fresh()))
        ->toThrow(function (InstagramPublishException $exception): void {
            expect($exception->userMessage)->toBe('Unsupported get request. Object with ID published-media does not exist, cannot be loaded due to missing permissions, or does not support this operation.')
                ->and($exception->category)->toBe(ErrorCategory::Unknown)
                ->and($exception->isNetworkRejection())->toBeFalse();
        });
});

test('instagram publisher still retries a documented server subcode sent under a transient Graph code', function () {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['error' => ['message' => 'Server error', 'code' => 2, 'error_subcode' => 2207001]], 500),
    ]);

    expect(fn () => $this->publisher->publish($this->post))->toThrow(PlatformUnavailableException::class);
});

test('instagram publisher waits, marked not sent, for a container media_publish reports as not ready yet', function () {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    $graph = config('trypost.platforms.instagram.graph_api');

    Http::fake([
        "{$graph}/ig_123456789/media" => Http::response(['id' => 'container-123']),
        "{$graph}/container-123*" => Http::response(['status_code' => 'FINISHED']),
        "{$graph}/ig_123456789/media_publish" => Http::response([
            'error' => [
                'message' => 'Media ID is not available',
                'type' => 'OAuthException',
                'code' => 9007,
                'error_subcode' => 2207027,
                'error_user_msg' => 'The media is not ready for publishing, please wait for a moment',
            ],
        ], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (PlatformUnavailableException $exception): void {
            expect($exception->httpStatus)->toBe(400)
                ->and($exception->context)->toBe([
                    'instagram_workflow' => [
                        'stage' => 'final_container',
                        'container_id' => 'container-123',
                        PublishCheckpoint::PUBLISH_SENT => false,
                    ],
                ]);
        });

    expect(data_get($this->post->fresh()->error_context, 'instagram_workflow'))->toEqual([
        'stage' => 'final_container',
        'container_id' => 'container-123',
        PublishCheckpoint::PUBLISH_SENT => false,
    ]);
});

test('instagram publisher retries a dropped connection on media_publish', function () {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'container-123']),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response(['status_code' => 'FINISHED']),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (PlatformUnavailableException $exception): void {
            expect($exception->context)->toBe([
                'instagram_workflow' => [
                    'stage' => 'final_container',
                    'container_id' => 'container-123',
                    PublishCheckpoint::PUBLISH_SENT => true,
                ],
            ]);
        });
});

test('instagram publisher retries a dropped connection on container status', function () {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'container-123']),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (PlatformUnavailableException $exception): void {
            expect($exception->context)->toBe([
                'instagram_workflow' => [
                    'stage' => 'final_container',
                    'container_id' => 'container-123',
                    PublishCheckpoint::PUBLISH_SENT => false,
                ],
            ]);
        });

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/media_publish'));
});

test('instagram publisher retries a dropped connection on container create', function () {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (PlatformUnavailableException $exception): void {
            expect($exception->getMessage())->toContain('Instagram API unreachable')
                ->and($exception->context)->toBe([]);
        });
});

test('instagram publisher keeps a published media id when the permalink request drops', function () {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'container-123']),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response(['status_code' => 'FINISHED']),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response(['id' => 'media-123456789']),
        config('trypost.platforms.instagram.graph_api').'/media-123456789*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
    ]);

    expect($this->publisher->publish($this->post))->toBe([
        'id' => 'media-123456789',
        'url' => null,
    ]);

    expect($this->post->fresh()->error_context['instagram_workflow'] ?? null)->toEqual([
        'stage' => 'final_container',
        'container_id' => 'container-123',
        PublishCheckpoint::PUBLISH_SENT => true,
        'media_id' => 'media-123456789',
    ]);
});

test('instagram publisher does not publish again when a transient media_publish already landed', function () {
    $this->post->update([
        'error_context' => [
            'instagram_workflow' => [
                'stage' => 'final_container',
                'container_id' => 'container-123',
                PublishCheckpoint::PUBLISH_SENT => false,
            ],
        ],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response(['status_code' => 'PUBLISHED']),
    ]);

    expect($this->publisher->publish($this->post->fresh()))->toBe([
        'id' => 'container-123',
        'url' => null,
    ]);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/media_publish'));
});

test('instagram publisher fails a confirmed container status rejection', function () {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'container-123']),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response([
            'error' => [
                'message' => 'The requested resource does not exist',
                'type' => 'OAuthException',
                'code' => 100,
            ],
        ], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(InstagramPublishException::class);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/media_publish'));
});

test('instagram publisher rejects an invalid workflow instead of starting over', function (array $workflow) {
    $this->post->update([
        'error_context' => ['instagram_workflow' => $workflow],
    ]);

    Http::fake();

    expect(fn () => $this->publisher->publish($this->post->fresh()))
        ->toThrow(InstagramPublishException::class, 'Instagram publish state is invalid and cannot be resumed.');

    Http::assertNothingSent();
})->with([
    'unknown stage' => [['stage' => 'unknown', 'container_id' => 'container-123']],
    'final container without id' => [['stage' => 'final_container']],
    'carousel without children' => [['stage' => 'carousel_children', 'child_container_ids' => []]],
]);

test('instagram publisher fails a resumed container that reports ERROR and marks it not sent', function (array $mark) {
    $this->post->update([
        'error_context' => [
            'instagram_workflow' => [
                'stage' => 'final_container',
                'container_id' => 'container-123',
                ...$mark,
            ],
        ],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response([
            'status_code' => 'ERROR',
            'status' => 'Media download has failed. Please check the video URL.',
        ], 200),
    ]);

    expect(fn () => $this->publisher->publish($this->post->fresh()))
        ->toThrow(function (InstagramPublishException $exception): void {
            expect($exception->getMessage())->toBe(__('posts.errors.instagram.processing_failed'))
                ->and($exception->rawResponse)->toContain('Media download has failed');
        });

    expect(data_get($this->post->fresh()->error_context, 'instagram_workflow'))->toEqual([
        'stage' => 'final_container',
        'container_id' => 'container-123',
        PublishCheckpoint::PUBLISH_SENT => false,
    ]);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/media_publish'));
    Http::assertNotSent(fn ($request) => $request->method() === 'POST' && str_contains($request->url(), '/media'));
})->with([
    'never sent' => [[PublishCheckpoint::PUBLISH_SENT => false]],
    'publish sent' => [[PublishCheckpoint::PUBLISH_SENT => true]],
    'checkpointed before the publish mark' => [[]],
]);

test('instagram publisher fails an expired container instead of retrying it and marks it not sent', function (array $mark) {
    $this->post->update([
        'error_context' => [
            'instagram_workflow' => [
                'stage' => 'final_container',
                'container_id' => 'container-123',
                ...$mark,
            ],
        ],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response(['status_code' => 'EXPIRED'], 200),
    ]);

    expect(fn () => $this->publisher->publish($this->post->fresh()))
        ->toThrow(function (InstagramPublishException $exception): void {
            expect($exception->userMessage)->toBe('Media container expired. Please try again in a few minutes.')
                ->and($exception->category)->toBe(ErrorCategory::ServerError);
        });

    expect(data_get($this->post->fresh()->error_context, 'instagram_workflow'))->toEqual([
        'stage' => 'final_container',
        'container_id' => 'container-123',
        PublishCheckpoint::PUBLISH_SENT => false,
    ]);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/media_publish'));
    Http::assertNotSent(fn ($request) => $request->method() === 'POST' && str_contains($request->url(), '/media'));
})->with([
    'never sent' => [[PublishCheckpoint::PUBLISH_SENT => false]],
    'publish sent' => [[PublishCheckpoint::PUBLISH_SENT => true]],
    'checkpointed before the publish mark' => [[]],
]);

test('instagram publisher completes a published container without calling media_publish', function () {
    $this->post->update([
        'error_context' => [
            'instagram_workflow' => [
                'stage' => 'final_container',
                'container_id' => 'container-123',
                PublishCheckpoint::PUBLISH_SENT => false,
            ],
        ],
    ]);

    Http::fake(function (Request $request) {
        if ($request->method() === 'GET' && str_contains($request->url(), '/container-123')) {
            return Http::response(['status_code' => 'PUBLISHED'], 200);
        }

        if ($request->method() === 'GET' && str_contains($request->url(), '/ig_123456789/media')) {
            return Http::response([
                'data' => [[
                    'id' => 'other-account-post',
                    'permalink' => 'https://www.instagram.com/p/WRONG/',
                ]],
            ], 200);
        }

        return Http::response(['error' => ['message' => 'unexpected']], 500);
    });

    expect($this->publisher->publish($this->post->fresh()))->toBe([
        'id' => 'container-123',
        'url' => null,
    ]);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/ig_123456789/media'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/media_publish'));
    Http::assertNotSent(fn ($request) => $request->method() === 'POST');
});

test('instagram publisher does not bind another account post when a published story has no media id', function () {
    $this->post->update([
        'content_type' => ContentType::InstagramStory,
        'error_context' => [
            'instagram_workflow' => [
                'stage' => 'final_container',
                'container_id' => 'container-123',
                PublishCheckpoint::PUBLISH_SENT => false,
            ],
        ],
    ]);

    Http::fake(function (Request $request) {
        if ($request->method() === 'GET' && str_contains($request->url(), '/container-123')) {
            return Http::response(['status_code' => 'PUBLISHED'], 200);
        }

        if ($request->method() === 'GET' && str_contains($request->url(), '/ig_123456789/stories')) {
            return Http::response([
                'data' => [[
                    'id' => 'other-story',
                    'permalink' => 'https://www.instagram.com/stories/testuser/1/',
                ]],
            ], 200);
        }

        if ($request->method() === 'GET' && str_contains($request->url(), '/ig_123456789/media')) {
            return Http::response([
                'data' => [[
                    'id' => 'feed-must-not-be-used',
                    'permalink' => 'https://www.instagram.com/p/FEED/',
                ]],
            ], 200);
        }

        return Http::response(['error' => ['message' => 'unexpected']], 500);
    });

    expect($this->publisher->publish($this->post->fresh()))->toBe([
        'id' => 'container-123',
        'url' => null,
    ]);

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/ig_123456789/stories'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/ig_123456789/media'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/media_publish'));
});

test('instagram publisher does not bind another reel from /media when published without a media id', function () {
    $this->post->update([
        'content_type' => ContentType::InstagramReel,
        'error_context' => [
            'instagram_workflow' => [
                'stage' => 'final_container',
                'container_id' => 'container-123',
                PublishCheckpoint::PUBLISH_SENT => false,
            ],
        ],
    ]);

    Http::fake(function (Request $request) {
        if ($request->method() === 'GET' && str_contains($request->url(), '/container-123')) {
            return Http::response(['status_code' => 'PUBLISHED'], 200);
        }

        if ($request->method() === 'GET' && str_contains($request->url(), '/ig_123456789/media')) {
            return Http::response([
                'data' => [[
                    'id' => 'other-reel',
                    'permalink' => 'https://www.instagram.com/reel/WRONG/',
                ]],
            ], 200);
        }

        return Http::response(['error' => ['message' => 'unexpected']], 500);
    });

    expect($this->publisher->publish($this->post->fresh()))->toBe([
        'id' => 'container-123',
        'url' => null,
    ]);

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/ig_123456789/media'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/ig_123456789/stories'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/media_publish'));
});

test('instagram publisher keeps a published carousel parent id without listing /media', function () {
    $this->post->update([
        'error_context' => [
            'instagram_workflow' => [
                'stage' => 'carousel_children',
                'child_container_ids' => ['child-1', 'child-2'],
                'processing_child_container_ids' => ['child-2'],
            ],
        ],
    ]);

    Http::fake(function (Request $request) {
        if ($request->method() === 'GET' && str_contains($request->url(), '/child-2')) {
            return Http::response(['status_code' => 'FINISHED'], 200);
        }

        if ($request->method() === 'POST' && str_ends_with(explode('?', $request->url())[0], '/ig_123456789/media')) {
            return Http::response(['id' => 'carousel-parent-123'], 200);
        }

        if ($request->method() === 'GET' && str_contains($request->url(), '/carousel-parent-123')) {
            return Http::response(['status_code' => 'PUBLISHED'], 200);
        }

        if ($request->method() === 'GET' && str_contains($request->url(), '/ig_123456789/media')) {
            return Http::response([
                'data' => [[
                    'id' => 'other-carousel',
                    'permalink' => 'https://www.instagram.com/p/WRONG/',
                ]],
            ], 200);
        }

        return Http::response(['error' => ['message' => 'unexpected']], 500);
    });

    expect($this->publisher->publish($this->post->fresh()))->toBe([
        'id' => 'carousel-parent-123',
        'url' => null,
    ]);

    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_contains($request->url(), '/ig_123456789/media'));
    Http::assertNotSent(fn (Request $request) => $request->method() === 'GET' && str_contains($request->url(), '/ig_123456789/media'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/media_publish'));
});

test('instagram publisher resumes a checkpointed media id without listing recent media', function () {
    $this->post->update([
        'error_context' => [
            'instagram_workflow' => [
                'stage' => 'final_container',
                'container_id' => 'container-123',
                PublishCheckpoint::PUBLISH_SENT => true,
                'media_id' => 'media-persisted',
            ],
        ],
    ]);

    Http::fake(function (Request $request) {
        if ($request->method() === 'GET' && str_contains($request->url(), '/media-persisted')) {
            return Http::response([
                'permalink' => 'https://www.instagram.com/p/PERSISTED/',
            ], 200);
        }

        if ($request->method() === 'GET' && str_contains($request->url(), '/ig_123456789/media')) {
            return Http::response([
                'data' => [[
                    'id' => 'other-account-post',
                    'permalink' => 'https://www.instagram.com/p/WRONG/',
                ]],
            ], 200);
        }

        return Http::response(['error' => ['message' => 'unexpected']], 500);
    });

    expect($this->publisher->publish($this->post->fresh()))->toBe([
        'id' => 'media-persisted',
        'url' => 'https://www.instagram.com/p/PERSISTED/',
    ]);

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/container-123'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/ig_123456789/media'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/media_publish'));
});

test('instagram publisher checkpoints the media id before fetching the permalink', function () {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'container-123'], 200),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response(['status_code' => 'FINISHED'], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response(['id' => 'media-123456789'], 200),
        config('trypost.platforms.instagram.graph_api').'/media-123456789*' => Http::response(['error' => ['message' => 'temporarily unavailable']], 500),
    ]);

    expect($this->publisher->publish($this->post))->toBe([
        'id' => 'media-123456789',
        'url' => null,
    ]);

    expect($this->post->fresh()->error_context['instagram_workflow'] ?? null)->toEqual([
        'stage' => 'final_container',
        'container_id' => 'container-123',
        PublishCheckpoint::PUBLISH_SENT => true,
        'media_id' => 'media-123456789',
    ]);
});

test('instagram facebook publisher recovers a published container on graph.facebook.com', function () {
    $account = SocialAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'platform' => Platform::InstagramFacebook,
        'platform_user_id' => 'ig_fb_123',
        'access_token' => 'page_token_123',
        'token_expires_at' => null,
        'scopes' => ChannelPermissions::scopes(Platform::InstagramFacebook, GatedFeature::Publish),
    ]);
    $this->post->forceFill([
        'social_account_id' => $account->id,
        'platform' => Platform::InstagramFacebook,
        'error_context' => [
            'instagram_workflow' => [
                'stage' => 'final_container',
                'container_id' => 'container-123',
                PublishCheckpoint::PUBLISH_SENT => false,
            ],
        ],
    ])->save();
    $this->post->setRelation('socialAccount', $account);

    $graph = config('trypost.platforms.instagram-facebook.graph_api');

    Http::fake(function (Request $request) use ($graph) {
        expect($request->url())->toStartWith($graph)
            ->and($request->url())->not->toContain('graph.instagram.com');

        if ($request->method() === 'GET' && str_contains($request->url(), '/container-123')) {
            return Http::response(['status_code' => 'PUBLISHED'], 200);
        }

        if ($request->method() === 'GET' && str_contains($request->url(), '/ig_fb_123/media')) {
            return Http::response([
                'data' => [[
                    'id' => 'other-facebook-post',
                    'permalink' => 'https://www.instagram.com/p/WRONG/',
                ]],
            ], 200);
        }

        return Http::response(['error' => ['message' => 'unexpected']], 500);
    });

    expect($this->publisher->publish($this->post->fresh()))->toBe([
        'id' => 'container-123',
        'url' => null,
    ]);

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'graph.instagram.com'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/ig_fb_123/media'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/media_publish'));
});

test('instagram publisher retries a 5xx on container status without publishing', function () {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'container-123']),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response(['error' => ['message' => 'Service temporarily unavailable']], 503),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (PlatformUnavailableException $exception): void {
            expect($exception->httpStatus)->toBe(503)
                ->and($exception->context)->toBe([
                    'instagram_workflow' => [
                        'stage' => 'final_container',
                        'container_id' => 'container-123',
                        PublishCheckpoint::PUBLISH_SENT => false,
                    ],
                ]);
        });

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/media_publish'));
});

test('instagram publisher retries a 429 on container status without publishing', function () {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'container-123']),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response(['error' => ['message' => 'Application request limit reached', 'code' => 4]], 429),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (PlatformUnavailableException $exception): void {
            expect($exception->httpStatus)->toBe(429)
                ->and($exception->context)->toBe([
                    'instagram_workflow' => [
                        'stage' => 'final_container',
                        'container_id' => 'container-123',
                        PublishCheckpoint::PUBLISH_SENT => false,
                    ],
                ]);
        });

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/media_publish'));
});

test('instagram publisher gives the reason Instagram refused every carousel item', function (array $error, string $message, ErrorCategory $category) {
    $this->post->update([
        'media' => collect(range(0, 2))->map(fn (int $index): array => [
            'id' => "test-media-{$index}",
            'path' => "media/2026-01/test-image-{$index}.jpg",
            'url' => "https://example.com/media/2026-01/test-image-{$index}.jpg",
            'mime_type' => 'image/jpeg',
            'original_filename' => "test-{$index}.jpg",
        ])->all(),
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['error' => $error], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (InstagramPublishException $exception) use ($message, $category): void {
            expect($exception->userMessage)->toBe($message)
                ->and($exception->category)->toBe($category);
        });
    Http::assertSentCount(3);
})->with([
    'channel it can no longer load' => [['code' => 100, 'error_subcode' => 33, 'message' => 'Unsupported post request.'], 'Instagram could not access this channel. Reconnect it and try again.', ErrorCategory::Permission],
    'documented rejection' => [['code' => 36003, 'error_subcode' => 2207009, 'message' => 'Aspect ratio'], 'Aspect ratio not supported (must be between 4:5 and 1.91:1).', ErrorCategory::MediaFormat],
    'undocumented error' => [['message' => 'Upload failed'], 'Upload failed', ErrorCategory::Unknown],
]);

test('instagram publisher retries a carousel whose items all failed transiently', function () {
    $this->post->update([
        'media' => collect(range(0, 2))->map(fn (int $index): array => [
            'id' => "test-media-{$index}",
            'path' => "media/2026-01/test-image-{$index}.jpg",
            'url' => "https://example.com/media/2026-01/test-image-{$index}.jpg",
            'mime_type' => 'image/jpeg',
            'original_filename' => "test-{$index}.jpg",
        ])->all(),
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['error' => ['code' => 2, 'message' => 'Service unavailable']], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))->toThrow(PlatformUnavailableException::class);
});

test('instagram publisher fails a carousel whose items all came back without an id', function () {
    $this->post->update([
        'media' => collect(range(0, 2))->map(fn (int $index): array => [
            'id' => "test-media-{$index}",
            'path' => "media/2026-01/test-image-{$index}.jpg",
            'url' => "https://example.com/media/2026-01/test-image-{$index}.jpg",
            'mime_type' => 'image/jpeg',
            'original_filename' => "test-{$index}.jpg",
        ])->all(),
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response([]),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(InstagramPublishException::class, 'Failed to create any carousel items');
});

test('instagram publisher can publish single image with null content', function () {
    $this->post->update([
        'content' => null,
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

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response([
            'id' => 'container-123',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response([
            'status_code' => 'FINISHED',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response([
            'id' => 'media-null-content',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/media-null-content*' => Http::response([
            'permalink' => 'https://www.instagram.com/p/NULL123/',
        ], 200),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('media-null-content');
    expect($result['url'])->toBe('https://www.instagram.com/p/NULL123/');
});

test('instagram publisher can publish reel with null content', function () {
    $this->post->update(['content_type' => ContentType::InstagramReel]);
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

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response([
            'id' => 'container-123',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response([
            'status_code' => 'FINISHED',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response([
            'id' => 'reel-null-content',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/reel-null-content*' => Http::response([
            'permalink' => 'https://www.instagram.com/reel/NULL123/',
        ], 200),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('reel-null-content');
});

test('instagram publisher can publish carousel with null content', function () {
    $this->post->update([
        'content' => null,
        'media' => [
            [
                'id' => 'test-media-0',
                'path' => 'media/2026-01/test-image-0.jpg',
                'url' => 'https://example.com/media/2026-01/test-image-0.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'test-0.jpg',
            ],
            [
                'id' => 'test-media-1',
                'path' => 'media/2026-01/test-image-1.jpg',
                'url' => 'https://example.com/media/2026-01/test-image-1.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'test-1.jpg',
            ],
        ],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::sequence()
            ->push(['id' => 'child-1'], 200)
            ->push(['id' => 'child-2'], 200)
            ->push(['id' => 'carousel-container-123'], 200),
        config('trypost.platforms.instagram.graph_api').'/carousel-container-123*' => Http::response([
            'status_code' => 'FINISHED',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response([
            'id' => 'carousel-null-content',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/carousel-null-content*' => Http::response([
            'permalink' => 'https://www.instagram.com/p/CAROUSELNULL/',
        ], 200),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('carousel-null-content');
});

test('instagram publisher can publish single image with empty string content', function () {
    $this->post->update([
        'content' => '',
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

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response([
            'id' => 'container-123',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response([
            'status_code' => 'FINISHED',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response([
            'id' => 'media-empty-content',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/media-empty-content*' => Http::response([
            'permalink' => 'https://www.instagram.com/p/EMPTY123/',
        ], 200),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('media-empty-content');
});

test('instagram publisher routes feed video to reel', function () {
    // InstagramFeed content type with a single video should route to publishReel (REELS media_type)
    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-feed-video',
                'path' => 'media/2026-01/feed-video.mp4',
                'url' => 'https://example.com/media/2026-01/feed-video.mp4',
                'mime_type' => 'video/mp4',
                'original_filename' => 'feed-video.mp4',
            ],
        ],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response([
            'id' => 'reel-container-999',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/reel-container-999*' => Http::response([
            'status_code' => 'FINISHED',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response([
            'id' => 'feed-reel-123',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/feed-reel-123*' => Http::response([
            'permalink' => 'https://www.instagram.com/reel/FEEDVID/',
        ], 200),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('feed-reel-123');

    // Assert media_type=REELS was sent in the container creation request
    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/ig_123456789/media')
            && str_contains($request->body(), 'REELS');
    });
});

test('instagram publisher handles publish failure', function () {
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

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response([
            'id' => 'container-123',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response([
            'status_code' => 'FINISHED',
        ], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response([
            'error' => [
                'message' => 'Publish failed',
                'type' => 'GraphMethodException',
                'code' => 100,
            ],
        ], 400),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(Exception::class);
});

test('story image throws when the source image cannot be downloaded for fitting', function () {
    Storage::fake();

    $this->post->update(['content_type' => ContentType::InstagramStory]);
    $this->post->update([
        'media' => [
            ['id' => 'm1', 'path' => 'media/a.jpg', 'url' => 'https://example.com/media/a.jpg', 'mime_type' => 'image/jpeg', 'original_filename' => 'a.jpg'],
        ],
    ]);

    Http::fake([
        'https://example.com/media/a.jpg' => Http::response('', 404),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(InstagramPublishException::class, 'Failed to download image for story fitting');
});

test('a dropped story image download fails the story instead of rescheduling the publish', function () {
    Storage::fake();

    $this->post->update(['content_type' => ContentType::InstagramStory]);
    $this->post->update([
        'media' => [
            ['id' => 'm1', 'path' => 'media/a.jpg', 'url' => 'https://example.com/media/a.jpg', 'mime_type' => 'image/jpeg', 'original_filename' => 'a.jpg'],
        ],
    ]);

    Http::fake([
        'https://example.com/media/a.jpg' => Http::failedConnection('cURL error 18: transfer closed with 33104435 bytes remaining to read'),
    ]);

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(InstagramPublishException::class, 'Failed to download image for story fitting');

    Http::assertSentCount(1);
});

test('feed image publishes the original url and ignores a legacy aspect ratio', function (string $legacyRatio) {
    Storage::fake();

    $this->post->update(['meta' => ['aspect_ratio' => $legacyRatio]]);

    $this->post->update([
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
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'container-123'], 200),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response(['status_code' => 'FINISHED'], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response(['id' => 'media-1'], 200),
        config('trypost.platforms.instagram.graph_api').'/media-1*' => Http::response(['permalink' => 'https://www.instagram.com/p/X/'], 200),
    ]);

    $this->publisher->publish($this->post);

    expect(Storage::allFiles())->toBeEmpty();

    Http::assertSent(function ($request) {
        if (! str_ends_with($request->url(), '/ig_123456789/media')) {
            return false;
        }

        return ($request['image_url'] ?? '') === 'https://example.com/media/test.jpg';
    });
    Http::assertNotSent(fn ($request) => $request->url() === 'https://example.com/media/test.jpg');
})->with([
    'legacy 1:1' => ['1:1'],
    'legacy 4:5' => ['4:5'],
    'legacy 16:9' => ['16:9'],
    'legacy original' => ['original'],
]);

test('carousel images publish their original urls and ignore a legacy aspect ratio', function () {
    Storage::fake();

    $this->post->update(['meta' => ['aspect_ratio' => '1:1']]);
    $this->post->update([
        'media' => [
            ['id' => 'm1', 'path' => 'media/a.jpg', 'url' => 'https://example.com/media/a.jpg', 'mime_type' => 'image/jpeg', 'original_filename' => 'a.jpg'],
            ['id' => 'm2', 'path' => 'media/b.jpg', 'url' => 'https://example.com/media/b.jpg', 'mime_type' => 'image/jpeg', 'original_filename' => 'b.jpg'],
        ],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::sequence()
            ->push(['id' => 'child-1'], 200)
            ->push(['id' => 'child-2'], 200)
            ->push(['id' => 'carousel-container-123'], 200),
        config('trypost.platforms.instagram.graph_api').'/carousel-container-123*' => Http::response(['status_code' => 'FINISHED'], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response(['id' => 'carousel-1'], 200),
        config('trypost.platforms.instagram.graph_api').'/carousel-1*' => Http::response(['permalink' => 'https://www.instagram.com/p/C1/'], 200),
    ]);

    $this->publisher->publish($this->post);

    $childUrls = collect(Http::recorded())
        ->map(fn (array $pair) => $pair[0])
        ->filter(fn ($request) => str_ends_with($request->url(), '/ig_123456789/media') && ($request['is_carousel_item'] ?? null) === 'true')
        ->map(fn ($request) => $request['image_url'])
        ->values()
        ->all();

    expect($childUrls)->toBe(['https://example.com/media/a.jpg', 'https://example.com/media/b.jpg'])
        ->and(Storage::allFiles())->toBeEmpty();
    Http::assertNotSent(fn ($request) => str_starts_with($request->url(), 'https://example.com/'));

});

test('feed image without aspect_ratio meta uses original URL', function () {
    Storage::fake();

    $this->post->update([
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
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'container-123'], 200),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response(['status_code' => 'FINISHED'], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response(['id' => 'media-1'], 200),
        config('trypost.platforms.instagram.graph_api').'/media-1*' => Http::response(['permalink' => 'https://www.instagram.com/p/X/'], 200),
    ]);

    $this->publisher->publish($this->post);

    expect(Storage::allFiles())->toBeEmpty();

    Http::assertSent(function ($request) {
        if (! str_ends_with($request->url(), '/ig_123456789/media')) {
            return false;
        }

        return ($request['image_url'] ?? '') === 'https://example.com/media/test.jpg';
    });
});

test('instagram publisher sends capped alt text on single image container', function () {
    $longAlt = str_repeat('a', 1500);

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

    Http::fake([
        '*/ig_123456789/media' => Http::response(['id' => 'container-123'], 200),
        '*/container-123*' => Http::response(['status_code' => 'FINISHED'], 200),
        '*/ig_123456789/media_publish' => Http::response(['id' => 'media-alt-123'], 200),
        '*/media-alt-123*' => Http::response(['permalink' => 'https://www.instagram.com/p/ALT123/'], 200),
    ]);

    $this->publisher->publish($this->post);

    $expectedAlt = mb_substr($longAlt, 0, Platform::Instagram->altTextMaxLength());

    Http::assertSent(function ($request) use ($expectedAlt) {
        return str_ends_with($request->url(), '/ig_123456789/media')
            && data_get($request->data(), 'alt_text') === $expectedAlt
            && strlen($expectedAlt) === Platform::Instagram->altTextMaxLength();
    });
});

test('instagram publisher omits alt_text from single image container when no alt text is set', function () {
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

    Http::fake([
        '*/ig_123456789/media' => Http::response(['id' => 'container-123'], 200),
        '*/container-123*' => Http::response(['status_code' => 'FINISHED'], 200),
        '*/ig_123456789/media_publish' => Http::response(['id' => 'media-no-alt-123'], 200),
        '*/media-no-alt-123*' => Http::response(['permalink' => 'https://www.instagram.com/p/NOALT123/'], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(function ($request) {
        return str_ends_with($request->url(), '/ig_123456789/media')
            && ! array_key_exists('alt_text', $request->data());
    });
});

test('instagram publisher sends alt text on image carousel children but never on video children', function () {
    $imageAlt = str_repeat('x', 1500);

    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-image',
                'path' => 'media/2026-01/test-image.jpg',
                'url' => 'https://example.com/media/2026-01/test-image.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'test.jpg',
                'meta' => ['alt_text' => $imageAlt],
            ],
            [
                'id' => 'test-media-video',
                'path' => 'media/2026-01/test-video.mp4',
                'url' => 'https://example.com/media/2026-01/test-video.mp4',
                'mime_type' => 'video/mp4',
                'original_filename' => 'test.mp4',
                'meta' => ['alt_text' => 'video alt text must never be sent'],
            ],
        ],
    ]);

    Http::fake([
        '*/ig_123456789/media' => Http::sequence()
            ->push(['id' => 'child-1'], 200)
            ->push(['id' => 'child-2'], 200)
            ->push(['id' => 'carousel-container-123'], 200),
        '*/child-2*' => Http::response(['status_code' => 'FINISHED'], 200),
        '*/carousel-container-123*' => Http::response(['status_code' => 'FINISHED'], 200),
        '*/ig_123456789/media_publish' => Http::response(['id' => 'carousel-alt-123'], 200),
        '*/carousel-alt-123*' => Http::response(['permalink' => 'https://www.instagram.com/p/CAROUSELALT/'], 200),
    ]);

    $this->publisher->publish($this->post);

    $expectedAlt = mb_substr($imageAlt, 0, Platform::Instagram->altTextMaxLength());

    Http::assertSent(function ($request) use ($expectedAlt) {
        $data = $request->data();

        return str_ends_with($request->url(), '/ig_123456789/media')
            && data_get($data, 'image_url') !== null
            && data_get($data, 'alt_text') === $expectedAlt;
    });

    Http::assertSent(function ($request) {
        $data = $request->data();

        return str_ends_with($request->url(), '/ig_123456789/media')
            && data_get($data, 'video_url') !== null
            && ! array_key_exists('alt_text', $data);
    });
});

test('instagram publisher keeps links intact', function () {

    $this->post->update([
        'content' => 'New post: https://acme.com/blog',
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    Http::fake([
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media' => Http::response(['id' => 'container-123'], 200),
        config('trypost.platforms.instagram.graph_api').'/container-123*' => Http::response(['status_code' => 'FINISHED'], 200),
        config('trypost.platforms.instagram.graph_api').'/ig_123456789/media_publish' => Http::response(['id' => 'media-123456789'], 200),
        config('trypost.platforms.instagram.graph_api').'/media-123456789*' => Http::response([
            'permalink' => 'https://www.instagram.com/p/ABC123/',
        ], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/ig_123456789/media')
        && ! str_contains($request->url(), 'media_publish')
        && data_get($request->data(), 'caption') === 'New post: https://acme.com/blog');
});

test('instagram publisher sends user tags on a single image container', function () {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
            'meta' => ['user_tags' => [['username' => '@paulocastellano', 'x' => 0.25, 'y' => 0.75]]],
        ]],
    ]);

    Http::fake([
        '*/ig_123456789/media' => Http::response(['id' => 'container-123'], 200),
        '*/container-123*' => Http::response(['status_code' => 'FINISHED'], 200),
        '*/ig_123456789/media_publish' => Http::response(['id' => 'media-tags-123'], 200),
        '*/media-tags-123*' => Http::response(['permalink' => 'https://www.instagram.com/p/TAGS123/'], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/ig_123456789/media')
        && json_decode((string) data_get($request->data(), 'user_tags'), true) === [
            ['username' => 'paulocastellano', 'x' => 0.25, 'y' => 0.75],
        ]);
});

test('instagram publisher omits user tags when an image has none', function () {
    $this->post->update([
        'media' => [[
            'id' => 'test-media-id',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);

    Http::fake([
        '*/ig_123456789/media' => Http::response(['id' => 'container-123'], 200),
        '*/container-123*' => Http::response(['status_code' => 'FINISHED'], 200),
        '*/ig_123456789/media_publish' => Http::response(['id' => 'media-no-tags'], 200),
        '*/media-no-tags*' => Http::response(['permalink' => 'https://www.instagram.com/p/NOTAGS/'], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/ig_123456789/media')
        && ! array_key_exists('user_tags', $request->data()));
});

test('instagram publisher sends user tags on each tagged carousel image', function () {
    $this->post->update([
        'media' => [
            [
                'id' => 'tagged-image',
                'path' => 'media/2026-01/tagged.jpg',
                'url' => 'https://example.com/media/2026-01/tagged.jpg',
                'mime_type' => 'image/jpeg',
                'meta' => ['user_tags' => [['username' => 'trypost.it', 'x' => 0.5, 'y' => 0.5]]],
            ],
            [
                'id' => 'untagged-image',
                'path' => 'media/2026-01/untagged.jpg',
                'url' => 'https://example.com/media/2026-01/untagged.jpg',
                'mime_type' => 'image/jpeg',
            ],
        ],
    ]);

    Http::fake([
        '*/ig_123456789/media' => Http::sequence()
            ->push(['id' => 'child-1'], 200)
            ->push(['id' => 'child-2'], 200)
            ->push(['id' => 'carousel-container-123'], 200),
        '*/carousel-container-123*' => Http::response(['status_code' => 'FINISHED'], 200),
        '*/ig_123456789/media_publish' => Http::response(['id' => 'carousel-tags-123'], 200),
        '*/carousel-tags-123*' => Http::response(['permalink' => 'https://www.instagram.com/p/CAROUSELTAGS/'], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_contains((string) data_get($request->data(), 'image_url'), 'tagged.jpg')
        && ! str_contains((string) data_get($request->data(), 'image_url'), 'untagged.jpg')
        && json_decode((string) data_get($request->data(), 'user_tags'), true) === [
            ['username' => 'trypost.it', 'x' => 0.5, 'y' => 0.5],
        ]);
    Http::assertSent(fn ($request) => str_contains((string) data_get($request->data(), 'image_url'), 'untagged.jpg')
        && ! array_key_exists('user_tags', $request->data()));
});

test('instagram publisher mentions story tags by username only', function () {
    Storage::fake();
    $this->post->update(['content_type' => ContentType::InstagramStory]);
    $this->post->update([
        'media' => [[
            'id' => 'test-media-story',
            'path' => 'media/2026-01/story.jpg',
            'url' => 'https://example.com/media/2026-01/story.jpg',
            'mime_type' => 'image/jpeg',
            'meta' => ['user_tags' => [['username' => 'paulocastellano', 'x' => 0.1, 'y' => 0.9]]],
        ]],
    ]);

    $mockOptimizer = Mockery::mock(MediaOptimizer::class);
    $mockOptimizer->shouldReceive('fitToCanvas')->once()->andReturnUsing(function (string $tempFile) {
        $out = tempnam(sys_get_temp_dir(), 'ig_fit_');
        copy($tempFile, $out);

        return $out;
    });
    app()->instance(MediaOptimizer::class, $mockOptimizer);

    Http::fake([
        '*/ig_123456789/media' => Http::response(['id' => 'story-container-123'], 200),
        '*/story-container-123*' => Http::response(['status_code' => 'FINISHED'], 200),
        '*/ig_123456789/media_publish' => Http::response(['id' => 'story-tags-123'], 200),
        '*/story-tags-123*' => Http::response(['permalink' => 'https://www.instagram.com/stories/testuser/123/'], 200),
        '*' => Http::response(file_get_contents(base_path('tests/fixtures/1x1.png')), 200, ['Content-Type' => 'image/png']),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/ig_123456789/media')
        && json_decode((string) data_get($request->data(), 'user_tags'), true) === [['username' => 'paulocastellano']]);
});

test('instagram reel sends the chosen cover frame as thumb_offset in milliseconds', function (?int $coverOffsetMs) {
    $this->post->update(['content_type' => ContentType::InstagramReel]);
    $this->post->update([
        'media' => [[
            'id' => 'test-media-video',
            'path' => 'media/2026-01/test-video.mp4',
            'url' => 'https://example.com/media/2026-01/test-video.mp4',
            'mime_type' => 'video/mp4',
            'original_filename' => 'test.mp4',
            'meta' => array_filter(['duration' => 10, 'cover_offset_ms' => $coverOffsetMs], fn (mixed $value): bool => $value !== null),
        ]],
    ]);
    $graph = Platform::Instagram->graphApiUrl();

    Http::fake([
        "{$graph}/ig_123456789/media" => Http::response(['id' => 'container-123']),
        "{$graph}/container-123*" => Http::response(['status_code' => 'FINISHED']),
        "{$graph}/ig_123456789/media_publish" => Http::response(['id' => 'reel-123']),
        "{$graph}/reel-123*" => Http::response(['permalink' => 'https://www.instagram.com/reel/ABC/']),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(fn (Request $request): bool => $request->url() === "{$graph}/ig_123456789/media"
        && data_get($request->data(), 'media_type') === 'REELS'
        && data_get($request->data(), 'thumb_offset') === $coverOffsetMs);
})->with([
    'offset of 1.5 s' => [1500],
    'no offset' => [null],
]);

/**
 * @param  array<string, mixed>  $cover
 * @return array<string, mixed>
 */
function instagramVideoWithCover(array $cover): array
{
    return [
        'id' => 'test-media-video',
        'path' => 'media/2026-01/test-video.mp4',
        'url' => 'https://example.com/media/2026-01/test-video.mp4',
        'mime_type' => 'video/mp4',
        'original_filename' => 'test.mp4',
        'meta' => ['duration' => 10, 'cover_offset_ms' => 1500, 'cover' => [
            'id' => 'test-media-cover',
            'path' => 'media/2026-01/cover.jpg',
            'url' => 'https://example.com/media/2026-01/cover.jpg',
            'type' => 'image',
            'mime_type' => 'image/jpeg',
            'size' => 200000,
            ...$cover,
        ]],
    ];
}

function fakeInstagramReelPublish(): string
{
    $graph = Platform::Instagram->graphApiUrl();

    Http::fake([
        "{$graph}/ig_123456789/media" => Http::response(['id' => 'container-123']),
        "{$graph}/container-123*" => Http::response(['status_code' => 'FINISHED']),
        "{$graph}/ig_123456789/media_publish" => Http::response(['id' => 'reel-123']),
        "{$graph}/reel-123*" => Http::response(['permalink' => 'https://www.instagram.com/reel/ABC/']),
        '*' => Http::response(fakeJpegBytes(1080, 1920), 200, ['Content-Type' => 'image/jpeg']),
    ]);

    return "{$graph}/ig_123456789/media";
}

test('instagram reel sends an uploaded jpeg cover as cover_url instead of the frame', function () {
    $this->post->update(['content_type' => ContentType::InstagramReel, 'media' => [instagramVideoWithCover([])]]);
    $containerUrl = fakeInstagramReelPublish();

    $this->publisher->publish($this->post);

    Http::assertSent(fn (Request $request): bool => $request->url() === $containerUrl
        && data_get($request->data(), 'cover_url') === 'https://example.com/media/2026-01/cover.jpg'
        && data_get($request->data(), 'thumb_offset') === null);
});

test('instagram reel re-encodes a cover that is not a jpeg of up to 8 mb', function (array $cover) {
    Storage::fake();
    $this->post->update(['content_type' => ContentType::InstagramReel, 'media' => [instagramVideoWithCover($cover)]]);
    $containerUrl = fakeInstagramReelPublish();

    $this->publisher->publish($this->post);

    $hosted = collect(Storage::allFiles())->first(fn (string $path): bool => str_starts_with($path, InstagramPublisher::CROP_DIRECTORY.'/'));

    expect($hosted)->toEndWith('.jpg');
    Http::assertSent(fn (Request $request): bool => $request->url() === $containerUrl
        && data_get($request->data(), 'cover_url') === Storage::url($hosted));
})->with([
    'a png' => [['path' => 'media/2026-01/cover.png', 'url' => 'https://example.com/media/2026-01/cover.png', 'mime_type' => 'image/png']],
    'a jpeg over 8 mb' => [['size' => 9 * 1024 * 1024]],
]);

test('instagram reel publishes with the picked frame when the cover cannot be made a jpeg', function () {
    Storage::fake();
    $this->post->update(['content_type' => ContentType::InstagramReel, 'media' => [instagramVideoWithCover(['mime_type' => 'image/png', 'url' => 'https://example.com/media/2026-01/cover.png'])]]);
    $graph = Platform::Instagram->graphApiUrl();
    Http::fake([
        "{$graph}/ig_123456789/media" => Http::response(['id' => 'container-123']),
        "{$graph}/container-123*" => Http::response(['status_code' => 'FINISHED']),
        "{$graph}/ig_123456789/media_publish" => Http::response(['id' => 'reel-123']),
        "{$graph}/reel-123*" => Http::response(['permalink' => 'https://www.instagram.com/reel/ABC/']),
        '*' => Http::response('not an image', 200, ['Content-Type' => 'image/png']),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('reel-123');
    Http::assertSent(fn (Request $request): bool => $request->url() === "{$graph}/ig_123456789/media"
        && data_get($request->data(), 'cover_url') === null
        && data_get($request->data(), 'thumb_offset') === 1500);
});

test('instagram reel publishes with the picked frame when the cover host cannot be reached', function () {
    Storage::fake();
    $coverUrl = 'https://example.com/media/2026-01/cover.png';
    $this->post->update(['content_type' => ContentType::InstagramReel, 'media' => [instagramVideoWithCover(['mime_type' => 'image/png', 'url' => $coverUrl])]]);
    $graph = Platform::Instagram->graphApiUrl();
    Http::fake([
        $coverUrl => Http::failedConnection(),
        "{$graph}/ig_123456789/media" => Http::response(['id' => 'container-123']),
        "{$graph}/container-123*" => Http::response(['status_code' => 'FINISHED']),
        "{$graph}/ig_123456789/media_publish" => Http::response(['id' => 'reel-123']),
        "{$graph}/reel-123*" => Http::response(['permalink' => 'https://www.instagram.com/reel/ABC/']),
    ]);

    $result = $this->publisher->publish($this->post);

    expect($result['id'])->toBe('reel-123');
    Http::assertSent(fn (Request $request): bool => $request->url() === "{$graph}/ig_123456789/media"
        && data_get($request->data(), 'cover_url') === null
        && data_get($request->data(), 'thumb_offset') === 1500);
});

test('instagram reel sends a frame cover as its time, not as its screenshot', function () {
    $this->post->update(['content_type' => ContentType::InstagramReel, 'media' => [instagramVideoWithCover([])]]);
    $media = $this->post->media;
    $media[0]['meta']['cover_source'] = 'frame';
    $this->post->update(['media' => $media]);
    $containerUrl = fakeInstagramReelPublish();

    $this->publisher->publish($this->post);

    Http::assertSent(fn (Request $request): bool => $request->url() === $containerUrl
        && data_get($request->data(), 'cover_url') === null
        && data_get($request->data(), 'thumb_offset') === 1500);
});

test('a feed video keeps its cover frame, since only a reel takes a cover image', function () {
    $this->post->update(['content_type' => ContentType::InstagramFeed, 'media' => [instagramVideoWithCover([])]]);
    $containerUrl = fakeInstagramReelPublish();

    $this->publisher->publish($this->post);

    Http::assertSent(fn (Request $request): bool => $request->url() === $containerUrl
        && data_get($request->data(), 'cover_url') === null
        && data_get($request->data(), 'thumb_offset') === 1500);
});

test('instagram carousel video child sends its cover frame as thumb_offset', function () {
    $this->post->update([
        'media' => [
            [
                'id' => 'test-media-image',
                'path' => 'media/2026-01/test-image.jpg',
                'url' => 'https://example.com/media/2026-01/test-image.jpg',
                'mime_type' => 'image/jpeg',
                'original_filename' => 'test.jpg',
            ],
            [
                'id' => 'test-media-video',
                'path' => 'media/2026-01/test-video.mp4',
                'url' => 'https://example.com/media/2026-01/test-video.mp4',
                'mime_type' => 'video/mp4',
                'original_filename' => 'test.mp4',
                'meta' => ['duration' => 10, 'cover_offset_ms' => 2500],
            ],
        ],
    ]);
    $graph = Platform::Instagram->graphApiUrl();

    Http::fake([
        "{$graph}/ig_123456789/media" => Http::sequence()
            ->push(['id' => 'child-1'])
            ->push(['id' => 'child-2'])
            ->push(['id' => 'carousel-123']),
        "{$graph}/child-2*" => Http::response(['status_code' => 'FINISHED']),
        "{$graph}/carousel-123*" => Http::response(['status_code' => 'FINISHED']),
        "{$graph}/ig_123456789/media_publish" => Http::response(['id' => 'carousel-published']),
        "{$graph}/carousel-published*" => Http::response(['permalink' => 'https://www.instagram.com/p/CAR/']),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'media_type') === 'VIDEO'
        && data_get($request->data(), 'thumb_offset') === 2500);
    Http::assertNotSent(fn (Request $request): bool => data_get($request->data(), 'image_url') !== null
        && data_get($request->data(), 'thumb_offset') !== null);
});

function fakeInstagramReelFlow(): void
{
    $base = config('trypost.platforms.instagram.graph_api');
    Http::fake([
        "{$base}/ig_123456789/media" => Http::response(['id' => 'container-1']),
        "{$base}/container-1*" => Http::response(['status_code' => 'FINISHED']),
        "{$base}/ig_123456789/media_publish" => Http::response(['id' => 'media-1']),
        "{$base}/media-1*" => Http::response(['permalink' => 'https://www.instagram.com/reel/X/']),
    ]);
}

function instagramVideo(): array
{
    return [[
        'id' => 'video-1', 'type' => 'video', 'path' => 'media/v.mp4',
        'url' => 'https://example.com/v.mp4', 'mime_type' => 'video/mp4', 'original_filename' => 'v.mp4',
    ]];
}

test('instagram reel options reach the container', function () {
    $this->post->update(['media' => instagramVideo()]);
    $this->post->update([
        'content_type' => ContentType::InstagramReel,
        'meta' => [
            'is_ai_generated' => true,
            'share_to_feed' => false,
        ],
    ]);
    fakeInstagramReelFlow();

    $this->publisher->publish($this->post->fresh());

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/ig_123456789/media')
        && data_get($request->data(), 'media_type') === 'REELS'
        && data_get($request->data(), 'is_ai_generated') === 'true'
        && data_get($request->data(), 'share_to_feed') === 'false');
});

test('an instagram reel without options publishes exactly as before', function () {
    $this->post->update(['media' => instagramVideo()]);
    $this->post->update(['content_type' => ContentType::InstagramReel, 'meta' => []]);
    fakeInstagramReelFlow();

    $this->publisher->publish($this->post->fresh());

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/ig_123456789/media')
        && data_get($request->data(), 'share_to_feed') === 'true'
        && ! array_key_exists('is_ai_generated', $request->data()));
});

test('a story sends the ai label and ignores a leftover reel option', function () {
    $this->post->update(['media' => instagramVideo()]);
    $this->post->update([
        'content_type' => ContentType::InstagramStory,
        'meta' => ['share_to_feed' => false, 'is_ai_generated' => true],
    ]);
    fakeInstagramReelFlow();

    $this->publisher->publish($this->post->fresh());

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/ig_123456789/media')
        && data_get($request->data(), 'media_type') === 'STORIES'
        && data_get($request->data(), 'is_ai_generated') === 'true'
        && ! array_key_exists('share_to_feed', $request->data()));
});

test('a story without the ai label sends none', function () {
    $this->post->update(['media' => instagramVideo()]);
    $this->post->update(['content_type' => ContentType::InstagramStory, 'meta' => []]);
    fakeInstagramReelFlow();

    $this->publisher->publish($this->post->fresh());

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/ig_123456789/media')
        && data_get($request->data(), 'media_type') === 'STORIES'
        && ! array_key_exists('is_ai_generated', $request->data()));
});

test('a carousel sends the ai label on the parent only', function () {
    $this->post->update(['media' => [
        ['id' => 'a', 'type' => 'image', 'path' => 'media/a.jpg', 'url' => 'https://example.com/a.jpg', 'mime_type' => 'image/jpeg'],
        ['id' => 'b', 'type' => 'image', 'path' => 'media/b.jpg', 'url' => 'https://example.com/b.jpg', 'mime_type' => 'image/jpeg'],
    ]]);
    $this->post->update(['meta' => ['is_ai_generated' => true]]);
    $base = config('trypost.platforms.instagram.graph_api');
    Http::fake([
        'https://example.com/*' => Http::response(fakeJpegBytes()),
        "{$base}/ig_123456789/media" => Http::sequence()->push(['id' => 'child-1'])->push(['id' => 'child-2'])->push(['id' => 'parent-1']),
        "{$base}/parent-1*" => Http::response(['status_code' => 'FINISHED']),
        "{$base}/ig_123456789/media_publish" => Http::response(['id' => 'media-2']),
        "{$base}/media-2*" => Http::response(['permalink' => 'https://www.instagram.com/p/Y/']),
    ]);

    $this->publisher->publish($this->post->fresh());

    Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'media_type') === 'CAROUSEL'
        && data_get($request->data(), 'is_ai_generated') === 'true');
    Http::assertNotSent(fn (Request $request): bool => data_get($request->data(), 'is_carousel_item') === 'true'
        && array_key_exists('is_ai_generated', $request->data()));
});

test('an instagram reel sends share_to_feed false when turned off', function () {
    $this->post->update(['media' => instagramVideo()]);
    $this->post->update(['content_type' => ContentType::InstagramReel, 'meta' => ['share_to_feed' => false]]);
    fakeInstagramReelFlow();

    $this->publisher->publish($this->post->fresh());

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/ig_123456789/media')
        && data_get($request->data(), 'media_type') === 'REELS'
        && data_get($request->data(), 'share_to_feed') === 'false');
});

test('a feed video sends the ai label but no reel-only options', function () {
    $this->post->update(['media' => instagramVideo()]);
    $this->post->update([
        'content_type' => ContentType::InstagramFeed,
        'meta' => ['is_ai_generated' => true, 'share_to_feed' => false],
    ]);
    fakeInstagramReelFlow();

    $this->publisher->publish($this->post->fresh());

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/ig_123456789/media')
        && data_get($request->data(), 'media_type') === 'REELS'
        && data_get($request->data(), 'is_ai_generated') === 'true'
        && ! array_key_exists('share_to_feed', $request->data()));
});

test('instagram publishes a stored caption with more than five hashtags', function (ContentType $type) {
    $this->post->update(['content' => 'Launch #a #b #c #d #e #f', 'media' => instagramVideo()]);
    $this->post->update(['content_type' => $type]);
    fakeInstagramReelFlow();

    $this->publisher->publish($this->post->fresh());

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/ig_123456789/media_publish'));
})->with([ContentType::InstagramFeed, ContentType::InstagramReel, ContentType::InstagramStory]);

test('an instagram story is not measured against the caption length', function () {
    $this->post->update(['content' => str_repeat('a', 2300), 'media' => instagramVideo()]);
    $this->post->update(['content_type' => ContentType::InstagramStory]);
    fakeInstagramReelFlow();

    $this->publisher->publish($this->post->fresh());

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/ig_123456789/media_publish'));
});

test('instagram publisher sends collaborators and a trial reel on a reel', function () {
    $this->post->update([
        'content_type' => ContentType::InstagramReel,
        'meta' => [
            'collaborators' => ['@alice', 'bob'],
            'trial_graduation' => 'SS_PERFORMANCE',
        ],
        'media' => instagramVideo(),
    ]);
    fakeInstagramReelFlow();

    $this->publisher->publish($this->post);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/ig_123456789/media')
        && data_get($request->data(), 'media_type') === 'REELS'
        && json_decode((string) data_get($request->data(), 'collaborators'), true) === ['alice', 'bob']
        && json_decode((string) data_get($request->data(), 'trial_params'), true) === ['graduation_strategy' => 'SS_PERFORMANCE']
        && data_get($request->data(), 'audio_configuration') === null);
});

test('instagram publisher fails a reel with music on an account connected through Instagram Login', function () {
    $this->post->update([
        'content_type' => ContentType::InstagramReel,
        'meta' => ['audio' => ['id' => '1234567890']],
        'media' => instagramVideo(),
    ]);
    fakeInstagramReelFlow();

    expect(fn () => $this->publisher->publish($this->post))
        ->toThrow(function (InstagramPublishException $exception): void {
            expect($exception->getMessage())->toBe(__('posts.form.instagram.music.requires_facebook'))
                ->and($exception->category)->toBe(ErrorCategory::ContentPolicy);
        });

    Http::assertNothingSent();
});

test('a feed video with a leftover track on an account connected through Instagram Login publishes without music', function () {
    $this->post->update([
        'content_type' => ContentType::InstagramFeed,
        'meta' => ['audio' => ['id' => '1234567890']],
        'media' => instagramVideo(),
    ]);
    fakeInstagramReelFlow();

    $this->publisher->publish($this->post->fresh());

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/ig_123456789/media')
        && data_get($request->data(), 'media_type') === 'REELS'
        && ! array_key_exists('audio_configuration', $request->data()));
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/ig_123456789/media_publish'));
});

test('instagram publisher attaches music to a reel of an account connected through Facebook', function (int|string $videoVolume) {
    $account = SocialAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'platform' => Platform::InstagramFacebook,
        'platform_user_id' => 'igf_1',
        'token_expires_at' => now()->addDays(60),
    ]);
    $post = Post::factory()->forAccount($account, ContentType::InstagramReel)->create([
        'user_id' => $this->user->id,
        'content' => 'With music',
        'meta' => ['audio' => ['id' => '1234567890', 'title' => 'Song', 'video_volume' => $videoVolume]],
        'media' => [[
            'id' => 'test-media-video',
            'path' => 'media/2026-01/test-video.mp4',
            'url' => 'https://example.com/media/2026-01/test-video.mp4',
            'mime_type' => 'video/mp4',
            'original_filename' => 'test.mp4',
        ]],
    ]);
    $post->setRelation('socialAccount', $account);
    $graph = config('trypost.platforms.instagram-facebook.graph_api');

    Http::fake([
        "{$graph}/igf_1/media" => Http::response(['id' => 'container-9'], 200),
        "{$graph}/container-9*" => Http::response(['status_code' => 'FINISHED'], 200),
        "{$graph}/igf_1/media_publish" => Http::response(['id' => 'reel-9'], 200),
        "{$graph}/reel-9*" => Http::response(['permalink' => 'https://www.instagram.com/reel/R9/'], 200),
    ]);

    $this->publisher->publish($post);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/igf_1/media')
        && json_decode((string) data_get($request->data(), 'audio_configuration'), true) === ['audio_id' => '1234567890', 'video_volume' => 20]
        && data_get($request->data(), 'collaborators') === null && data_get($request->data(), 'trial_params') === null);
})->with(['volume as a number' => [20], 'volume as text' => ['20']]);

test('instagram publisher sends collaborators on the carousel container only', function () {
    $this->post->update([
        'meta' => ['collaborators' => ['alice']],
        'media' => collect(range(0, 1))->map(fn (int $i): array => [
            'id' => "test-media-{$i}",
            'path' => "media/2026-01/test-image-{$i}.jpg",
            'url' => "https://example.com/media/2026-01/test-image-{$i}.jpg",
            'mime_type' => 'image/jpeg',
            'original_filename' => "test-{$i}.jpg",
        ])->all(),
    ]);

    $graph = config('trypost.platforms.instagram.graph_api');

    Http::fake([
        "{$graph}/ig_123456789/media" => Http::sequence()
            ->push(['id' => 'child-1'], 200)
            ->push(['id' => 'child-2'], 200)
            ->push(['id' => 'carousel-1'], 200),
        "{$graph}/carousel-1*" => Http::response(['status_code' => 'FINISHED'], 200),
        "{$graph}/ig_123456789/media_publish" => Http::response(['id' => 'post-1'], 200),
        "{$graph}/post-1*" => Http::response(['permalink' => 'https://www.instagram.com/p/P1/'], 200),
    ]);

    $this->publisher->publish($this->post);

    Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'media_type') === 'CAROUSEL'
        && json_decode((string) data_get($request->data(), 'collaborators'), true) === ['alice']);
    Http::assertNotSent(fn (Request $request): bool => data_get($request->data(), 'is_carousel_item') === 'true'
        && data_get($request->data(), 'collaborators') !== null);
});

test('instagram publisher sends no collaborators on a story', function () {
    $this->post->update([
        'content_type' => ContentType::InstagramStory,
        'meta' => ['collaborators' => ['alice']],
        'media' => [[
            'id' => 'test-media-video',
            'path' => 'media/2026-01/test-video.mp4',
            'url' => 'https://example.com/media/2026-01/test-video.mp4',
            'mime_type' => 'video/mp4',
            'original_filename' => 'test.mp4',
        ]],
    ]);

    fakeInstagramReelFlow();

    $this->publisher->publish($this->post);

    Http::assertNotSent(fn (Request $request): bool => data_get($request->data(), 'collaborators') !== null);
});

test('instagram publisher sends collaborators on a single image feed post', function () {
    $this->post->update([
        'meta' => ['collaborators' => ['@alice', 'bob']],
        'media' => [[
            'id' => 'test-media-image',
            'path' => 'media/2026-01/test-image.jpg',
            'url' => 'https://example.com/media/2026-01/test-image.jpg',
            'mime_type' => 'image/jpeg',
            'original_filename' => 'test.jpg',
        ]],
    ]);
    fakeInstagramReelFlow();

    $this->publisher->publish($this->post);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/ig_123456789/media')
        && data_get($request->data(), 'image_url') === 'https://example.com/media/2026-01/test-image.jpg'
        && data_get($request->data(), 'collaborators') === '["alice","bob"]');
});

test('a feed video on an account connected through Facebook sends no trial or music', function () {
    $account = SocialAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'platform' => Platform::InstagramFacebook,
        'platform_user_id' => 'igf_1',
        'token_expires_at' => now()->addDays(60),
    ]);
    $post = Post::factory()->forAccount($account, ContentType::InstagramFeed)->create([
        'user_id' => $this->user->id,
        'content' => 'Feed video',
        'meta' => ['trial_graduation' => 'MANUAL', 'audio' => ['id' => '1234567890']],
        'media' => instagramVideo(),
    ]);
    $post->setRelation('socialAccount', $account);
    $graph = config('trypost.platforms.instagram-facebook.graph_api');

    Http::fake([
        "{$graph}/igf_1/media" => Http::response(['id' => 'container-9'], 200),
        "{$graph}/container-9*" => Http::response(['status_code' => 'FINISHED'], 200),
        "{$graph}/igf_1/media_publish" => Http::response(['id' => 'reel-9'], 200),
        "{$graph}/reel-9*" => Http::response(['permalink' => 'https://www.instagram.com/reel/R9/'], 200),
    ]);

    $this->publisher->publish($post);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/igf_1/media')
        && data_get($request->data(), 'media_type') === 'REELS'
        && ! array_key_exists('trial_params', $request->data())
        && ! array_key_exists('audio_configuration', $request->data()));
});
