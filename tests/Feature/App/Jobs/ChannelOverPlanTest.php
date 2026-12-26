<?php

declare(strict_types=1);

use App\Enums\Plan\Slug;
use App\Enums\Post\PublishStatus;
use App\Exceptions\Social\ErrorCategory;
use App\Jobs\PublishToSocialPlatform;
use App\Models\Plan;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Social\LinkedInPublisher;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    config(['trypost.self_hosted' => false]);
    Mail::fake();
    Event::fake();

    $this->user = User::factory()->create();
    $this->user->account->update(['plan_id' => Plan::where('slug', Slug::Socials)->value('id')]);
    subscribeAccount($this->user->account);
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->user->account_id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));

    $this->channels = collect(range(1, 31))->map(fn (int $day): SocialAccount => SocialAccount::factory()->linkedin()->create([
        'workspace_id' => $this->workspace->id,
        'created_at' => now()->subDays(40 - $day),
    ]));
});

function overPlanPost(SocialAccount $channel): Post
{
    return Post::factory()->forAccount($channel)->scheduled()->create(['user_id' => test()->user->id]);
}

function expectLinkedInPublishes(int $times): void
{
    $publisher = Mockery::mock(LinkedInPublisher::class);
    $publisher->shouldReceive('publish')->times($times)->andReturn(['id' => 'post-1', 'url' => 'https://linkedin.com/post/1']);
    app()->instance(LinkedInPublisher::class, $publisher);
}

test('the 30 oldest channels of a legacy account above its plan still publish', function (): void {
    expectLinkedInPublishes(1);
    $post = overPlanPost($this->channels[29]);

    (new PublishToSocialPlatform($post))->handle();

    expect($post->refresh()->publish_status)->toBe(PublishStatus::Published);
});

test('a channel past the plan fails with a retryable reason', function (): void {
    expectLinkedInPublishes(0);
    $post = overPlanPost($this->channels[30]);

    (new PublishToSocialPlatform($post))->handle();

    $post->refresh();

    expect($post->publish_status)->toBe(PublishStatus::Failed)
        ->and($post->error_message)->toBe(__('posts.errors.channel_over_plan', ['limit' => 30]))
        ->and(ErrorCategory::tryFromContext($post->error_context))->toBe(ErrorCategory::ChannelOverPlan)
        ->and(ErrorCategory::ChannelOverPlan->isRetryableByUser())->toBeTrue();
});

test('moving to the per-channel plan lifts the guard', function (): void {
    expectLinkedInPublishes(1);
    $this->user->account->update(['plan_id' => Plan::where('slug', Slug::Channels)->value('id')]);
    $post = overPlanPost($this->channels[30]);

    (new PublishToSocialPlatform($post))->handle();

    expect($post->refresh()->publish_status)->toBe(PublishStatus::Published);
});

test('self-hosted never holds a channel back', function (): void {
    config(['trypost.self_hosted' => true]);
    expectLinkedInPublishes(1);
    $post = overPlanPost($this->channels[30]);

    (new PublishToSocialPlatform($post))->handle();

    expect($post->refresh()->publish_status)->toBe(PublishStatus::Published);
});

test('the owner retries a held-back post once the account moved', function (): void {
    $this->workspace->members()->updateExistingPivot($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
    $post = overPlanPost($this->channels[30]);
    expectLinkedInPublishes(0);
    (new PublishToSocialPlatform($post))->handle();

    $this->user->account->update(['plan_id' => Plan::where('slug', Slug::Channels)->value('id')]);
    Queue::fake([PublishToSocialPlatform::class]);

    $this->actingAs($this->user->fresh())
        ->post(route('app.posts.retry.store', $post))
        ->assertSessionHasNoErrors();

    expect($post->refresh()->publish_status)->toBe(PublishStatus::Pending);
    Queue::assertPushed(PublishToSocialPlatform::class);
});

test('retrying a held-back post before the account moves sends the owner to review and sends nothing', function (): void {
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
    $post = overPlanPost($this->channels[30]);
    expectLinkedInPublishes(0);
    (new PublishToSocialPlatform($post))->handle();
    Queue::fake([PublishToSocialPlatform::class]);

    $this->actingAs($this->user->fresh())
        ->post(route('app.posts.retry.store', $post))
        ->assertRedirect(route('app.billing.channels.review'));

    Queue::assertNotPushed(PublishToSocialPlatform::class);
    expect(ErrorCategory::tryFromContext($post->refresh()->error_context))->toBe(ErrorCategory::ChannelOverPlan);
});

test('a post past the plan that may already be on the network resumes instead of being held', function (): void {
    expectLinkedInPublishes(1);
    $post = overPlanPost($this->channels[30]);
    $post->writePublication(['error_context' => ['thread_progress' => [['id' => 'urn:li:share:1', 'hash' => 'root-hash']]]]);

    (new PublishToSocialPlatform($post->refresh()))->handle();

    expect(ErrorCategory::tryFromContext($post->refresh()->error_context))->not->toBe(ErrorCategory::ChannelOverPlan)
        ->and($post->publish_status)->toBe(PublishStatus::Published);
});

test('the channels a legacy plan covers are its oldest across every workspace of the account', function (): void {
    $second = Workspace::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->user->account_id]);
    $older = SocialAccount::factory()->linkedin()->create(['workspace_id' => $second->id, 'created_at' => now()->subDays(60)]);
    $newer = SocialAccount::factory()->linkedin()->create(['workspace_id' => $second->id, 'created_at' => now()]);
    expectLinkedInPublishes(1);
    $covered = overPlanPost($older);
    $held = overPlanPost($newer);

    (new PublishToSocialPlatform($covered))->handle();
    (new PublishToSocialPlatform($held))->handle();

    expect($covered->refresh()->publish_status)->toBe(PublishStatus::Published)
        ->and(ErrorCategory::tryFromContext($held->refresh()->error_context))->toBe(ErrorCategory::ChannelOverPlan)
        ->and($this->user->account->channelsWithinPlan())->not->toContain($this->channels[29]->id)
        ->and($this->user->account->channelsWithinPlan())->toContain($older->id);
});
