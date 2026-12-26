<?php

declare(strict_types=1);

use App\Enums\Post\Origin;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Models\AnalyticsPublication;
use App\Models\Post;
use App\Models\Repurpose;
use App\Models\SocialAccount;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->migration = require database_path('migrations/2026_12_20_205600_set_visibility_on_existing_mastodon_posts.php');
    $this->workspace = Workspace::factory()->create();
    $this->mastodon = SocialAccount::factory()->mastodon()->create(['workspace_id' => $this->workspace->id]);
});

test('every mastodon post without a visibility becomes public, other keys and updated_at untouched', function (PostStatus $status): void {
    $post = Post::factory()->forAccount($this->mastodon)->create([
        'user_id' => $this->workspace->user_id,
        'status' => $status,
        'meta' => ['spoiler_text' => 'CW'],
    ]);
    $updatedAt = $post->refresh()->updated_at;
    $this->travel(1)->hour();

    $this->migration->up();

    expect($post->refresh())
        ->meta->toEqual(['spoiler_text' => 'CW', 'visibility' => 'public'])
        ->updated_at->toEqual($updatedAt);
})->with([PostStatus::Draft, PostStatus::Scheduled, PostStatus::PendingApproval, PostStatus::Published]);

test('a mastodon post that already has a visibility keeps it', function (): void {
    $post = Post::factory()->forAccount($this->mastodon)->create([
        'user_id' => $this->workspace->user_id,
        'meta' => ['visibility' => 'private'],
    ]);

    $this->migration->up();

    expect($post->refresh()->meta)->toEqual(['visibility' => 'private']);
});

test('posts of other networks are left alone', function (): void {
    $bluesky = SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($bluesky)->create(['user_id' => $this->workspace->user_id, 'meta' => []]);

    $this->migration->up();

    expect($post->refresh()->meta)->toEqual([]);
});

test('mastodon repurpose destinations without a visibility become public', function (): void {
    $tiktok = SocialAccount::factory()->tiktok()->create(['workspace_id' => $this->workspace->id]);
    $repurpose = Repurpose::factory()->create([
        'workspace_id' => $this->workspace->id,
        'destinations' => [
            ['social_account_id' => $this->mastodon->id, 'content_type' => ContentType::MastodonPost->value, 'meta' => ['spoiler_text' => 'CW']],
            ['social_account_id' => $tiktok->id, 'content_type' => ContentType::TikTokVideo->value, 'meta' => ['privacy_level' => 'SELF_ONLY']],
        ],
    ]);

    $this->migration->up();

    expect($repurpose->refresh()->destinations)->toEqual([
        ['social_account_id' => $this->mastodon->id, 'content_type' => ContentType::MastodonPost->value, 'meta' => ['spoiler_text' => 'CW', 'visibility' => 'public']],
        ['social_account_id' => $tiktok->id, 'content_type' => ContentType::TikTokVideo->value, 'meta' => ['privacy_level' => 'SELF_ONLY']],
    ]);
});

test('a mastodon post stored with null meta becomes public', function (): void {
    $post = Post::factory()->forAccount($this->mastodon)->create(['user_id' => $this->workspace->user_id]);
    DB::table('posts')->where('id', $post->id)->update(['meta' => null]);

    $this->migration->up();

    expect($post->refresh()->meta)->toEqual(['visibility' => 'public']);
});

test('a mastodon destination stored with null meta becomes public and a repurpose without destinations is left alone', function (): void {
    $withNullMeta = Repurpose::factory()->create([
        'workspace_id' => $this->workspace->id,
        'destinations' => [['social_account_id' => $this->mastodon->id, 'content_type' => ContentType::MastodonPost->value, 'meta' => null]],
    ]);
    $empty = Repurpose::factory()->create(['workspace_id' => $this->workspace->id, 'destinations' => []]);

    $this->migration->up();

    expect(data_get($withNullMeta->refresh()->destinations, '0.meta'))->toEqual(['visibility' => 'public'])
        ->and($empty->refresh()->destinations)->toEqual([]);
});

test('an imported mastodon post takes the visibility mastodon reported for it', function (?string $reported, array $meta): void {
    $post = Post::factory()->forAccount($this->mastodon)->create([
        'user_id' => null,
        'origin' => Origin::Network,
        'meta' => [],
    ]);
    AnalyticsPublication::factory()->create([
        'workspace_id' => $this->workspace->id,
        'social_account_id' => $this->mastodon->id,
        'post_id' => $post->id,
        'provider_metadata' => ['visibility' => $reported],
    ]);

    $this->migration->up();

    expect($post->refresh()->meta)->toEqual($meta);
})->with([
    'private' => ['private', ['visibility' => 'private']],
    'unlisted' => ['unlisted', ['visibility' => 'unlisted']],
    'public' => ['public', ['visibility' => 'public']],
    'direct' => ['direct', []],
    'unknown' => [null, []],
]);

test('an imported mastodon post without its publication is left without a visibility', function (): void {
    $post = Post::factory()->forAccount($this->mastodon)->create([
        'user_id' => null,
        'origin' => Origin::Network,
        'meta' => [],
    ]);

    $this->migration->up();

    expect($post->refresh()->meta)->toEqual([]);
});

test('a mastodon repurpose destination that already has a visibility keeps it', function (): void {
    $destination = ['social_account_id' => $this->mastodon->id, 'content_type' => ContentType::MastodonPost->value, 'meta' => ['visibility' => 'private']];
    $repurpose = Repurpose::factory()->create(['workspace_id' => $this->workspace->id, 'destinations' => [$destination]]);

    $this->migration->up();

    expect($repurpose->refresh()->destinations)->toEqual([$destination]);
});

test('a mastodon post or destination stored with a visibility mastodon posts cannot take becomes public', function (string $stored): void {
    $post = Post::factory()->forAccount($this->mastodon)->create([
        'user_id' => $this->workspace->user_id,
        'status' => PostStatus::Scheduled,
        'meta' => ['visibility' => $stored],
    ]);
    $repurpose = Repurpose::factory()->create([
        'workspace_id' => $this->workspace->id,
        'destinations' => [['social_account_id' => $this->mastodon->id, 'content_type' => ContentType::MastodonPost->value, 'meta' => ['visibility' => $stored]]],
    ]);

    $this->migration->up();

    expect($post->refresh()->meta)->toEqual(['visibility' => 'public'])
        ->and(data_get($repurpose->refresh()->destinations, '0.meta'))->toEqual(['visibility' => 'public']);
})->with(['direct', 'PUBLIC', 'followers']);
