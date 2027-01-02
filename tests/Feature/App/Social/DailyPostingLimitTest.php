<?php

declare(strict_types=1);

use App\Enums\Post\DailyLimit;
use App\Enums\Post\PublishStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Social\DailyPostingLimit;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use Carbon\CarbonInterface;

beforeEach(function (): void {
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

function dailyLimitPartlySentPost(SocialAccount $account, CarbonInterface $at, array $errorContext = [], array $meta = []): Post
{
    $post = Post::factory()->forAccount($account)->failed()->create(['meta' => $meta]);
    $post->forceFill(['error_context' => $errorContext, 'publication_updated_at' => $at])->save();

    return $post;
}

function dailyLimitCandidate(SocialAccount $account, ?ContentType $type = null): Post
{
    return Post::factory()->forAccount($account, $type)->scheduled()->create();
}

test('weight counts thread replies only on X, Bluesky and Mastodon', function (Platform $platform, int $weight): void {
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

test('weight of a post without replies is one', function (): void {
    expect(DailyPostingLimit::weight(Platform::X, []))->toBe(1);
});

test('a TikTok post fits at 14 sent and exceeds at 15', function (): void {
    $account = SocialAccount::factory()->tiktok()->create();
    $post = dailyLimitCandidate($account);

    dailyLimitCountedPosts($account, 14);
    expect(DailyPostingLimit::reachedBy($post))->toBeNull();

    dailyLimitCountedPosts($account, 1);
    expect(DailyPostingLimit::reachedBy($post))->toBe(DailyLimit::Channel);
    expect(DailyPostingLimit::limitFor($post, DailyLimit::Channel))->toBe(15);
});

test('scheduled posts never count', function (): void {
    $account = SocialAccount::factory()->tiktok()->create();
    Post::factory()->count(15)->forAccount($account)->scheduled()->create();

    expect(DailyPostingLimit::reachedBy(dailyLimitCandidate($account)))->toBeNull();
});

test('the window is half-open', function (): void {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    $post = dailyLimitCandidate($account);

    $sent = dailyLimitCountedPost($account, now()->subDay());
    expect(DailyPostingLimit::reachedBy($post))->toBeNull();

    $sent->forceFill(['submitted_at' => now()->subDay()->addSecond(), 'published_at' => now()->subDay()->addSecond()])->save();
    expect(DailyPostingLimit::reachedBy($post))->toBe(DailyLimit::Channel);
});

test('failed posts that never went out, drafts and imported posts never count', function (): void {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    $post = dailyLimitCandidate($account);

    dailyLimitPartlySentPost($account, now()->subHour());
    Post::factory()->forAccount($account)->draft()->create();
    Post::factory()->forAccount($account)->imported()->create(['published_at' => now()->subHour()]);

    expect(DailyPostingLimit::reachedBy($post))->toBeNull();
});

test('a thread that failed after its root went out counts its live posts', function (Platform $platform): void {
    $account = SocialAccount::factory()->create(['platform' => $platform]);
    $post = dailyLimitCandidate($account);
    dailyLimitPartlySentPost($account, now()->subHour(), [
        ThreadProgress::KEY => [['hash' => 'root', 'id' => 'root-id'], ['hash' => 'reply', 'id' => 'reply-id']],
    ], ['thread_replies' => [['text' => 'a', 'media' => []], ['text' => 'b', 'media' => []]]]);

    config()->set("trypost.platforms.{$platform->value}.daily_post_limit", 3);
    expect(DailyPostingLimit::reachedBy($post))->toBeNull();

    config()->set("trypost.platforms.{$platform->value}.daily_post_limit", 2);
    expect(DailyPostingLimit::reachedBy($post))->toBe(DailyLimit::Channel);
})->with([Platform::X, Platform::Bluesky, Platform::Mastodon]);

test('an Instagram post that went out before its first comment was refused counts', function (): void {
    config()->set('trypost.platforms.instagram.daily_post_limit', 1);
    $account = SocialAccount::factory()->instagram()->create();
    $post = dailyLimitCandidate($account);
    dailyLimitPartlySentPost($account, now()->subHour(), [
        ThreadProgress::KEY => [['hash' => 'root', 'id' => 'media-id']],
    ], ['thread_replies' => [['text' => 'first comment', 'media' => []]]]);

    expect(DailyPostingLimit::reachedBy($post))->toBe(DailyLimit::Channel);
});

test('a failed post whose request may have reached the network counts as one', function (Platform $platform, array $errorContext): void {
    config()->set("trypost.platforms.{$platform->value}.daily_post_limit", 2);
    $account = SocialAccount::factory()->create(['platform' => $platform]);
    $post = dailyLimitCandidate($account);
    dailyLimitPartlySentPost($account, now()->subHour(), $errorContext, ['thread_replies' => [['text' => 'a', 'media' => []], ['text' => 'b', 'media' => []]]]);

    expect(DailyPostingLimit::reachedBy($post))->toBeNull();

    dailyLimitCountedPost($account, now()->subHour());
    expect(DailyPostingLimit::reachedBy($post))->toBe(DailyLimit::Channel);
})->with([
    'a TikTok publish TikTok accepted' => [Platform::TikTok, [PublishCheckpoint::TIKTOK_PUBLISH_ID => 'publish-1']],
    'an X root whose create went unanswered' => [Platform::X, [PublishCheckpoint::X_CREATE_PENDING => ['segment' => 0, 'hash' => 'root', 'key' => 'x-post:key:0']]],
    'an Instagram container whose publish went unanswered' => [Platform::Instagram, [PublishCheckpoint::INSTAGRAM_WORKFLOW => ['stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container-1', PublishCheckpoint::PUBLISH_SENT => true]]],
    'a Threads container whose publish went unanswered' => [Platform::Threads, [PublishCheckpoint::THREADS_WORKFLOW => ['segment' => 'segment-key', 'stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container-1', PublishCheckpoint::PUBLISH_SENT => true]]],
    'an Instagram container written before the publish mark' => [Platform::Instagram, [PublishCheckpoint::INSTAGRAM_WORKFLOW => ['stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container-1']]],
    'a Threads container written before the publish mark' => [Platform::Threads, [PublishCheckpoint::THREADS_WORKFLOW => ['segment' => 'segment-key', 'stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container-1']]],
]);

test('a failed post known not to have reached the network does not count', function (Platform $platform, array $errorContext): void {
    config()->set("trypost.platforms.{$platform->value}.daily_post_limit", 2);
    $account = SocialAccount::factory()->create(['platform' => $platform]);
    $post = dailyLimitCandidate($account);
    dailyLimitPartlySentPost($account, now()->subHour(), $errorContext);
    dailyLimitCountedPost($account, now()->subHour());

    expect(DailyPostingLimit::reachedBy($post))->toBeNull();
})->with([
    'an Instagram container' => [Platform::Instagram, [PublishCheckpoint::INSTAGRAM_WORKFLOW => ['stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container-1', PublishCheckpoint::PUBLISH_SENT => false]]],
    'a Threads container' => [Platform::Threads, [PublishCheckpoint::THREADS_WORKFLOW => ['segment' => 'segment-key', 'stage' => PublishCheckpoint::WORKFLOW_FINAL_CONTAINER, 'container_id' => 'container-1', PublishCheckpoint::PUBLISH_SENT => false]]],
    'an X root an operator confirmed missing on X' => [Platform::X, [PublishCheckpoint::X_CREATE_PENDING => ['segment' => 0, 'hash' => 'root', 'key' => 'x-post:key:0', 'confirmed_missing' => true]]],
]);

test('a sent post counts at published_at before a later write on its publication', function (): void {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    $post = dailyLimitCandidate($account);
    $sent = Post::factory()->forAccount($account)->deletedOnNetwork()->create();

    $sent->forceFill(['submitted_at' => null, 'published_at' => now()->subHours(30), 'publication_updated_at' => now()->subHour()])->save();
    expect(DailyPostingLimit::reachedBy($post))->toBeNull();

    $sent->forceFill(['published_at' => now()->subHour(), 'publication_updated_at' => now()->subHours(30)])->save();
    expect(DailyPostingLimit::reachedBy($post))->toBe(DailyLimit::Channel);
});

test('a Google Business post waiting in review counts', function (): void {
    config()->set('trypost.platforms.google_business.daily_post_limit', 1);
    $account = SocialAccount::factory()->googleBusiness()->create();
    $post = dailyLimitCandidate($account);
    Post::factory()->forAccount($account)->pendingReview()->create(['submitted_at' => now()->subHour()]);

    expect(DailyPostingLimit::reachedBy($post))->toBe(DailyLimit::Channel);
});

test('a post publishing for exactly the in-flight hour still counts', function (): void {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    $post = dailyLimitCandidate($account);
    $publishing = Post::factory()->forAccount($account)->publishing()->create();

    $publishing->forceFill(['publication_updated_at' => now()->subHour()])->save();
    expect(DailyPostingLimit::reachedBy($post))->toBe(DailyLimit::Channel);

    $publishing->forceFill(['publication_updated_at' => now()->subHour()->subSecond()])->save();
    expect(DailyPostingLimit::reachedBy($post))->toBeNull();
});

test('a Google Business post refused in review counts at submitted_at', function (): void {
    config()->set('trypost.platforms.google_business.daily_post_limit', 1);
    $account = SocialAccount::factory()->googleBusiness()->create();
    $post = dailyLimitCandidate($account);
    $rejected = Post::factory()->forAccount($account)->failed()->create();
    $rejected->writePublication(['publish_status' => PublishStatus::Rejected, 'submitted_at' => now()->subHours(30), 'platform_post_id' => 'local-post']);

    expect(DailyPostingLimit::reachedBy($post))->toBeNull();

    $rejected->writePublication(['submitted_at' => now()->subHour()]);
    expect(DailyPostingLimit::reachedBy($post))->toBe(DailyLimit::Channel);
});

test('a post that failed after it went out counts only inside the window', function (): void {
    config()->set('trypost.platforms.x.daily_post_limit', 1);
    $account = SocialAccount::factory()->x()->create();
    $post = dailyLimitCandidate($account);
    $failed = dailyLimitPartlySentPost($account, now()->subHour(), [ThreadProgress::KEY => [['hash' => 'root', 'id' => 'root-id']]]);

    $failed->forceFill(['publication_updated_at' => now()->subDay()])->save();
    expect(DailyPostingLimit::reachedBy($post))->toBeNull();

    $failed->forceFill(['publication_updated_at' => now()->subDay()->addSecond()])->save();
    expect(DailyPostingLimit::reachedBy($post))->toBe(DailyLimit::Channel);
});

test('a reviewed post counts at submitted_at', function (): void {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    Post::factory()->forAccount($account)->pendingReview()->create([
        'submitted_at' => now()->subHours(30),
        'published_at' => now()->subHour(),
    ]);

    expect(DailyPostingLimit::reachedBy(dailyLimitCandidate($account)))->toBeNull();
});

test('a post without submitted_at counts at published_at', function (): void {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    dailyLimitCountedPost($account, now()->subHour(), ['submitted_at' => null]);

    expect(DailyPostingLimit::reachedBy(dailyLimitCandidate($account)))->toBe(DailyLimit::Channel);
});

test('posts publishing in the last hour count, stuck ones do not', function (): void {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    $post = dailyLimitCandidate($account);

    $stuck = Post::factory()->forAccount($account)->publishing()->create();
    $stuck->forceFill(['publication_updated_at' => now()->subHours(2)])->save();
    expect(DailyPostingLimit::reachedBy($post))->toBeNull();

    $stuck->forceFill(['publication_updated_at' => now()->subMinutes(30)])->save();
    expect(DailyPostingLimit::reachedBy($post))->toBe(DailyLimit::Channel);
});

test('a post retrying after its daily limit check counts, one retrying before it does not', function (): void {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    $post = dailyLimitCandidate($account);
    $retrying = Post::factory()->forAccount($account)->publishing()->create();

    $retrying->writePublication(['publish_status' => PublishStatus::Retrying, 'error_context' => ['retry_count' => 1]]);
    expect(DailyPostingLimit::reachedBy($post))->toBeNull();

    $retrying->writePublication(['error_context' => ['retry_count' => 1, PublishCheckpoint::DAILY_LIMIT_CHECKED_AT => now()->subHours(3)->toIso8601String()]]);
    expect(DailyPostingLimit::reachedBy($post))->toBe(DailyLimit::Channel);
});

test('the post being published never counts itself', function (): void {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    $post = dailyLimitCountedPost($account, now()->subHour());

    expect(DailyPostingLimit::reachedBy($post))->toBeNull();
});

test('thread replies add weight', function (): void {
    config()->set('trypost.platforms.x.daily_post_limit', 3);
    $account = SocialAccount::factory()->x()->create();
    dailyLimitCountedPost($account, now()->subHour(), ['meta' => ['thread_replies' => [['text' => 'a', 'media' => []], ['text' => 'b', 'media' => []]]]]);

    expect(DailyPostingLimit::reachedBy(dailyLimitCandidate($account)))->toBe(DailyLimit::Channel);
});

test('Facebook reels have their own limit', function (): void {
    $account = SocialAccount::factory()->facebook()->create();
    dailyLimitCountedPosts($account, 30, now()->subHour());
    foreach (Post::query()->get() as $row) {
        $row->forceFill(['content_type' => ContentType::FacebookReel])->save();
    }

    expect(DailyPostingLimit::reachedBy(dailyLimitCandidate($account, ContentType::FacebookReel)))->toBe(DailyLimit::FacebookReels);
    expect(DailyPostingLimit::limitFor(dailyLimitCandidate($account, ContentType::FacebookReel), DailyLimit::FacebookReels))->toBe(30);
    expect(DailyPostingLimit::reachedBy(dailyLimitCandidate($account, ContentType::FacebookPost)))->toBeNull();
});

test('another channel of the workspace never counts', function (): void {
    config()->set('trypost.platforms.tiktok.daily_post_limit', 1);
    $account = SocialAccount::factory()->tiktok()->create();
    $other = SocialAccount::factory()->tiktok()->create(['workspace_id' => $account->workspace_id]);
    dailyLimitCountedPost($other, now()->subHour());

    expect(DailyPostingLimit::reachedBy(dailyLimitCandidate($account)))->toBeNull();
});

test('feed posts never count toward the Facebook reel limit', function (): void {
    $account = SocialAccount::factory()->facebook()->create();
    Post::factory()->count(29)->forAccount($account, ContentType::FacebookReel)->published()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);
    Post::factory()->count(4)->forAccount($account, ContentType::FacebookPost)->published()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);

    expect(DailyPostingLimit::reachedBy(dailyLimitCandidate($account, ContentType::FacebookReel)))->toBeNull();

    Post::factory()->forAccount($account, ContentType::FacebookReel)->published()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);
    expect(DailyPostingLimit::reachedBy(dailyLimitCandidate($account, ContentType::FacebookReel)))->toBe(DailyLimit::FacebookReels);
});

test('a reel counts toward the channel limit before the reel limit', function (): void {
    config()->set('trypost.platforms.facebook.daily_reel_limit', 30);
    $account = SocialAccount::factory()->facebook()->create();
    Post::factory()->count(35)->forAccount($account, ContentType::FacebookPost)->published()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);

    expect(DailyPostingLimit::reachedBy(dailyLimitCandidate($account, ContentType::FacebookReel)))->toBe(DailyLimit::Channel);
});

