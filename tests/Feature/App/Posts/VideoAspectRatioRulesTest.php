<?php

declare(strict_types=1);

use App\Dto\MediaItem;
use App\Enums\Post\Status;
use App\Enums\PostPlatform\ContentType;
use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Post\AttachMediaFromUploadTool;
use App\Mcp\Tools\Post\AttachMediaFromUrlTool;
use App\Mcp\Tools\Post\CreatePostTool;
use App\Mcp\Tools\Post\PublishPostTool;
use App\Mcp\Tools\Post\UpdatePostTool;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\PostingSchedule;
use App\Support\PostStatusRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Storage::fake(null, ['url' => 'https://cdn.example.com']);
    Queue::fake();

    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
});

function uploadedVideo(Workspace $workspace, int $width, int $height): Media
{
    return Media::factory()->video()->temporaryUpload($workspace)->create([
        'size' => 5_000_000,
        'meta' => ['width' => $width, 'height' => $height, 'duration' => 20],
    ]);
}

function videoDraft(User $user, SocialAccount $account, Media $video, ContentType $contentType): Post
{
    return Post::factory()->forAccount($account, $contentType)->create([
        'user_id' => $user->id,
        'status' => Status::Draft,
        'scheduled_at' => null,
        'content' => 'Video caption',
        'media' => [MediaItem::fromMedia($video)->toArray()],
        'meta' => publishMetaFor($contentType),
    ]);
}

/**
 * @return array<string, string>
 */
function publishMetaFor(ContentType $contentType): array
{
    if ($contentType === ContentType::YouTubeShort) {
        return ['title' => 'Video title'];
    }

    return [];
}

function youTubeShortTooWideMessage(): string
{
    return trans('posts.form.warnings.aspect_ratio_too_wide', [
        'destination' => ContentType::YouTubeShort->destinationLabel(),
        'current' => '1.78',
        'max' => '1.00',
    ]);
}

function horizontalYouTubeShortDraft(User $user, Workspace $workspace): Post
{
    $account = SocialAccount::factory()->youtube()->create([
        'workspace_id' => $workspace->id,
        'posting_schedule' => PostingSchedule::empty()->withTime(1, '09:00')->withTime(3, '09:00'),
    ]);

    return videoDraft($user, $account, uploadedVideo($workspace, 1920, 1080), ContentType::YouTubeShort);
}

test('a video ratio the network accepts now schedules on web, api and mcp', function (string $accountState, ContentType $contentType, int $width, int $height): void {
    $account = SocialAccount::factory()->{$accountState}()->create(['workspace_id' => $this->workspace->id]);
    $video = uploadedVideo($this->workspace, $width, $height);
    $scheduledAt = now()->addDay()->toIso8601String();

    $webPost = videoDraft($this->user, $account, $video, $contentType);

    $this->actingAs($this->user)->put(route('app.posts.update', $webPost), [
        'status' => Status::Scheduled->value,
        'scheduled_at' => $scheduledAt,
        'media' => [MediaItem::fromMedia($video)->toArray()],
        'content_type' => $contentType->value,
        'meta' => $webPost->meta,
    ])->assertSessionHasNoErrors();

    expect($webPost->fresh()->status)->toBe(Status::Scheduled);

    $this->withHeaders(['Authorization' => 'Bearer '.createApiTestToken(['workspace' => $this->workspace])['plain_token']])
        ->postJson(route('api.posts.store'), [
            'content' => 'Video caption',
            'status' => 'scheduled',
            'scheduled_at' => $scheduledAt,
            'media' => [['id' => uploadedVideo($this->workspace, $width, $height)->id]],
            'social_account_id' => $account->id,
            'content_type' => $contentType->value,
            'meta' => $webPost->meta,
        ])->assertCreated();

    $mcpPost = videoDraft($this->user, $account, uploadedVideo($this->workspace, $width, $height), $contentType);

    TryPostServer::actingAs($this->user)->tool(UpdatePostTool::class, [
        'post_id' => $mcpPost->id,
        'status' => 'scheduled',
        'scheduled_at' => $scheduledAt,
    ])->assertOk();

    expect($mcpPost->fresh()->status)->toBe(Status::Scheduled);
})->with([
    'instagram reel 16:9' => ['instagram', ContentType::InstagramReel, 1920, 1080],
    'instagram reel 1:1' => ['instagram', ContentType::InstagramReel, 1080, 1080],
    'instagram feed 9:16 video' => ['instagram', ContentType::InstagramFeed, 1080, 1920],
    'instagram feed 16:9 video' => ['instagram', ContentType::InstagramFeed, 1920, 1080],
    'instagram story 1:1 video' => ['instagram', ContentType::InstagramStory, 1080, 1080],
    'instagram story 16:9 video' => ['instagram', ContentType::InstagramStory, 1920, 1080],
    'youtube short 9:16' => ['youtube', ContentType::YouTubeShort, 1080, 1920],
    'youtube short 9:20 phone screen recording' => ['youtube', ContentType::YouTubeShort, 1080, 2400],
    'youtube short 4:5' => ['youtube', ContentType::YouTubeShort, 1080, 1350],
    'youtube short at the widest 1:1' => ['youtube', ContentType::YouTubeShort, 1080, 1080],
    'facebook reel 9:16' => ['facebook', ContentType::FacebookReel, 1080, 1920],
    'facebook reel at the widest 0.60' => ['facebook', ContentType::FacebookReel, 600, 1000],
    'facebook reel at the narrowest 0.50' => ['facebook', ContentType::FacebookReel, 1000, 2000],
]);

