<?php

declare(strict_types=1);

use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Inbox\GetInboxScoreTool;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    $this->travelTo(inboxTime('15:00', 2));
    ['user' => $this->user, 'workspace' => $this->workspace, 'token' => $this->token] = parityContext();
    $this->user->update(['timezone' => 'Europe/Lisbon']);
    $this->account = SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->workspace->id]);
    $this->other = SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->workspace->id]);
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->account->id]);
    $elsewhere = InboxConversation::factory()->create(['social_account_id' => $this->other->id]);
    InboxMessage::factory()->for($conversation, 'conversation')->count(6)->create(['platform_created_at' => now()->subHours(5), 'answered_at' => now()->subHours(4)]);
    InboxMessage::factory()->for($conversation, 'conversation')->create(['platform_created_at' => now()->subDays(3)]);
    InboxMessage::factory()->for($elsewhere, 'conversation')->create(['platform_created_at' => now()->subDay(), 'answered_at' => now()]);
    InboxMessage::factory()->for($conversation, 'conversation')->create(['platform_created_at' => now()->subDays(20)]);
});

test('the score is the same on web, api and mcp', function (bool $scoped): void {
    $web = $this->actingAs($this->user)->get(route('app.inbox.list.index', $scoped ? ['channels' => [$this->account->id]] : []));
    $webScore = null;
    $web->assertOk()->assertInertia(function (AssertableInertia $page) use (&$webScore): void {
        $page->loadDeferredProps(function (AssertableInertia $reload) use (&$webScore): void {
            $webScore = data_get($reload->toArray(), 'props.inboxScore');
        });
    });
    auth()->forgetGuards();

    $api = $this->withHeaders(parityApi($this->token))
        ->getJson(route('api.inbox.score.show', $scoped ? ['channels' => [$this->account->id]] : []))
        ->assertOk();
    auth()->forgetGuards();

    TryPostServer::actingAs($this->user)
        ->tool(GetInboxScoreTool::class, $scoped ? ['channels' => [$this->account->id]] : [])
        ->assertOk()
        ->assertStructuredContent($api->json());

    expect($webScore)->toEqual($api->json())
        ->and($api->json('comments_count'))->toBe($scoped ? 7 : 8)
        ->and($api->json('score'))->not->toBeNull();
})->with(['every channel' => false, 'one channel' => true]);

test('the three surfaces score the period of the filter, the last 7 days by default', function (): void {
    $web = $this->actingAs($this->user)->get(route('app.inbox.list.index', ['range' => '30d']));
    $webScore = null;
    $web->assertOk()->assertInertia(function (AssertableInertia $page) use (&$webScore): void {
        $page->loadDeferredProps(function (AssertableInertia $reload) use (&$webScore): void {
            $webScore = data_get($reload->toArray(), 'props.inboxScore');
        });
    });
    auth()->forgetGuards();

    $api = $this->withHeaders(parityApi($this->token))->getJson(route('api.inbox.score.show', ['range' => '30d']))->assertOk();
    $apiDefault = $this->withHeaders(parityApi($this->token))->getJson(route('api.inbox.score.show'))->assertOk();
    auth()->forgetGuards();

    TryPostServer::actingAs($this->user)->tool(GetInboxScoreTool::class, ['range' => '30d'])->assertOk()->assertStructuredContent($api->json());

    expect($webScore)->toEqual($api->json())
        ->and($api->json('range'))->toBe('30d')
        ->and($api->json('comments_count'))->toBe(9)
        ->and($apiDefault->json('range'))->toBe('7d')
        ->and($apiDefault->json('comments_count'))->toBe(8);
});

test('an unknown period is refused on api and mcp', function (): void {
    $this->withHeaders(parityApi($this->token))->getJson(route('api.inbox.score.show', ['range' => '2y']))->assertUnprocessable();
    auth()->forgetGuards();
    TryPostServer::actingAs($this->user)->tool(GetInboxScoreTool::class, ['range' => '2y'])->assertHasErrors();
});

test('a channel of another workspace is refused on api and mcp', function (): void {
    $foreign = SocialAccount::factory()->bluesky()->create();

    $this->withHeaders(parityApi($this->token))->getJson(route('api.inbox.score.show', ['channels' => [$foreign->id]]))->assertUnprocessable();
    auth()->forgetGuards();
    TryPostServer::actingAs($this->user)->tool(GetInboxScoreTool::class, ['channels' => [$foreign->id]])->assertHasErrors();
});
