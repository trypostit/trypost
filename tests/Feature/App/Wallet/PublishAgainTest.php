<?php

declare(strict_types=1);

use App\Actions\Post\PublishAgainAfterTopUp;
use App\Actions\Post\RetryFailedPost;
use App\Actions\Wallet\ChargeWallet;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\RetryOutcome;
use App\Enums\Post\Status as PostStatus;
use App\Exceptions\Social\ErrorCategory;
use App\Jobs\PublishToSocialPlatform;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Workspace;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    Queue::fake();

    $this->owner = workspaceOwner();
    subscribeAccount($this->owner->account);
    $this->workspace = $this->owner->currentWorkspace;
    $this->channel = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    $this->wallet = Wallet::factory()->withBalance(1_000_000)->create(['account_id' => $this->workspace->account_id]);
    $this->post = blockedXPostBy($this->channel, $this->owner);
});

function blockedXPostBy(SocialAccount $channel, User $author, array $attributes = []): Post
{
    return Post::factory()->forAccount($channel)->scheduled()->blockedForBalance()->create(['user_id' => $author->id, 'content' => '<p>Launch day</p>', ...$attributes]);
}

function xPostFailedOnTimeout(SocialAccount $channel, User $author): Post
{
    return Post::factory()->forAccount($channel)->scheduled()->failed()->create(['user_id' => $author->id, 'error_context' => ['category' => ErrorCategory::Timeout->value]]);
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

test('publishing again a post of another workspace is not found', function () {
    $stranger = workspaceOwner();
    subscribeAccount($stranger->account);

    $this->actingAs($stranger)
        ->post(route('app.posts.publish-again.store', $this->post))
        ->assertNotFound();

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Failed);
    Queue::assertNotPushed(PublishToSocialPlatform::class);
});

test('publishing again a post of another workspace of the same account is not found for a member outside it', function () {
    $otherWorkspace = Workspace::factory()->create(['account_id' => $this->workspace->account_id, 'user_id' => $this->owner->id]);
    $post = blockedXPostBy(SocialAccount::factory()->x()->create(['workspace_id' => $otherWorkspace->id]), $this->owner);
    $member = workspaceMember($this->workspace, 'member');

    $this->actingAs($member)
        ->post(route('app.posts.publish-again.store', $post))
        ->assertNotFound();

    expect($post->fresh()->publish_status)->toBe(PublishStatus::Failed);
    Queue::assertNotPushed(PublishToSocialPlatform::class);
});

test('the live segments of a thread survive publishing again', function () {
    $progress = [ThreadProgress::KEY => [['id' => 'tweet-1', 'hash' => 'abc']]];
    $post = blockedXPostBy($this->channel, $this->owner, ['error_context' => ['category' => ErrorCategory::InsufficientBalance->value, ...$progress]]);

    $this->actingAs($this->owner)->post(route('app.posts.publish-again.store', $post))->assertRedirect();

    expect(data_get($post->fresh()->error_context, ThreadProgress::KEY))->toBe($progress[ThreadProgress::KEY]);
});

test('a wallet that still cannot cover the post refuses with the balance message and queues nothing', function () {
    $this->wallet->forceFill(['balance_micros' => 1_000])->save();

    $this->actingAs($this->owner)
        ->postJson(route('app.posts.publish-again.store', $this->post))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['post'])
        ->assertJsonPath('errors.post.0', __('posts.errors.x.insufficient_balance'));

    expect($this->post->fresh()->status)->toBe(PostStatus::Failed);
    Queue::assertNotPushed(PublishToSocialPlatform::class);
    Queue::assertPushed(CheckWalletBalance::class);
});

test('a post that failed for another reason cannot be published again here', function () {
    $post = xPostFailedOnTimeout($this->channel, $this->owner);

    $this->actingAs($this->owner)
        ->post(route('app.posts.publish-again.store', $post))
        ->assertRedirect()
        ->assertSessionHasErrors(['post' => __('posts.errors.publish_again_unavailable')]);

    Queue::assertNotPushed(PublishToSocialPlatform::class);
});