test('a video ratio outside the documented range is still rejected with the per-network message', function (string $accountState, ContentType $contentType, int $width, int $height, string $key, array $bound): void {
    $account = SocialAccount::factory()->{$accountState}()->create(['workspace_id' => $this->workspace->id]);
    $video = uploadedVideo($this->workspace, $width, $height);
    $message = trans("posts.form.warnings.{$key}", [
        'destination' => $contentType->destinationLabel(),
        ...$bound,
    ]);

    $webPost = videoDraft($this->user, $account, $video, $contentType);

    $this->actingAs($this->user)->put(route('app.posts.update', $webPost), [
        'status' => Status::Scheduled->value,
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'media' => [MediaItem::fromMedia($video)->toArray()],
        'content_type' => $contentType->value,
        'meta' => $webPost->meta,
    ])->assertSessionHasErrors(['content_type' => $message]);

    expect($webPost->fresh()->status)->toBe(Status::Draft);

    $this->withHeaders(['Authorization' => 'Bearer '.createApiTestToken(['workspace' => $this->workspace])['plain_token']])
        ->postJson(route('api.posts.store'), [
            'content' => 'Video caption',
            'status' => 'scheduled',
            'scheduled_at' => now()->addDay()->toIso8601String(),
            'media' => [['id' => $video->id]],
            'social_account_id' => $account->id,
            'content_type' => $contentType->value,
            'meta' => publishMetaFor($contentType),
        ])->assertUnprocessable()->assertJsonValidationErrors(['content_type' => $message]);

    $post = videoDraft($this->user, $account, $video, $contentType);

    TryPostServer::actingAs($this->user)->tool(UpdatePostTool::class, [
        'post_id' => $post->id,
        'status' => 'scheduled',
        'scheduled_at' => now()->addDay()->toIso8601String(),
    ])->assertHasErrors([$message]);

    expect($post->fresh()->status)->toBe(Status::Draft);
})->with([
    'instagram reel 11:1' => ['instagram', ContentType::InstagramReel, 2200, 200, 'aspect_ratio_too_wide', ['current' => '11.00', 'max' => '10.00']],
    'instagram feed 11:1 video' => ['instagram', ContentType::InstagramFeed, 2200, 200, 'aspect_ratio_too_wide', ['current' => '11.00', 'max' => '10.00']],
    'instagram story 1:20 video' => ['instagram', ContentType::InstagramStory, 100, 2000, 'aspect_ratio_too_narrow', ['current' => '0.05', 'min' => '0.10']],
    'facebook reel 16:9' => ['facebook', ContentType::FacebookReel, 1920, 1080, 'aspect_ratio_too_wide', ['current' => '1.78', 'max' => '0.60']],
    'facebook story 1:1 video' => ['facebook', ContentType::FacebookStory, 1080, 1080, 'aspect_ratio_too_wide', ['current' => '1.00', 'max' => '0.60']],
    'facebook reel 9:21, rounded down' => ['facebook', ContentType::FacebookReel, 1080, 2520, 'aspect_ratio_too_narrow', ['current' => '0.42', 'min' => '0.50']],
    'facebook reel 720x1199, just wider than 0.60, rounded up' => ['facebook', ContentType::FacebookReel, 720, 1199, 'aspect_ratio_too_wide', ['current' => '0.61', 'max' => '0.60']],
    'facebook reel 1000x2010, just narrower than 0.50, rounded down' => ['facebook', ContentType::FacebookReel, 1000, 2010, 'aspect_ratio_too_narrow', ['current' => '0.49', 'min' => '0.50']],
    'youtube short 16:9' => ['youtube', ContentType::YouTubeShort, 1920, 1080, 'aspect_ratio_too_wide', ['current' => '1.78', 'max' => '1.00']],
    'youtube short 1081x1080, just wider than square, rounded up' => ['youtube', ContentType::YouTubeShort, 1081, 1080, 'aspect_ratio_too_wide', ['current' => '1.01', 'max' => '1.00']],
    'youtube short 1100x1000, whose ratio carries float noise' => ['youtube', ContentType::YouTubeShort, 1100, 1000, 'aspect_ratio_too_wide', ['current' => '1.10', 'max' => '1.00']],
]);

