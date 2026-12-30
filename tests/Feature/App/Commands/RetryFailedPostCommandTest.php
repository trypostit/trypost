<?php

declare(strict_types=1);

use App\Enums\Post\RetryOutcome;
use App\Enums\Post\Status as PostStatus;
use App\Exceptions\Social\ErrorCategory;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Jobs\PublishToSocialPlatform;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake([BootstrapAccountAnalytics::class, CollectAccountDailySnapshot::class]);
    Bus::fake([PublishToSocialPlatform::class]);

    $owner = workspaceOwner();
    $channel = SocialAccount::factory()->threads()->create(['workspace_id' => $owner->current_workspace_id]);
    $this->post = Post::factory()->forAccount($channel)->failed()->create(['user_id' => $owner->id]);
});

test('posts:retry queues a failed post once confirmed', function () {
    $this->artisan('posts:retry', ['post' => $this->post->id])
        ->expectsConfirmation('Queue a publish attempt for this post?', 'yes')
        ->expectsOutput('A publish attempt was queued.')
        ->assertSuccessful();

    expect($this->post->fresh()->status)->toBe(PostStatus::Publishing);
    Bus::assertDispatchedTimes(PublishToSocialPlatform::class, 1);
});

test('posts:retry leaves the post alone when the confirmation is declined', function () {
    $this->artisan('posts:retry', ['post' => $this->post->id])
        ->expectsConfirmation('Queue a publish attempt for this post?', 'no')
        ->assertSuccessful();

    expect($this->post->fresh()->status)->toBe(PostStatus::Failed);
    Bus::assertNotDispatched(PublishToSocialPlatform::class);
});

test('posts:retry refuses a post that is not a failure, and one that does not exist', function () {
    $this->post->forceFill(['status' => PostStatus::Draft])->save();

    $this->artisan('posts:retry', ['post' => $this->post->id])
        ->expectsOutput('Only a failed post with a channel can be retried.')
        ->assertFailed();

    $this->artisan('posts:retry', ['post' => '019ff9ae-068b-72bf-9f2e-0314ce7dc0e2'])
        ->expectsOutput('Post not found.')
        ->assertFailed();
});

test('posts:retry asks about the Instagram first comment and retries once it is confirmed missing', function () {
    $owner = workspaceOwner();
    $instagram = SocialAccount::factory()->instagram()->create(['workspace_id' => $owner->current_workspace_id]);
    $post = Post::factory()->forAccount($instagram)->failed()->create(['user_id' => $owner->id]);
    $post->forceFill(['error_context' => [
        ThreadProgress::KEY => [['hash' => 'root', 'id' => 'published-media']],
        PublishCheckpoint::INSTAGRAM_COMMENT_PENDING => true,
    ]])->save();

    $this->artisan('posts:retry', ['post' => $post->id])
        ->expectsConfirmation('Did you check Instagram and confirm the first comment is missing?', 'yes')
        ->expectsOutput('A publish attempt was queued.')
        ->assertSuccessful();

    Bus::assertDispatchedTimes(PublishToSocialPlatform::class, 1);
});

test('posts:retry asks whether an X post X never confirmed is missing before sending it again', function (string $answer, bool $retried) {
    $owner = workspaceOwner();
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $owner->current_workspace_id]);
    $post = Post::factory()->forAccount($x)->failed()->create(['user_id' => $owner->id]);
    $post->forceFill(['error_context' => [PublishCheckpoint::X_CREATE_PENDING => ['segment' => 0, 'hash' => 'root']]])->save();

    $this->artisan('posts:retry', ['post' => $post->id])
        ->expectsConfirmation('Did you check the profile on X and confirm the post is missing?', $answer)
        ->assertExitCode($retried ? 0 : 1);

    Bus::assertDispatchedTimes(PublishToSocialPlatform::class, $retried ? 1 : 0);
})->with([
    'confirmed missing' => ['yes', true],
    'not confirmed' => ['no', false],
]);

test('posts:retry asks about the Pin on Pinterest and retries once it is confirmed missing', function () {
    $owner = workspaceOwner();
    $pinterest = SocialAccount::factory()->pinterest()->create(['workspace_id' => $owner->current_workspace_id]);
    $post = Post::factory()->forAccount($pinterest)->failed()->create(['user_id' => $owner->id]);
    $post->forceFill(['error_context' => [PublishCheckpoint::PINTEREST_PIN_PENDING => true]])->save();

    $this->artisan('posts:retry', ['post' => $post->id])
        ->expectsConfirmation('Did you check the board on Pinterest and confirm the Pin is missing?', 'yes')
        ->expectsOutput('A publish attempt was queued.')
        ->assertSuccessful();

    Bus::assertDispatchedTimes(PublishToSocialPlatform::class, 1);
});

