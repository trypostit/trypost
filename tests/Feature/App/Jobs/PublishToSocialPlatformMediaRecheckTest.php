<?php

declare(strict_types=1);

use App\Dto\MediaItem;
use App\Enums\Post\PublishStatus as PlatformStatus;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Jobs\PublishToSocialPlatform;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Social\InstagramPublisher;
use App\Services\Social\LinkedInPublisher;
use App\Services\Social\PinterestPublisher;
use App\Services\Social\YouTubePublisher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Mail::fake();
    Storage::fake();
    Http::fake([
        config('trypost.platforms.youtube.data_api').'/videos*' => Http::response(['items' => [['id' => 'yt-1', 'statistics' => ['viewCount' => '0']]]]),
    ]);

    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
    $this->account = SocialAccount::factory()->instagram()->create(['workspace_id' => $this->workspace->id]);
    $this->post = Post::factory()->forAccount($this->account, ContentType::InstagramFeed)->scheduled()->create([
        'user_id' => $this->user->id,
    ]);
    $this->media = Media::factory()->stored()->ownedByPost($this->post)->create([
        'meta' => ['width' => 1080, 'height' => 1350],
    ]);
    $this->post->update(['media' => [MediaItem::fromMedia($this->media)->toArray()]]);
});

test('a scheduled instagram feed image that became too wide fails without calling instagram', function (): void {
    $this->media->update(['meta' => ['width' => 2000, 'height' => 1000]]);

    $publisher = Mockery::mock(InstagramPublisher::class);
    $publisher->shouldNotReceive('publish');
    $this->app->instance(InstagramPublisher::class, $publisher);

    (new PublishToSocialPlatform($this->post->fresh()))->handle();

    $platform = $this->post->fresh();
    $message = trans('posts.form.warnings.aspect_ratio_too_wide', [
        'destination' => ContentType::InstagramFeed->destinationLabel(),
        'current' => '2.00',
        'max' => '1.91',
    ]);

    expect($platform->publish_status)->toBe(PlatformStatus::Failed)
        ->and($platform->error_message)->toBe($message)
        ->and(data_get($platform->error_context, 'reason'))->toBe('media_invalid')
        ->and($this->post->fresh()->status)->toBe(PostStatus::Failed);

    Http::assertNotSent(fn (Request $request): bool => $request->method() !== 'GET'
        && (str_starts_with($request->url(), config('trypost.platforms.instagram.graph_api'))
            || str_starts_with($request->url(), config('trypost.platforms.instagram-facebook.graph_api'))));
});

test('a still valid instagram feed image reaches the publisher', function (): void {
    $publisher = Mockery::mock(InstagramPublisher::class);
    $publisher->shouldReceive('publish')->once()->andReturn(['id' => 'ig-1', 'url' => 'https://instagram.com/p/ig-1']);
    $this->app->instance(InstagramPublisher::class, $publisher);

    (new PublishToSocialPlatform($this->post->fresh()))->handle();

    expect($this->post->fresh()->publish_status)->toBe(PlatformStatus::Published)
        ->and($this->account->platform)->toBe(Platform::Instagram);
});

test('a resume of a publish the provider already accepted is not rechecked', function (string $checkpoint): void {
    $this->media->update(['meta' => ['width' => 2000, 'height' => 1000]]);
    $this->post->update(['error_context' => [
        'category' => 'platform_unavailable',
        $checkpoint => ['stage' => 'final_container', 'container_id' => 'container-1'],
    ]]);

    $publisher = Mockery::mock(InstagramPublisher::class);
    $publisher->shouldReceive('publish')->once()->andReturn(['id' => 'ig-1', 'url' => 'https://instagram.com/p/ig-1']);
    $this->app->instance(InstagramPublisher::class, $publisher);

    (new PublishToSocialPlatform($this->post->fresh()))->handle();

    expect($this->post->fresh()->publish_status)->toBe(PlatformStatus::Published);
})->with(['instagram_workflow', 'threads_workflow']);