test('a horizontal video stays allowed in a youtube draft', function (): void {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);
    $video = uploadedVideo($this->workspace, 1920, 1080);

    $token = createApiTestToken(['workspace' => $this->workspace])['plain_token'];

    $this->withHeaders(['Authorization' => "Bearer {$token}"])
        ->postJson(route('api.posts.store'), [
            'content' => 'Video caption',
            'status' => 'draft',
            'media' => [['id' => $video->id]],
            'social_account_id' => $account->id,
            'content_type' => ContentType::YouTubeShort->value,
            'meta' => ['title' => 'Video title'],
        ])->assertCreated();
});

test('a youtube video whose size could not be read still schedules', function (): void {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);
    $video = Media::factory()->video()->temporaryUpload($this->workspace)->create(['size' => 5_000_000, 'meta' => ['duration' => 20]]);
    $post = videoDraft($this->user, $account, $video, ContentType::YouTubeShort);

    PostStatusRules::assertStoredPostPublishable($post);

    TryPostServer::actingAs($this->user)->tool(UpdatePostTool::class, [
        'post_id' => $post->id,
        'status' => 'scheduled',
        'scheduled_at' => now()->addDay()->toIso8601String(),
    ])->assertOk();

    expect($post->fresh()->status)->toBe(Status::Scheduled);
});

test('a client-sent size never lets a horizontal video through to youtube', function (): void {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);
    $video = uploadedVideo($this->workspace, 1920, 1080);
    $post = videoDraft($this->user, $account, $video, ContentType::YouTubeShort);
    $item = MediaItem::fromMedia($video)->toArray();
    $item['meta'] = [...$item['meta'], 'width' => 1080, 'height' => 1920];

    $this->actingAs($this->user)->put(route('app.posts.update', $post), [
        'status' => Status::Scheduled->value,
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'media' => [$item],
        'content_type' => ContentType::YouTubeShort->value,
        'meta' => $post->meta,
    ])->assertSessionHasErrors(['content_type' => youTubeShortTooWideMessage()]);

    expect($post->fresh()->status)->toBe(Status::Draft);
});

test('a youtube draft with a horizontal video cannot be published', function (): void {
    $post = horizontalYouTubeShortDraft($this->user, $this->workspace);

    expect(fn () => PostStatusRules::assertStoredPostPublishable($post))
        ->toThrow(ValidationException::class, youTubeShortTooWideMessage());
});

test('a new youtube post is refused on web and mcp when it is scheduled with a horizontal video', function (): void {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);
    $message = youTubeShortTooWideMessage();

    $this->actingAs($this->user)->post(route('app.posts.store'), [
        'status' => Status::Scheduled->value,
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'content' => 'Video caption',
        'media' => [MediaItem::fromMedia(uploadedVideo($this->workspace, 1920, 1080))->toArray()],
        'destinations' => [['social_account_id' => $account->id, 'content_type' => ContentType::YouTubeShort->value, 'meta' => ['title' => 'Video title']]],
    ])->assertSessionHasErrors(['destinations.0.content_type' => $message]);

    TryPostServer::actingAs($this->user)->tool(CreatePostTool::class, [
        'status' => 'scheduled',
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'content' => 'Video caption',
        'media' => [['id' => uploadedVideo($this->workspace, 1920, 1080)->id]],
        'social_account_id' => $account->id,
        'content_type' => ContentType::YouTubeShort->value,
        'meta' => ['title' => 'Video title'],
    ])->assertHasErrors([$message]);

    expect(Post::query()->where('social_account_id', $account->id)->exists())->toBeFalse();
});