test('posts:retry fails when the Pin is not confirmed missing on Pinterest', function () {
    $owner = workspaceOwner();
    $pinterest = SocialAccount::factory()->pinterest()->create(['workspace_id' => $owner->current_workspace_id]);
    $post = Post::factory()->forAccount($pinterest)->failed()->create(['user_id' => $owner->id]);
    $post->forceFill(['error_context' => [PublishCheckpoint::PINTEREST_PIN_PENDING => true]])->save();

    $this->artisan('posts:retry', ['post' => $post->id])
        ->expectsConfirmation('Did you check the board on Pinterest and confirm the Pin is missing?', 'no')
        ->assertFailed();

    Bus::assertNotDispatched(PublishToSocialPlatform::class);
});

test('posts:retry refuses a post held by a block before asking anything', function () {
    $this->post->user->forceFill(['blocked_at' => now()])->save();

    $this->artisan('posts:retry', ['post' => $this->post->id])
        ->expectsOutput(RetryOutcome::HeldByBlock->message())
        ->assertFailed();

    Bus::assertNotDispatched(PublishToSocialPlatform::class);
});

test('posts:retry refuses an Instagram comment pending on a post that never went live, before asking', function () {
    $this->post->forceFill(['error_context' => [PublishCheckpoint::INSTAGRAM_COMMENT_PENDING => true]])->save();

    $this->artisan('posts:retry', ['post' => $this->post->id])
        ->expectsOutput(RetryOutcome::CommentPendingWithoutPost->message())
        ->assertFailed();
});

test('posts:retry shows what it will retry, and fails when the Instagram comment is not confirmed missing', function () {
    $this->post->forceFill(['error_message' => 'Rate limited', 'error_context' => [
        ThreadProgress::KEY => [['hash' => 'root', 'id' => 'published-media']],
        PublishCheckpoint::INSTAGRAM_COMMENT_PENDING => true,
    ]])->save();

    $this->artisan('posts:retry', ['post' => $this->post->id])
        ->expectsTable(['Post ID', 'Platform', 'Account', 'Last error', 'Mode'], [[$this->post->id, $this->post->platform->value, $this->post->display_username ?? '—', 'Rate limited', 'Resume']])
        ->expectsConfirmation('Did you check Instagram and confirm the first comment is missing?', 'no')
        ->assertFailed();

    Bus::assertNotDispatched(PublishToSocialPlatform::class);
});

test('posts:retry resumes a post refused for balance that holds only its uploaded X media', function (ErrorCategory $category, string $mode) {
    $channel = SocialAccount::factory()->x()->create(['workspace_id' => $this->post->workspace_id]);
    $post = Post::factory()->forAccount($channel)->failed()->create([
        'user_id' => $this->post->user_id,
        'error_message' => 'Refused',
        'error_context' => [
            'category' => $category->value,
            PublishCheckpoint::X_MEDIA => ['photo' => 'media-1'],
        ],
    ]);

    $this->artisan('posts:retry', ['post' => $post->id])
        ->expectsTable(['Post ID', 'Platform', 'Account', 'Last error', 'Mode'], [[$post->id, $post->platform->value, $post->display_username ?? '—', 'Refused', $mode]])
        ->expectsConfirmation('Queue a publish attempt for this post?', 'no');
})->with([
    'insufficient balance' => [ErrorCategory::InsufficientBalance, 'Resume'],
    'server error' => [ErrorCategory::ServerError, 'New'],
]);

test('posts:retry asks whether what LinkedIn never confirmed is missing', function (string $marker, string $question) {
    $this->post->forceFill(['error_context' => [
        ThreadProgress::KEY => [['hash' => 'root', 'id' => 'urn:li:share:1']],
        $marker => true,
    ]])->save();

    $this->artisan('posts:retry', ['post' => $this->post->id])
        ->expectsConfirmation($question, 'no')
        ->assertFailed();

    Bus::assertNotDispatched(PublishToSocialPlatform::class);
})->with([
    'post' => [PublishCheckpoint::LINKEDIN_POST_PENDING, 'Did you check the profile or Page on LinkedIn and confirm the post is missing?'],
    'comment' => [PublishCheckpoint::LINKEDIN_COMMENT_PENDING, 'Did you check the post on LinkedIn and confirm its comment is missing?'],
]);
