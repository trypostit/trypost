<?php

declare(strict_types=1);

use App\Actions\Post\BuildPublishPageProps;
use App\Enums\Facebook\AiLabelFailure;
use App\Enums\Facebook\CoverFailure;
use App\Exceptions\Social\ErrorCategory;
use App\Http\Resources\App\PostCardResource;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceLabel;
use App\Services\Social\InstagramPublisher;
use App\Support\Social\FacebookAiLabel;
use App\Support\Social\FacebookCover;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->user->account_id, 'user_id' => $this->user->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->channel = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->actingAs($this->user);
});

/**
 * @return array<string, mixed>
 */
function postCardAsBefore(Post $post): array
{
    $card = [
        ...$post->toArray(),
        'failure' => $post->error_context === null ? null : [
            'category' => data_get($post->error_context, 'category'),
            'failed_at' => data_get($post->error_context, 'failed_at'),
        ],
        'youtube_thumbnail_warning' => null,
        'youtube_subtitles_warning' => false,
        'instagram_comment_skipped' => false,
        'facebook_cover_warning' => false,
        'facebook_ai_label_warning' => false,
    ];

    $card['user'] = $post->user === null ? null : [
        'id' => $post->user->id,
        'name' => $post->user->name,
        'photo_url' => $post->user->photo_url,
    ];

    return $card;
}

test('a card keeps the shape of the post with its channel, labels and a short author', function () {
    $label = WorkspaceLabel::factory()->create(['workspace_id' => $this->workspace->id]);
    $first = Post::factory()->forAccount($this->channel)->scheduled()->create(['user_id' => $this->user->id]);
    $second = Post::factory()->forAccount($this->channel)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => ['category' => ErrorCategory::Permission->value, 'failed_at' => now()->toIso8601String()],
    ]);
    $first->labels()->attach($label);

    $posts = Post::query()->whereKey([$first->id, $second->id])
        ->with(['socialAccount', 'user.avatarMedia', 'labels'])
        ->withCount(['notes', 'groupPosts'])
        ->orderBy('id')
        ->get();
    BuildPublishPageProps::decorate($posts);

    $cards = PostCardResource::cards($posts);

    expect($cards)->toEqual($posts->map(fn (Post $post): array => postCardAsBefore($post))->all())
        ->and(data_get($cards, '0.social_account.id'))->toBe($this->channel->id)
        ->and(data_get($cards, '1.social_account'))->toEqual(data_get($cards, '0.social_account'))
        ->and(data_get($cards, '0.user'))->toBe(['id' => $this->user->id, 'name' => $this->user->name, 'photo_url' => $this->user->photo_url])
        ->and(data_get($cards, '1.failure.category'))->toBe(ErrorCategory::Permission->value)
        ->and($posts->first()->getHidden())->not->toContain('user', 'socialAccount');
});

test('a card without its relations loaded leaves them out', function () {
    $post = Post::factory()->forAccount($this->channel)->draft()->create(['user_id' => $this->user->id]);

    $card = PostCardResource::make($post->fresh())->resolve();

    expect($card)->not->toHaveKeys(['social_account', 'user', 'labels'])
        ->and($card)->toEqual([...$post->fresh()->toArray(), 'failure' => null, 'youtube_thumbnail_warning' => null, 'youtube_subtitles_warning' => false, 'instagram_comment_skipped' => false, 'facebook_cover_warning' => false, 'facebook_ai_label_warning' => false]);
});

test('a rejected post keeps its failure when its context has no category', function () {
    $post = Post::factory()->forAccount($this->channel)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => ['provider_state' => 'REJECTED', 'youtube_thumbnail_warning' => 'forbidden'],
    ]);

    $card = PostCardResource::make($post->fresh())->resolve();

    expect($card['failure'])->toBe(['category' => null, 'failed_at' => null])
        ->and($card['youtube_thumbnail_warning'])->toBe('forbidden');
});

test('an instagram post published without its first comment shows the warning, not a failure', function () {
    $post = Post::factory()->forAccount($this->channel)->published()->create(['user_id' => $this->user->id]);
    $post->writePublication(['error_context' => [InstagramPublisher::COMMENT_SKIPPED => true]]);

    $card = PostCardResource::make($post->fresh())->resolve();

    expect($card['failure'])->toBeNull()
        ->and($card['instagram_comment_skipped'])->toBeTrue();
});

test('a facebook video published without its cover shows the warning, not a failure', function () {
    $post = Post::factory()->forAccount($this->channel)->published()->create(['user_id' => $this->user->id]);
    FacebookCover::recordWarning($post, FacebookCover::failure(CoverFailure::Refused));

    $card = PostCardResource::make($post->fresh())->resolve();

    expect($card['failure'])->toBeNull()
        ->and($card['facebook_cover_warning'])->toBeTrue();
});

test('a facebook post published without its AI label shows the warning, not a failure', function () {
    $post = Post::factory()->forAccount($this->channel)->published()->create(['user_id' => $this->user->id]);
    FacebookAiLabel::recordWarning($post, AiLabelFailure::Refused, ['category' => ErrorCategory::Permission->value]);

    $card = PostCardResource::make($post->fresh())->resolve();

    expect($card['failure'])->toBeNull()
        ->and($card['facebook_ai_label_warning'])->toBeTrue();
});

test('a failure category the app does not know reads as no category', function () {
    $post = Post::factory()->forAccount($this->channel)->failed()->create([
        'user_id' => $this->user->id,
        'error_context' => ['category' => 'review_unconfirmed', 'failed_at' => now()->toIso8601String()],
    ]);

    $card = PostCardResource::make($post->fresh())->resolve();

    expect(data_get($card, 'failure.category'))->toBeNull();
});