test('a new youtube post schedules on web and mcp with a 9:16 video', function (): void {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->user)->post(route('app.posts.store'), [
        'status' => Status::Scheduled->value,
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'content' => 'Video caption',
        'media' => [MediaItem::fromMedia(uploadedVideo($this->workspace, 1080, 1920))->toArray()],
        'destinations' => [['social_account_id' => $account->id, 'content_type' => ContentType::YouTubeShort->value, 'meta' => ['title' => 'Video title']]],
    ])->assertSessionHasNoErrors();

    TryPostServer::actingAs($this->user)->tool(CreatePostTool::class, [
        'status' => 'scheduled',
        'scheduled_at' => now()->addDay()->toIso8601String(),
        'content' => 'Video caption',
        'media' => [['id' => uploadedVideo($this->workspace, 1080, 1920)->id]],
        'social_account_id' => $account->id,
        'content_type' => ContentType::YouTubeShort->value,
        'meta' => ['title' => 'Video title'],
    ])->assertOk();

    expect(Post::query()->where('social_account_id', $account->id)->pluck('status')->all())->toBe([Status::Scheduled, Status::Scheduled]);
});

test('publishing now or queueing a youtube short with a horizontal video from its card is refused', function (string $action): void {
    $post = horizontalYouTubeShortDraft($this->user, $this->workspace);

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $post), ['action' => $action])
        ->assertSessionHasErrors(['content_type' => youTubeShortTooWideMessage()]);

    expect($post->fresh()->status)->toBe(Status::Draft);
})->with(['publish_now', 'queue_next', 'queue_top']);

test('scheduling a youtube short with a horizontal video through the api update is refused', function (): void {
    $post = horizontalYouTubeShortDraft($this->user, $this->workspace);
    $token = createApiTestToken(['workspace' => $this->workspace])['plain_token'];

    $this->withHeaders(['Authorization' => "Bearer {$token}"])
        ->putJson(route('api.posts.update', $post), [
            'status' => 'scheduled',
            'scheduled_at' => now()->addDay()->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['content_type' => youTubeShortTooWideMessage()]);

    expect($post->fresh()->status)->toBe(Status::Draft);
});

test('publishing a youtube short with a horizontal video through mcp is refused', function (): void {
    $post = horizontalYouTubeShortDraft($this->user, $this->workspace);

    TryPostServer::actingAs($this->user)->tool(PublishPostTool::class, ['post_id' => $post->id])
        ->assertHasErrors([youTubeShortTooWideMessage()]);

    expect($post->fresh()->status)->toBe(Status::Draft);
});

test('approving a youtube short with a horizontal video is refused with the ratio message', function (): void {
    $member = workspaceMember($this->workspace, 'approval');
    $post = horizontalYouTubeShortDraft($member, $this->workspace);
    $post->forceFill([
        'status' => Status::PendingApproval,
        'scheduled_at' => now()->addDay(),
        'approval_requested_by' => $member->id,
    ])->save();

    $this->actingAs($this->user)
        ->put(route('app.posts.approve', $post))
        ->assertSessionHasErrors(['content_type' => youTubeShortTooWideMessage()]);

    expect($post->fresh()->status)->toBe(Status::PendingApproval);
});

function scheduledYouTubeShortWithoutMedia(User $user, Workspace $workspace): Post
{
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $workspace->id]);

    return Post::factory()->forAccount($account, ContentType::YouTubeShort)->scheduled()->create([
        'user_id' => $user->id,
        'media' => [],
        'meta' => ['title' => 'Video title'],
    ]);
}

