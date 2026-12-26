<?php

declare(strict_types=1);

use App\Console\Commands\ProcessScheduledPosts;
use App\Console\Commands\RecoverStuckPosts;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\Status as PostStatus;
use App\Enums\SocialAccount\Platform;
use App\Events\PostStatusUpdated;
use App\Jobs\PublishToSocialPlatform;
use App\Models\Post;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Http::preventStrayRequests();

    $this->owner = workspaceOwner();
    $this->workspace = $this->owner->currentWorkspace;
    $this->owner->account->update(['trial_ends_at' => now()->addWeek()]);
    $this->member = workspaceMember($this->workspace);
    $this->channel = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::LinkedIn]);
    $this->draft = Post::factory()->forAccount($this->channel)->create([
        'user_id' => $this->member->id,
        'content' => 'A caption',
        'status' => PostStatus::Draft,
        'scheduled_at' => null,
    ]);

    $this->owner->forceFill(['blocked_at' => now(), 'blocked_reason' => 'Spam'])->save();
});

test('publishing now by another member waits while the account owner is blocked', function (): void {
    $this->actingAs($this->member)
        ->put(route('app.posts.schedule.update', $this->draft), ['action' => 'publish_now'])
        ->assertSessionHasNoErrors();

    $post = $this->draft->fresh();

    expect($post->status)->toBe(PostStatus::Scheduled)
        ->and($post->publish_status)->toBe(PublishStatus::Pending)
        ->and($post->scheduled_at)->not->toBeNull();
    Http::assertNothingSent();
});

test('publishing now through the API waits while the account owner is blocked', function (): void {
    $token = passportToken(workspaceMember($this->workspace, 'admin'), $this->workspace);

    $this->withHeaders(['Authorization' => "Bearer {$token}"])
        ->putJson(route('api.posts.update', $this->draft), ['status' => 'publishing'])
        ->assertOk();

    expect($this->draft->fresh()->status)->toBe(PostStatus::Scheduled);
    Http::assertNothingSent();
});

test('a post left waiting for a blocked owner publishes through the scheduler once unblocked', function (): void {
    Queue::fake();
    $this->draft->forceFill(['status' => PostStatus::Publishing, 'scheduled_at' => now()])->save();

    (new PublishToSocialPlatform($this->draft->fresh()))->handle();

    expect($this->draft->fresh()->status)->toBe(PostStatus::Scheduled);

    $this->owner->forceFill(['blocked_at' => null, 'blocked_reason' => null])->save();
    $this->artisan(ProcessScheduledPosts::class)->assertSuccessful();

    expect($this->draft->fresh()->status)->toBe(PostStatus::Publishing);
});

test('a limit retry waits while the account owner is blocked', function (): void {
    Queue::fake();
    $this->draft->forceFill(['status' => PostStatus::Publishing, 'scheduled_at' => now()->subHour()])->save();
    $this->draft->writePublication(['publish_status' => PublishStatus::Retrying, 'retry_at' => now()->subMinute()]);

    expect(Post::query()->dueForLimitRetry()->exists())->toBeFalse();

    $this->artisan(ProcessScheduledPosts::class)->assertSuccessful();

    Queue::assertNotPushed(PublishToSocialPlatform::class);

    $this->owner->forceFill(['blocked_at' => null])->save();

    expect(Post::query()->dueForLimitRetry()->whereKey($this->draft->id)->exists())->toBeTrue();
});

test('a limit retry held for a blocked owner never times out in the stuck-post recovery', function (): void {
    $this->travel(-2)->hours();
    $this->draft->forceFill(['status' => PostStatus::Publishing, 'scheduled_at' => now()])->save();
    $this->draft->writePublication(['publish_status' => PublishStatus::Retrying, 'retry_at' => now()]);
    $this->travelBack();

    $this->artisan(RecoverStuckPosts::class)->assertSuccessful();

    expect($this->draft->fresh())
        ->status->toBe(PostStatus::Publishing)
        ->publish_status->toBe(PublishStatus::Retrying);
});

test('a publish attempt of a limit retry that is due waits again while the account owner is blocked', function (): void {
    $this->freezeSecond();
    $this->draft->forceFill(['status' => PostStatus::Publishing, 'scheduled_at' => now()->subHour()])->save();
    $this->draft->writePublication(['publish_status' => PublishStatus::Retrying, 'retry_at' => now()->subMinute()]);

    (new PublishToSocialPlatform($this->draft->fresh()))->handle();

    $post = $this->draft->fresh();

    expect($post->publish_status)->toBe(PublishStatus::Retrying)
        ->and($post->status)->toBe(PostStatus::Publishing)
        ->and($post->retry_at->equalTo(now()))->toBeTrue();
    Http::assertNothingSent();
});

test('a publish attempt that waits for a blocked owner broadcasts the post\'s status to the open pages', function (): void {
    Event::fake([PostStatusUpdated::class]);
    $this->draft->forceFill(['status' => PostStatus::Publishing, 'scheduled_at' => now()])->save();

    (new PublishToSocialPlatform($this->draft->fresh()))->handle();

    Event::assertDispatched(PostStatusUpdated::class, fn (PostStatusUpdated $event): bool => $event->post->is($this->draft)
        && $event->post->status === PostStatus::Scheduled);
});
