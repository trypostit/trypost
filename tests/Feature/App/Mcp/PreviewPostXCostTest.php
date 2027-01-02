<?php

declare(strict_types=1);

use App\Enums\PostPlatform\ContentType;
use App\Enums\Wallet\Operation;
use App\Exceptions\Social\ErrorCategory;
use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Post\PreviewPostTool;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Wallet\Micros;
use Illuminate\Testing\Fluent\AssertableJson;

beforeEach(function (): void {
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('member'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
    $this->x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
});

function previewXCost(User $user, Post $post): mixed
{
    $cost = null;

    TryPostServer::actingAs($user)->tool(PreviewPostTool::class, ['post_id' => $post->id])
        ->assertOk()
        ->assertStructuredContent(function (AssertableJson $json) use (&$cost): void {
            $json->has('x_cost')->etc();
            $cost = $json->toArray()['x_cost'];
        });

    return $cost;
}

test('the preview prices a plain x post at one post create', function (): void {
    $post = Post::factory()->forAccount($this->x, ContentType::XPost)->draft()->create(['user_id' => $this->user->id, 'content' => 'Hello from X']);

    expect(previewXCost($this->user, $post))->toBe(Micros::toDollars(Operation::XPostCreate->priceMicros()));
});

test('the preview prices an x post with a link at the link price', function (): void {
    $post = Post::factory()->forAccount($this->x, ContentType::XPost)->draft()->create(['user_id' => $this->user->id, 'content' => 'Read https://example.com/post']);

    expect(previewXCost($this->user, $post))->toBe(Micros::toDollars(Operation::XPostCreateWithLink->priceMicros()));
});

test('the preview prices every reply of an x thread', function (): void {
    $post = Post::factory()->forAccount($this->x, ContentType::XPost)->draft()->create([
        'user_id' => $this->user->id,
        'content' => 'Thread root',
        'meta' => ['thread_replies' => [
            ['text' => 'First reply', 'media' => []],
            ['text' => 'Second reply with https://example.com', 'media' => []],
        ]],
    ]);

    expect(previewXCost($this->user, $post))->toBe(Micros::toDollars(Operation::XPostCreate->costMicros(2) + Operation::XPostCreateWithLink->priceMicros()));
});

test('the preview has no x cost for a post on another network', function (): void {
    $linkedin = SocialAccount::factory()->linkedin()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($linkedin)->draft()->create(['user_id' => $this->user->id, 'content' => 'Hello LinkedIn']);

    expect(previewXCost($this->user, $post))->toBeNull();
});

test('the preview has no x cost with the wallet off', function (): void {
    config()->set('trypost.wallet.enabled', false);
    $post = Post::factory()->forAccount($this->x, ContentType::XPost)->draft()->create(['user_id' => $this->user->id, 'content' => 'Hello from X']);

    expect(previewXCost($this->user, $post))->toBeNull();
});

test('the preview prices a post that failed for its balance, which can be sent again', function (): void {
    $post = Post::factory()->forAccount($this->x, ContentType::XPost)->blockedForBalance()->create(['user_id' => $this->user->id, 'content' => 'Hello from X']);

    expect(previewXCost($this->user, $post))->toBe(Micros::toDollars(Operation::XPostCreate->priceMicros()));
});

test('the preview prices a post that failed for the daily limit, which can be sent again', function (): void {
    $post = Post::factory()->forAccount($this->x, ContentType::XPost)->failed()->create([
        'user_id' => $this->user->id,
        'content' => 'Hello from X',
        'error_context' => ['category' => ErrorCategory::DailyLimit->value],
    ]);

    expect(previewXCost($this->user, $post))->toBe(Micros::toDollars(Operation::XPostCreate->priceMicros()));
});

test('the preview has no x cost for a post that can no longer go out', function (string $state, array $attributes): void {
    $post = Post::factory()->forAccount($this->x, ContentType::XPost)->{$state}()->create(['user_id' => $this->user->id, 'content' => 'Hello from X', ...$attributes]);

    expect(previewXCost($this->user, $post))->toBeNull();
})->with([
    'published' => ['published', []],
    'failed for another reason' => ['failed', ['error_context' => ['category' => ErrorCategory::RateLimit->value]]],
]);

test('the preview gives the x cost in exact us dollars', function (): void {
    $post = Post::factory()->forAccount($this->x, ContentType::XPost)->draft()->create([
        'user_id' => $this->user->id,
        'content' => 'Read https://example.com',
        'meta' => ['thread_replies' => [['text' => 'A plain reply', 'media' => []]]],
    ]);

    expect(previewXCost($this->user, $post))->toBe(0.215);
});