test('a pinterest video resuming its upload is not rechecked', function (): void {
    $account = SocialAccount::factory()->pinterest()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($account, ContentType::PinterestVideoPin)->scheduled()->create([
        'user_id' => $this->user->id,
        'media' => [MediaItem::fromMedia($this->media)->toArray()],
        'error_context' => [
            'category' => 'platform_unavailable',
            'pinterest_workflow' => ['key' => 'media-key', 'media_id' => 'media-123'],
        ],
    ]);

    $publisher = Mockery::mock(PinterestPublisher::class);
    $publisher->shouldReceive('publish')->once()->andReturn(['id' => 'pin-1', 'url' => 'https://pinterest.com/pin/pin-1']);
    $this->app->instance(PinterestPublisher::class, $publisher);

    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->publish_status)->toBe(PlatformStatus::Published);
});

test('a linkedin video resuming its upload is not rechecked', function (): void {
    $account = SocialAccount::factory()->linkedin()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($account, ContentType::LinkedInPost)->scheduled()->create(['user_id' => $this->user->id]);
    $video = Media::factory()->stored()->video()->ownedByPost($post)->create(['meta' => ['width' => 1080, 'height' => 1920, 'duration' => 660]]);
    $post->update([
        'media' => [MediaItem::fromMedia($video)->toArray()],
        'error_context' => [
            'category' => 'platform_unavailable',
            'linkedin_media' => ['key' => 'media-key', 'urn' => 'urn:li:video:1'],
        ],
    ]);

    $publisher = Mockery::mock(LinkedInPublisher::class);
    $publisher->shouldReceive('publish')->once()->andReturn(['id' => 'urn:li:share:1', 'url' => 'https://linkedin.com/feed/update/urn:li:share:1']);
    $this->app->instance(LinkedInPublisher::class, $publisher);

    (new PublishToSocialPlatform($post->fresh()))->handle();

    expect($post->fresh()->publish_status)->toBe(PlatformStatus::Published);
});

test('a too-wide image fails the recheck even with a legacy aspect ratio', function (string $legacyRatio): void {
    $this->media->update(['meta' => ['width' => 2000, 'height' => 1000]]);
    $this->post->update(['meta' => ['aspect_ratio' => $legacyRatio]]);

    $publisher = Mockery::mock(InstagramPublisher::class);
    $publisher->shouldNotReceive('publish');
    $this->app->instance(InstagramPublisher::class, $publisher);

    (new PublishToSocialPlatform($this->post->fresh()))->handle();

    expect($this->post->fresh()->publish_status)->toBe(PlatformStatus::Failed);
})->with(['1:1', '4:5', 'original']);

/**
 * @param  array<string, int>  $videoMeta
 */
function scheduledYouTubeShort(User $user, Workspace $workspace, array $videoMeta): Post
{
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $workspace->id]);
    $post = Post::factory()->forAccount($account, ContentType::YouTubeShort)->scheduled()->create([
        'user_id' => $user->id,
        'meta' => ['title' => 'A Short'],
    ]);
    $video = Media::factory()->stored()->video()->ownedByPost($post)->create(['meta' => $videoMeta]);
    $post->update(['media' => [MediaItem::fromMedia($video)->toArray()]]);

    return $post->fresh();
}

test('a scheduled youtube short with a horizontal video fails without calling youtube', function (): void {
    $post = scheduledYouTubeShort($this->user, $this->workspace, ['width' => 1920, 'height' => 1080, 'duration' => 20]);

    $publisher = Mockery::mock(YouTubePublisher::class);
    $publisher->shouldNotReceive('publish');
    $this->app->instance(YouTubePublisher::class, $publisher);

    (new PublishToSocialPlatform($post))->handle();

    $post = $post->fresh();

    expect($post->publish_status)->toBe(PlatformStatus::Failed)
        ->and($post->error_message)->toBe(trans('posts.form.warnings.aspect_ratio_too_wide', [
            'destination' => ContentType::YouTubeShort->destinationLabel(),
            'current' => '1.78',
            'max' => '1.00',
        ]))
        ->and($post->status)->toBe(PostStatus::Failed);
});

test('a youtube short whose video size was never measured still reaches the publisher', function (): void {
    $post = scheduledYouTubeShort($this->user, $this->workspace, ['duration' => 20]);

    $publisher = Mockery::mock(YouTubePublisher::class);
    $publisher->shouldReceive('publish')->once()->andReturn(['id' => 'yt-1', 'url' => 'https://youtube.com/shorts/yt-1']);
    $this->app->instance(YouTubePublisher::class, $publisher);

    (new PublishToSocialPlatform($post))->handle();

    expect($post->fresh()->publish_status)->toBe(PlatformStatus::Published);
});
