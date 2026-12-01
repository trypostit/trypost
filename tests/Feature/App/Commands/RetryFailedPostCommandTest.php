<?php

declare(strict_types=1);

use App\Enums\Post\Status as PostStatus;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\Analytics\CollectAccountDailySnapshot;
use App\Jobs\PublishToSocialPlatform;
use App\Models\Post;
use App\Models\SocialAccount;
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
