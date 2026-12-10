<?php

declare(strict_types=1);

use App\Enums\Post\PublishStatus;
use App\Enums\Post\Status as PostStatus;
use App\Exceptions\Social\ErrorCategory;
use App\Jobs\PublishToSocialPlatform;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Wallet;
use App\Support\Social\ThreadProgress;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    config()->set('trypost.self_hosted', false);
    Queue::fake();

    $this->owner = workspaceOwner();
    subscribeAccount($this->owner->account);
    $this->workspace = $this->owner->currentWorkspace;
    $this->channel = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    $this->wallet = Wallet::factory()->withBalance(1_000_000)->create(['account_id' => $this->workspace->account_id]);
    $this->post = failedForBalance($this->channel, $this->owner);
});

function failedForBalance(SocialAccount $channel, $author, array $context = ['category' => 'insufficient_balance']): Post
{
    $post = Post::factory()->forAccount($channel)->scheduled()->create(['user_id' => $author->id, 'content' => '<p>Launch day</p>']);
    $post->forceFill([
        'status' => PostStatus::Failed,
        'publish_status' => PublishStatus::Failed,
        'error_message' => __('posts.errors.x_insufficient_balance'),
        'error_context' => $context,
    ])->save();

    return $post->fresh();
}

test('a post blocked for balance is queued again once the wallet covers it', function () {
    $this->actingAs($this->owner)
        ->post(route('app.posts.publish-again.store', $this->post))
        ->assertRedirect();

    $post = $this->post->fresh();

    expect($post->status)->toBe(PostStatus::Publishing)
        ->and($post->publish_status)->toBe(PublishStatus::Pending)
        ->and($post->error_message)->toBeNull()
        ->and($post->error_context)->toBeNull();

    Queue::assertPushed(PublishToSocialPlatform::class, 1);
});

test('the live segments of a thread survive publishing again', function () {
    $progress = [ThreadProgress::KEY => [['id' => 'tweet-1', 'hash' => 'abc']]];
    $post = failedForBalance($this->channel, $this->owner, ['category' => ErrorCategory::InsufficientBalance->value, ...$progress]);

    $this->actingAs($this->owner)->post(route('app.posts.publish-again.store', $post))->assertRedirect();

    expect(data_get($post->fresh()->error_context, ThreadProgress::KEY))->toBe($progress[ThreadProgress::KEY]);
});

test('a wallet that still cannot cover the post refuses with the balance message and queues nothing', function () {
    $this->wallet->forceFill(['balance_micros' => 1_000])->save();

    $this->actingAs($this->owner)
        ->postJson(route('app.posts.publish-again.store', $this->post))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['post'])
        ->assertJsonPath('errors.post.0', __('posts.errors.x_insufficient_balance'));

    expect($this->post->fresh()->status)->toBe(PostStatus::Failed);
    Queue::assertNotPushed(PublishToSocialPlatform::class);
    Queue::assertPushed(CheckWalletBalance::class);
});

test('a post that failed for another reason cannot be published again here', function () {
    $post = failedForBalance($this->channel, $this->owner, ['category' => ErrorCategory::Timeout->value]);

    $this->actingAs($this->owner)->post(route('app.posts.publish-again.store', $post))->assertForbidden();

    Queue::assertNotPushed(PublishToSocialPlatform::class);
});

test('a member who needs approval cannot publish again', function () {
    $member = workspaceMember($this->workspace, 'approval');

    $this->actingAs($member)->post(route('app.posts.publish-again.store', $this->post))->assertForbidden();

    Queue::assertNotPushed(PublishToSocialPlatform::class);
});

test('a member who publishes directly can publish again', function () {
    $member = workspaceMember($this->workspace, 'member');

    $this->actingAs($member)->post(route('app.posts.publish-again.store', $this->post))->assertRedirect();

    Queue::assertPushed(PublishToSocialPlatform::class, 1);
});

test('self-hosted has no publish again route', function () {
    config()->set('trypost.self_hosted', true);

    $this->actingAs($this->owner)->post(route('app.posts.publish-again.store', $this->post))->assertNotFound();
});

test('two clicks queue the publish once', function () {
    $this->actingAs($this->owner)->post(route('app.posts.publish-again.store', $this->post))->assertRedirect();
    $this->actingAs($this->owner)->postJson(route('app.posts.publish-again.store', $this->post))->assertForbidden();

    Queue::assertPushed(PublishToSocialPlatform::class, 1);
});

test('the cards say who can publish again', function () {
    $member = workspaceMember($this->workspace, 'approval');
    $other = failedForBalance($this->channel, $this->owner, ['category' => ErrorCategory::Timeout->value]);

    $this->actingAs($this->owner)->get(route('app.posts.index', ['tab' => 'sent']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 2)
                ->where('posts.data', fn ($posts) => collect($posts)->pluck('can_publish_again', 'id')->all() === [$this->post->id => true, $other->id => false] || collect($posts)->pluck('can_publish_again', 'id')->all() === [$other->id => false, $this->post->id => true])));

    $this->actingAs($member)->get(route('app.posts.index', ['tab' => 'sent']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('posts.data', fn ($posts) => collect($posts)->every(fn (array $post): bool => $post['can_publish_again'] === false))));
});