test('attaching a horizontal video to a scheduled youtube short is refused through api and mcp', function (): void {
    $apiPost = scheduledYouTubeShortWithoutMedia($this->user, $this->workspace);
    $mcpPost = scheduledYouTubeShortWithoutMedia($this->user, $this->workspace);
    $token = createApiTestToken(['workspace' => $this->workspace])['plain_token'];

    $this->withHeaders(['Authorization' => "Bearer {$token}"])
        ->postJson(route('api.posts.attach-media-from-upload', $apiPost), ['upload_token' => uploadedVideo($this->workspace, 1920, 1080)->upload_token])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['content_type' => youTubeShortTooWideMessage()]);

    TryPostServer::actingAs($this->user)
        ->tool(AttachMediaFromUploadTool::class, ['post_id' => $mcpPost->id, 'upload_token' => uploadedVideo($this->workspace, 1920, 1080)->upload_token])
        ->assertHasErrors([youTubeShortTooWideMessage()]);

    expect($apiPost->fresh()->media)->toBe([])
        ->and($mcpPost->fresh()->media)->toBe([]);
});

test('attaching a 9:16 video to a scheduled youtube short goes through api and mcp', function (): void {
    $apiPost = scheduledYouTubeShortWithoutMedia($this->user, $this->workspace);
    $mcpPost = scheduledYouTubeShortWithoutMedia($this->user, $this->workspace);
    $token = createApiTestToken(['workspace' => $this->workspace])['plain_token'];

    $this->withHeaders(['Authorization' => "Bearer {$token}"])
        ->postJson(route('api.posts.attach-media-from-upload', $apiPost), ['upload_token' => uploadedVideo($this->workspace, 1080, 1920)->upload_token])
        ->assertSuccessful();

    TryPostServer::actingAs($this->user)
        ->tool(AttachMediaFromUploadTool::class, ['post_id' => $mcpPost->id, 'upload_token' => uploadedVideo($this->workspace, 1080, 1920)->upload_token])
        ->assertOk();

    expect($apiPost->fresh())->media->toHaveCount(1)->status->toBe(Status::Scheduled)
        ->and($mcpPost->fresh())->media->toHaveCount(1)->status->toBe(Status::Scheduled);
});

test('attaching a horizontal video to a youtube draft is allowed through api and mcp', function (): void {
    $account = SocialAccount::factory()->youtube()->create(['workspace_id' => $this->workspace->id]);
    $draft = Post::factory()->forAccount($account, ContentType::YouTubeShort)->create([
        'user_id' => $this->user->id,
        'status' => Status::Draft,
        'scheduled_at' => null,
        'media' => [],
    ]);

    $token = createApiTestToken(['workspace' => $this->workspace])['plain_token'];

    $this->withHeaders(['Authorization' => "Bearer {$token}"])
        ->postJson(route('api.posts.attach-media-from-upload', $draft), ['upload_token' => uploadedVideo($this->workspace, 1920, 1080)->upload_token])
        ->assertSuccessful();

    TryPostServer::actingAs($this->user)
        ->tool(AttachMediaFromUploadTool::class, ['post_id' => $draft->id, 'upload_token' => uploadedVideo($this->workspace, 1920, 1080)->upload_token])
        ->assertOk();

    expect($draft->fresh()->media)->toHaveCount(2);
});

test('uploading a horizontal video file to a scheduled youtube short through the api is refused and keeps no upload', function (): void {
    $post = scheduledYouTubeShortWithoutMedia($this->user, $this->workspace);
    $token = createApiTestToken(['workspace' => $this->workspace])['plain_token'];
    $file = UploadedFile::fake()->createWithContent('clip.mp4', file_get_contents(base_path('tests/fixtures/sample-landscape.mp4')));
    $file->mimeTypeToReport = 'video/mp4';

    $this->withHeaders(['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'])
        ->post(route('api.posts.store-media', $post), ['media' => $file])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['content_type' => youTubeShortTooWideMessage()]);

    expect($post->fresh()->media)->toBe([])
        ->and(Media::query()->count())->toBe(0);
});

