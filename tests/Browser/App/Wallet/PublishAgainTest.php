<?php

declare(strict_types=1);

use App\Enums\Post\PublishStatus;
use App\Enums\Post\Status as PostStatus;
use App\Exceptions\Social\ErrorCategory;
use App\Jobs\PublishToSocialPlatform;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Wallet;
use Illuminate\Support\Facades\Queue;

function failedXPostWithCategory(SocialAccount $channel, string $userId, ErrorCategory $category): Post
{
    $post = Post::factory()->forAccount($channel)->scheduled()->create(['user_id' => $userId, 'content' => '<p>Launch day</p>']);
    $post->forceFill([
        'status' => PostStatus::Failed,
        'publish_status' => PublishStatus::Failed,
        'error_message' => 'Failed',
        'error_context' => ['category' => $category->value],
    ])->save();

    return $post->fresh();
}

beforeEach(function (): void {
    config()->set('trypost.self_hosted', false);
    Queue::fake();

    $this->owner = workspaceOwner();
    subscribeAccount($this->owner->account);
    connectAiTo($this->owner);
    $this->channel = SocialAccount::factory()->x()->create(['workspace_id' => $this->owner->current_workspace_id, 'timezone' => 'UTC']);
    $this->wallet = Wallet::factory()->withBalance(1_000_000)->create(['account_id' => $this->owner->account_id]);
});

test('Publish again shows on a post blocked for balance only, and queues it once the wallet is funded', function () {
    $blocked = failedXPostWithCategory($this->channel, $this->owner->id, ErrorCategory::InsufficientBalance);
    $other = failedXPostWithCategory($this->channel, $this->owner->id, ErrorCategory::Timeout);

    $this->actingAs($this->owner);
    $page = visit(route('app.posts.index', ['tab' => 'sent']));

    waitFor($page, "@post-publish-again-{$blocked->id}");
    $page->assertMissing("@post-publish-again-{$other->id}");

    $page->click("@post-publish-again-{$blocked->id}");
    waitForGone($page, "@post-publish-again-{$blocked->id}");

    expect($blocked->fresh()->status)->toBe(PostStatus::Publishing);
    Queue::assertPushed(PublishToSocialPlatform::class, 1);
    $page->assertNoJavaScriptErrors();
});

test('a wallet that still cannot cover the post toasts the refusal and keeps the button', function () {
    $this->wallet->forceFill(['balance_micros' => 1_000])->save();
    $blocked = failedXPostWithCategory($this->channel, $this->owner->id, ErrorCategory::InsufficientBalance);

    $this->actingAs($this->owner);
    $page = visit(route('app.posts.index', ['tab' => 'sent']));

    waitFor($page, "@post-publish-again-{$blocked->id}");
    $page->click("@post-publish-again-{$blocked->id}");
    waitForText($page, '[data-sonner-toast]', __('posts.errors.x.insufficient_balance'));

    $page->assertVisible("@post-publish-again-{$blocked->id}")->assertNoJavaScriptErrors();
    expect($blocked->fresh()->status)->toBe(PostStatus::Failed);
    Queue::assertNotPushed(PublishToSocialPlatform::class);
});

test('Publish again shows on the board card and in the post details of a post blocked for balance only', function () {
    $fromCard = failedXPostWithCategory($this->channel, $this->owner->id, ErrorCategory::InsufficientBalance);
    $fromDetails = failedXPostWithCategory($this->channel, $this->owner->id, ErrorCategory::InsufficientBalance);
    $other = failedXPostWithCategory($this->channel, $this->owner->id, ErrorCategory::Timeout);

    $this->actingAs($this->owner);
    $page = visit(route('app.posts.board'))->resize(1280, 900);

    waitFor($page, "@post-publish-again-board-{$fromCard->id}");
    $page->assertMissing("@post-publish-again-board-{$other->id}");
    $page->click("@post-publish-again-board-{$fromCard->id}");
    waitForGone($page, "@post-publish-again-board-{$fromCard->id}");

    expect($fromCard->fresh()->status)->toBe(PostStatus::Publishing);

    $page->click("@board-card-open-{$fromDetails->id}");
    waitFor($page, "@post-publish-again-details-{$fromDetails->id}");
    $page->click("@post-publish-again-details-{$fromDetails->id}");
    waitForGone($page, "@post-publish-again-details-{$fromDetails->id}");

    expect($fromDetails->fresh()->status)->toBe(PostStatus::Publishing);
    Queue::assertPushed(PublishToSocialPlatform::class, 2);
    $page->assertNoJavaScriptErrors();
});