test('publishing again a post that is no longer failed explains why', function () {
    $this->post->forceFill(['status' => PostStatus::Publishing, 'publish_status' => PublishStatus::Pending])->save();

    $this->actingAs($this->owner)
        ->post(route('app.posts.publish-again.store', $this->post))
        ->assertRedirect()
        ->assertSessionHasErrors(['post' => __('posts.errors.publish_again_unavailable')]);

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
    $this->actingAs($this->owner)
        ->postJson(route('app.posts.publish-again.store', $this->post))
        ->assertUnprocessable()
        ->assertJsonPath('errors.post.0', __('posts.errors.publish_again_unavailable'));

    Queue::assertPushed(PublishToSocialPlatform::class, 1);
});

test('the cards say who can publish again', function () {
    $member = workspaceMember($this->workspace, 'approval');
    $other = xPostFailedOnTimeout($this->channel, $this->owner);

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

test('the cards check the authors for a block without a query per post', function () {
    $countBlockedAuthorQueries = function (): int {
        $queries = collect();
        DB::listen(function (QueryExecuted $query) use ($queries): void {
            if (Str::contains($query->sql, 'blocked_at')) {
                $queries->push($query->sql);
            }
        });

        $this->actingAs($this->owner)->get(route('app.posts.index', ['tab' => 'sent']))
            ->assertInertia(fn (AssertableInertia $page) => $page->loadDeferredProps(fn ($reload) => $reload->has('posts.data')));

        return $queries->count();
    };
    $queriesWithOnePost = $countBlockedAuthorQueries();

    collect(range(1, 3))->each(fn () => blockedXPostBy($this->channel, workspaceMember($this->workspace, 'member')));

    expect($countBlockedAuthorQueries())->toBe($queriesWithOnePost);
});

test('a card blocked for balance carries no workspace, account or owner data', function () {
    $member = workspaceMember($this->workspace, 'member');

    $this->actingAs($member)->get(route('app.posts.index', ['tab' => 'sent']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('posts.data', function ($posts): bool {
                    $card = collect($posts)->firstWhere('id', $this->post->id);

                    return filled($card)
                        && ! array_key_exists('workspace', $card)
                        && ! Str::contains(json_encode($card), [$this->owner->email, 'stripe_id', 'pm_type']);
                })));
});

test('a post held by a blocked author or with an unconfirmed X create is not offered Publish again', function () {
    $held = blockedXPostBy($this->channel, $this->owner);
    $held->user->forceFill(['blocked_at' => now()])->save();
    $unconfirmed = blockedXPostBy($this->channel, workspaceMember($this->workspace, 'member'), [
        'error_context' => ['category' => ErrorCategory::InsufficientBalance->value, PublishCheckpoint::X_CREATE_PENDING => ['segment' => 0, 'hash' => 'abc', 'key' => 'x-post:1:0:abc']],
    ]);
    $publishAgain = app(PublishAgainAfterTopUp::class);

    expect($publishAgain->canPublishAgain($held->fresh()))->toBeFalse()
        ->and($publishAgain->canPublishAgain($unconfirmed->fresh()))->toBeFalse();

    $this->actingAs(workspaceMember($this->workspace, 'admin'))
        ->post(route('app.posts.publish-again.store', $unconfirmed))
        ->assertSessionHasErrors(['post' => __('posts.errors.publish_again_unavailable')]);
    Queue::assertNotPushed(PublishToSocialPlatform::class);
});

test('a retry the post changed under after the balance check refuses with a translated message', function () {
    $retry = Mockery::mock(RetryFailedPost::class);
    $retry->shouldReceive('isRetryable')->andReturn(true);
    $retry->shouldReceive('check')->andReturn(null);
    $retry->shouldReceive('execute')->andReturn(RetryOutcome::ChangedMeanwhile);

    try {
        (new PublishAgainAfterTopUp($retry, app(ChargeWallet::class)))->execute($this->post);
        $this->fail('Expected a validation error.');
    } catch (ValidationException $exception) {
        expect($exception->errors()['post'])->toBe([__('posts.errors.publish_again_unavailable')]);
    }
});

test('a refused retry queues no balance check', function () {
    $this->wallet->forceFill(['balance_micros' => 1_000])->save();
    $this->owner->forceFill(['blocked_at' => now()])->save();

    expect(fn () => app(PublishAgainAfterTopUp::class)->execute($this->post->fresh()))->toThrow(ValidationException::class);
    Queue::assertNotPushed(CheckWalletBalance::class);
});
