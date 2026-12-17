<?php

declare(strict_types=1);

use App\Enums\Post\DailyLimit;
use App\Enums\Post\PublishStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Jobs\PublishToSocialPlatform;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Workspace;
use App\Support\Social\DailyPostingLimit;
use Carbon\CarbonInterface;

beforeEach(function () {
    $this->travelTo(now()->startOfMinute());
});

function dailyLimitCountedPost(SocialAccount $account, CarbonInterface $at, array $attributes = []): Post
{
    return Post::factory()->forAccount($account)->published()->create([
        'submitted_at' => $at,
        'published_at' => $at,
        ...$attributes,
    ]);
}

function dailyLimitCountedPosts(SocialAccount $account, int $count, ?CarbonInterface $at = null): void
{
    foreach (range(1, $count) as $ignored) {
        dailyLimitCountedPost($account, $at ?? now()->subHour());
    }
}

function dailyLimitCandidate(SocialAccount $account, ?ContentType $type = null): Post
{
    return Post::factory()->forAccount($account, $type)->scheduled()->create();
}

test('weight counts thread replies only on X, Bluesky and Mastodon', function (Platform $platform, int $weight) {
    $meta = ['thread_replies' => [['text' => 'a', 'media' => []], ['text' => 'b', 'media' => []]]];

    expect(DailyPostingLimit::weight($platform, $meta))->toBe($weight);
})->with([
    [Platform::X, 3],
    [Platform::Bluesky, 3],
    [Platform::Mastodon, 3],
    [Platform::LinkedIn, 1],
    [Platform::Threads, 1],
    [Platform::Instagram, 1],
]);

test('weight of a post without replies is one', function () {
    expect(DailyPostingLimit::weight(Platform::X, []))->toBe(1);
});

test('a TikTok post fits at 14 sent and exceeds at 15', function () {
    $account = SocialAccount::factory()->tiktok()->create();
    $post = dailyLimitCandidate($account);

    dailyLimitCountedPosts($account, 14);
    expect(DailyPostingLimit::exceededBy($post))->toBeNull();

    dailyLimitCountedPosts($account, 1);
    expect(DailyPostingLimit::exceededBy($post))->toBe(DailyLimit::Channel);
    expect(DailyPostingLimit::limitFor($post, DailyLimit::Channel))->toBe(15);
});

test('scheduled posts never count', function () {
    $account = SocialAccount::factory()->tiktok()->create();
    Post::factory()->count(15)->forAccount($account)->scheduled()->create();

    expect(DailyPostingLimit::exceededBy(dailyLimitCandidate($account)))->toBeNull();
});

test('the window is half-open', function () {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    $post = dailyLimitCandidate($account);

    $sent = dailyLimitCountedPost($account, now()->subDay());
    expect(DailyPostingLimit::exceededBy($post))->toBeNull();

    $sent->forceFill(['submitted_at' => now()->subDay()->addSecond(), 'published_at' => now()->subDay()->addSecond()])->save();
    expect(DailyPostingLimit::exceededBy($post))->toBe(DailyLimit::Channel);
});

test('failed, rejected, drafts and imported posts never count', function () {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    $post = dailyLimitCandidate($account);

    Post::factory()->forAccount($account)->failed()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);
    Post::factory()->forAccount($account)->published()->create(['publish_status' => PublishStatus::Rejected, 'submitted_at' => now()->subHour()]);
    Post::factory()->forAccount($account)->draft()->create();
    Post::factory()->forAccount($account)->imported()->create(['published_at' => now()->subHour()]);

    expect(DailyPostingLimit::exceededBy($post))->toBeNull();
});

test('a reviewed post counts at submitted_at', function () {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    Post::factory()->forAccount($account)->pendingReview()->create([
        'submitted_at' => now()->subHours(30),
        'published_at' => now()->subHour(),
    ]);

    expect(DailyPostingLimit::exceededBy(dailyLimitCandidate($account)))->toBeNull();
});

