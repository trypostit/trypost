<?php

declare(strict_types=1);

use App\Actions\Post\CreatePosts;
use App\Actions\Post\DeletePost;
use App\Dto\MediaItem;
use App\Enums\PostPlatform\ContentType;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Queue::fake();
    Storage::fake();

    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->user->account_id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);

    $this->linkedin = SocialAccount::factory()->linkedin()->create(['workspace_id' => $this->workspace->id]);
    $this->x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
});

/**
 * @param  list<array<string, mixed>>  $media
 * @param  array<string, mixed>  $meta
 */
function anotherPostOriginal(object $test, SocialAccount $account, ContentType $contentType, array $media = [], array $meta = []): Post
{
    return CreatePosts::execute($test->workspace, $test->user, [
        'status' => 'draft',
        'content' => 'Original caption',
        'media' => $media,
        'destinations' => [[
            'social_account_id' => $account->id,
            'content_type' => $contentType->value,
            'meta' => $meta,
        ]],
    ])->sole()->fresh();
}

function anotherPostUpload(Workspace $workspace): Media
{
    return Media::factory()->stored()->temporaryUpload($workspace)->create();
}

/**
 * @param  list<array<string, mixed>>  $destinations
 * @param  list<array<string, mixed>>  $media
 * @return array<string, mixed>
 */
function anotherPostPayload(array $destinations, array $media = []): array
{
    return [
        'status' => 'draft',
        'content' => 'Original caption',
        'media' => $media,
        'destinations' => $destinations,
    ];
}

test('a post saved with another post\'s media copies every file to each new post', function (): void {
    $original = anotherPostOriginal($this, $this->linkedin, ContentType::LinkedInPost, [MediaItem::fromMedia(anotherPostUpload($this->workspace))->toArray()]);
    $originalRow = $original->ownedMedia()->sole();

    $this->actingAs($this->user)->post(route('app.posts.store'), anotherPostPayload([
        ['social_account_id' => $this->linkedin->id, 'content_type' => ContentType::LinkedInPost->value],
        ['social_account_id' => $this->x->id, 'content_type' => ContentType::XPost->value],
    ], $original->media))->assertSessionHasNoErrors();

    $copies = Post::query()->whereKeyNot($original->id)->get();
    $copyRowIds = $copies->map(fn (Post $copy): string => $copy->ownedMedia()->sole()->id);

    expect($copies)->toHaveCount(2)
        ->and($copies->pluck('social_account_id')->all())->toEqualCanonicalizing([$this->linkedin->id, $this->x->id])
        ->and($copyRowIds->unique())->toHaveCount(2)
        ->and($copyRowIds)->not->toContain($originalRow->id)
        ->and($originalRow->fresh()->post_id)->toBe($original->id);

    DeletePost::execute($original->fresh());

    expect(Media::query()->whereKey($copyRowIds->all())->count())->toBe(2);
});

test('thread reply media of another post is copied, not shared, to each network that takes it', function (): void {
    $replyImage = anotherPostUpload($this->workspace);
    $original = anotherPostOriginal($this, $this->x, ContentType::XPost, meta: [
        'thread_replies' => [['text' => 'Second', 'media' => [MediaItem::fromMedia($replyImage)->toArray()]]],
    ]);
    $bluesky = SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->user)->post(route('app.posts.store'), anotherPostPayload([
        ['social_account_id' => $this->x->id, 'content_type' => ContentType::XPost->value, 'meta' => $original->meta],
        ['social_account_id' => $bluesky->id, 'content_type' => ContentType::BlueskyPost->value, 'meta' => $original->meta],
    ]))->assertSessionHasNoErrors();

    $copies = Post::query()->whereKeyNot($original->id)->get();
    $copiedIds = $copies->map(fn (Post $copy): string => data_get($copy->meta, 'thread_replies.0.media.0.id'));

    expect($copies)->toHaveCount(2)
        ->and($copiedIds->unique())->toHaveCount(2)
        ->and($copiedIds)->not->toContain($replyImage->id)
        ->and($copies->every(fn (Post $copy): bool => Media::query()->find(data_get($copy->meta, 'thread_replies.0.media.0.id'))->post_id === $copy->id))->toBeTrue()
        ->and(Media::query()->find($replyImage->id)->post_id)->toBe($original->id);
});

test('a new post never stores system meta keys sent with it', function (): void {
    $telegram = SocialAccount::factory()->telegram()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->user)->post(route('app.posts.store'), anotherPostPayload([[
        'social_account_id' => $telegram->id,
        'content_type' => ContentType::TelegramPost->value,
        'meta' => ['reactions' => ['👍' => 3]],
    ]]))->assertSessionHasNoErrors();

    expect(Post::query()->sole()->meta)->not->toHaveKey('reactions');
});

test('a media item without a row is refused and nothing is created', function (): void {
    $this->actingAs($this->user)->post(route('app.posts.store'), anotherPostPayload(
        [['social_account_id' => $this->linkedin->id, 'content_type' => ContentType::LinkedInPost->value]],
        [['id' => (string) Str::uuid(), 'path' => 'medias/gone.jpg', 'url' => 'https://cdn.test/gone.jpg', 'type' => 'image']],
    ))->assertSessionHasErrors('destinations.0.media.0.id');

    expect(Post::query()->count())->toBe(0);
});