test('the candidate weighs its own thread replies', function (): void {
    config()->set('trypost.platforms.x.daily_post_limit', 3);
    $account = SocialAccount::factory()->x()->create();
    dailyLimitCountedPost($account, now()->subHour());
    $reply = ['text' => 'a', 'media' => []];

    $twoReplies = Post::factory()->forAccount($account)->scheduled()->create(['meta' => ['thread_replies' => [$reply, $reply]]]);
    expect(DailyPostingLimit::reachedBy($twoReplies))->toBe(DailyLimit::Channel);

    $oneReply = Post::factory()->forAccount($account)->scheduled()->create(['meta' => ['thread_replies' => [$reply]]]);
    expect(DailyPostingLimit::reachedBy($oneReply))->toBeNull();
});

test('a thread longer than the limit fails on an empty channel', function (): void {
    config()->set('trypost.platforms.x.daily_post_limit', 2);
    $account = SocialAccount::factory()->x()->create();
    $reply = ['text' => 'a', 'media' => []];
    $thread = Post::factory()->forAccount($account)->scheduled()->create(['meta' => ['thread_replies' => [$reply, $reply]]]);

    expect(DailyPostingLimit::reachedBy($thread))->toBe(DailyLimit::Channel);
});

test('a post deleted on the network still counts', function (): void {
    $account = SocialAccount::factory()->tiktok()->create();
    dailyLimitCountedPosts($account, 14);
    dailyLimitCountedPost($account, now()->subHour(), ['publish_status' => PublishStatus::Deleted]);

    expect(DailyPostingLimit::reachedBy(dailyLimitCandidate($account)))->toBe(DailyLimit::Channel);
});