test('a post without submitted_at counts at published_at', function () {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    dailyLimitCountedPost($account, now()->subHour(), ['submitted_at' => null]);

    expect(DailyPostingLimit::exceededBy(dailyLimitCandidate($account)))->toBe(DailyLimit::Channel);
});

test('posts publishing in the last hour count, stuck ones do not', function () {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    $post = dailyLimitCandidate($account);

    $stuck = Post::factory()->forAccount($account)->publishing()->create();
    $stuck->forceFill(['publication_updated_at' => now()->subHours(2)])->save();
    expect(DailyPostingLimit::exceededBy($post))->toBeNull();

    $stuck->forceFill(['publication_updated_at' => now()->subMinutes(30)])->save();
    expect(DailyPostingLimit::exceededBy($post))->toBe(DailyLimit::Channel);
});

test('a post retrying after it passed the check counts, one retrying before it does not', function () {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    $post = dailyLimitCandidate($account);
    $retrying = Post::factory()->forAccount($account)->publishing()->create();

    $retrying->writePublication(['publish_status' => PublishStatus::Retrying, 'error_context' => ['retry_count' => 1]]);
    expect(DailyPostingLimit::exceededBy($post))->toBeNull();

    $retrying->writePublication(['error_context' => ['retry_count' => 1, PublishToSocialPlatform::DAILY_LIMIT_PASSED_KEY => now()->subHours(3)->toIso8601String()]]);
    expect(DailyPostingLimit::exceededBy($post))->toBe(DailyLimit::Channel);
});

test('the post being published never counts itself', function () {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    $post = dailyLimitCountedPost($account, now()->subHour());

    expect(DailyPostingLimit::exceededBy($post))->toBeNull();
});

test('thread replies add weight', function () {
    config()->set('trypost.platforms.x.daily_post_limit', 3);
    $account = SocialAccount::factory()->x()->create();
    dailyLimitCountedPost($account, now()->subHour(), ['meta' => ['thread_replies' => [['text' => 'a', 'media' => []], ['text' => 'b', 'media' => []]]]]);

    expect(DailyPostingLimit::exceededBy(dailyLimitCandidate($account)))->toBe(DailyLimit::Channel);
});

test('Facebook reels have their own limit', function () {
    $account = SocialAccount::factory()->facebook()->create();
    dailyLimitCountedPosts($account, 30, now()->subHour());
    foreach (Post::query()->get() as $row) {
        $row->forceFill(['content_type' => ContentType::FacebookReel])->save();
    }

    expect(DailyPostingLimit::exceededBy(dailyLimitCandidate($account, ContentType::FacebookReel)))->toBe(DailyLimit::FacebookReels);
    expect(DailyPostingLimit::limitFor(dailyLimitCandidate($account, ContentType::FacebookReel), DailyLimit::FacebookReels))->toBe(30);
    expect(DailyPostingLimit::exceededBy(dailyLimitCandidate($account, ContentType::FacebookPost)))->toBeNull();
});

test('the YouTube app limit counts every workspace', function () {
    config()->set('trypost.platforms.youtube.daily_post_limit', 100);
    $account = SocialAccount::factory()->youtube()->create();
    $other = SocialAccount::factory()->youtube()->create(['workspace_id' => Workspace::factory()->create()->id]);
    dailyLimitCountedPosts($other, 6);

    expect(DailyPostingLimit::exceededBy(dailyLimitCandidate($account)))->toBe(DailyLimit::YouTubeApp);
    expect(DailyPostingLimit::limitFor(dailyLimitCandidate($account), DailyLimit::YouTubeApp))->toBe(6);
    expect(DailyPostingLimit::youtubeAppLimit())->toBe(6);
});

test('a null limit never exceeds', function () {
    config()->set('trypost.platforms.tiktok.daily_post_limit', null);
    $account = SocialAccount::factory()->tiktok()->create();
    dailyLimitCountedPosts($account, 20);

    expect(DailyPostingLimit::exceededBy(dailyLimitCandidate($account)))->toBeNull();
});