test('attaching a horizontal video from a url to a scheduled youtube short is refused through api and mcp and keeps no upload', function (): void {
    Http::fake(['example.com/clip.mp4' => fn () => Http::response(file_get_contents(base_path('tests/fixtures/sample-landscape.mp4')), 200, ['Content-Type' => 'video/mp4'])]);
    $apiPost = scheduledYouTubeShortWithoutMedia($this->user, $this->workspace);
    $mcpPost = scheduledYouTubeShortWithoutMedia($this->user, $this->workspace);
    $token = createApiTestToken(['workspace' => $this->workspace])['plain_token'];

    $this->withHeaders(['Authorization' => "Bearer {$token}"])
        ->postJson(route('api.posts.attach-media-from-url', $apiPost), ['urls' => [['url' => 'https://example.com/clip.mp4']]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['content_type' => youTubeShortTooWideMessage()]);

    TryPostServer::actingAs($this->user)
        ->tool(AttachMediaFromUrlTool::class, ['post_id' => $mcpPost->id, 'urls' => [['url' => 'https://example.com/clip.mp4']]])
        ->assertHasErrors([youTubeShortTooWideMessage()]);

    expect($apiPost->fresh()->media)->toBe([])
        ->and($mcpPost->fresh()->media)->toBe([])
        ->and(Media::query()->count())->toBe(0);
});

test('a member who needs approval attaching a horizontal video leaves the scheduled youtube short scheduled', function (): void {
    $member = workspaceMember($this->workspace, 'approval');
    $post = scheduledYouTubeShortWithoutMedia($member, $this->workspace);

    TryPostServer::actingAs($member)
        ->tool(AttachMediaFromUploadTool::class, ['post_id' => $post->id, 'upload_token' => uploadedVideo($this->workspace, 1920, 1080)->upload_token])
        ->assertHasErrors([youTubeShortTooWideMessage()]);

    expect($post->fresh())->status->toBe(Status::Scheduled)->media->toBe([]);
});

test('attaching past the instagram carousel limit to a scheduled post is refused through mcp', function (): void {
    $account = SocialAccount::factory()->instagram()->create(['workspace_id' => $this->workspace->id]);
    $images = Collection::times(20, fn (): array => MediaItem::fromMedia(Media::factory()->temporaryUpload($this->workspace)->create(['meta' => ['width' => 1080, 'height' => 1080]]))->toArray())->all();
    $post = Post::factory()->forAccount($account, ContentType::InstagramFeed)->scheduled()->create(['user_id' => $this->user->id, 'media' => $images]);
    $extra = Media::factory()->temporaryUpload($this->workspace)->create(['meta' => ['width' => 1080, 'height' => 1080]]);

    TryPostServer::actingAs($this->user)
        ->tool(AttachMediaFromUploadTool::class, ['post_id' => $post->id, 'upload_token' => $extra->upload_token])
        ->assertHasErrors([trans('posts.form.warnings.max_files_exceeded', ['max' => 20, 'current' => 21])]);

    expect($post->fresh()->media)->toHaveCount(20);
});

test('a refused attach to a scheduled youtube short keeps the upload usable on a draft', function (): void {
    $scheduled = scheduledYouTubeShortWithoutMedia($this->user, $this->workspace);
    $draft = videoDraft($this->user, $scheduled->socialAccount, uploadedVideo($this->workspace, 1080, 1920), ContentType::YouTubeShort);
    $draft->update(['media' => []]);
    $upload = uploadedVideo($this->workspace, 1920, 1080);

    TryPostServer::actingAs($this->user)
        ->tool(AttachMediaFromUploadTool::class, ['post_id' => $scheduled->id, 'upload_token' => $upload->upload_token])
        ->assertHasErrors([youTubeShortTooWideMessage()]);

    TryPostServer::actingAs($this->user)
        ->tool(AttachMediaFromUploadTool::class, ['post_id' => $draft->id, 'upload_token' => $upload->upload_token])
        ->assertOk();

    expect(data_get($draft->fresh()->media, '0.id'))->toBe($upload->id);
});

test('a post scheduled before media checks still takes an attach its stored media would refuse', function (): void {
    $post = scheduledYouTubeShortWithoutMedia($this->user, $this->workspace);
    $post->forceFill(['scheduled_before_media_checks' => true])->save();

    TryPostServer::actingAs($this->user)
        ->tool(AttachMediaFromUploadTool::class, ['post_id' => $post->id, 'upload_token' => uploadedVideo($this->workspace, 1920, 1080)->upload_token])
        ->assertOk();

    expect($post->fresh())
        ->media->toHaveCount(1)
        ->status->toBe(Status::Scheduled);
});
