<?php

declare(strict_types=1);

use App\Actions\Inbox\NotifyInboxActivity;
use App\Actions\Inbox\RecountInboxConversation;
use App\Console\Commands\Inbox\DispatchInboxSync;
use App\Enums\Inbox\ConversationKind;
use App\Features\Inbox;
use App\Jobs\Inbox\HandleMetaWebhook;
use App\Jobs\Inbox\ImportInboxPost;
use App\Jobs\Inbox\SubscribeInboxWebhooks;
use App\Jobs\Inbox\SyncInboxAccount;
use App\Jobs\SendNotification;
use App\Models\Account;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\InboxPendingMessage;
use App\Models\InboxSyncState;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Support\Inbox\PlatformIdHash;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Laravel\Pennant\Middleware\EnsureFeaturesAreActive;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    $this->conversation = InboxConversation::factory()->create();
    InboxMessage::factory()->for($this->conversation, 'conversation')->create();
    $this->workspace = $this->conversation->workspace;
    $this->user = $this->workspace->owner;
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
});

test('an account without the inbox flag is refused every inbox page', function (string $route, Closure $parameters): void {
    defineInboxFlag(false);

    $this->actingAs($this->user)->get(route($route, $parameters($this)))->assertForbidden();
})->with([
    'inbox' => ['app.inbox.index', fn (): array => []],
    'channel inbox' => ['app.channels.inbox', fn ($test): array => [$test->conversation->socialAccount]],
    'conversation' => ['app.inbox.conversations.show', fn ($test): array => [$test->conversation]],
    'canned responses' => ['app.inbox.canned-responses.index', fn (): array => []],
]);

test('an account with the inbox flag still opens the inbox', function (): void {
    $this->actingAs($this->user)->get(route('app.inbox.index'))->assertOk();
});

test('an api token of an account without the inbox flag is refused with a message', function (): void {
    $token = createApiTestToken(['workspace' => $this->workspace])['plain_token'];
    defineInboxFlag(false);

    $this->withHeaders(parityApi($token))->getJson(route('api.inbox.conversations.index'))
        ->assertForbidden()
        ->assertJson(['message' => __('common.feature_unavailable')]);
});

function activateRealInboxFlag(object $test): void
{
    Queue::fake();
    config()->set('trypost.self_hosted', false);
    Feature::define(Inbox::class);
    Feature::for($test->workspace->account)->activate(Inbox::class);
    subscribeAccount($test->workspace->account);
}

test('the flag is read for the account of the signed-in user', function (): void {
    activateRealInboxFlag($this);

    $this->actingAs($this->user)->get(route('app.inbox.index'))->assertOk();
});

test('the flag is read for the account of the api token workspace', function (): void {
    activateRealInboxFlag($this);
    $token = createApiTestToken(['workspace' => $this->workspace])['plain_token'];
    $this->user->update(['current_workspace_id' => null]);

    $this->withHeaders(parityApi($token))->getJson(route('api.inbox.conversations.index'))->assertOk();
});

test('every inbox, canned response and x inbox route asks for the flag', function (): void {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(
        fn (RoutingRoute $route): bool => Str::is([
            'app.inbox.*',
            'app.channels.inbox*',
            'app.channels.x-inbox.*',
            'app.inbox.canned-responses.*',
            'api.inbox.*',
            'api.inbox.canned-responses.*',
        ], $route->getName()),
    );

    $ungated = $routes
        ->reject(fn (RoutingRoute $route): bool => in_array(EnsureFeaturesAreActive::using(Inbox::class), $route->gatherMiddleware(), true))
        ->map(fn (RoutingRoute $route): string => $route->getName());

    expect($routes)->not->toBeEmpty()
        ->and($ungated->values()->all())->toBe([]);
});

test('an install with no inbox network refuses the inbox routes and shares the flag off', function (): void {
    $token = createApiTestToken(['workspace' => $this->workspace])['plain_token'];
    useInboxFeatureClass();
    setInboxNetworksEnabled(false);

    $this->actingAs($this->user)->get(route('app.inbox.index'))->assertForbidden();
    $this->actingAs($this->user)->get(route('app.inbox.canned-responses.index'))->assertForbidden();
    $this->withHeaders(parityApi($token))->getJson(route('api.inbox.conversations.index'))->assertForbidden();
    $this->actingAs($this->user)->get(route('app.workspace.channels'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('featureFlags.inbox', false)->missing('inboxCounts'));
});

test('an install with an inbox network opens the inbox through the feature class', function (): void {
    useInboxFeatureClass();

    $this->actingAs($this->user)->get(route('app.inbox.index'))->assertOk();
});

test('an account without the inbox flag sees no inbox in the menu or on its channels', function (): void {
    defineInboxFlag(false);

    $this->actingAs($this->user)->get(route('app.workspace.channels'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->missing('inboxCounts')
            ->where('featureFlags.inbox', false));
});

test('an account with the inbox flag sees the inbox in the menu and on its channels', function (): void {
    $this->actingAs($this->user)->get(route('app.workspace.channels'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('inboxCounts')
            ->where('featureFlags.inbox', true)
            ->where('channels.0.has_inbox', true));
});

test('an x channel offers the inbox switch next to the shared inbox flag', function (bool $active): void {
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    subscribeAccount($this->workspace->account);
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    defineInboxFlag($active);

    $this->actingAs($this->user)->get(route('app.channels.settings', $x))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('channel.is_x_inbox_available', true)
            ->where('featureFlags.inbox', $active));
})->with([
    'with the flag' => [true],
    'without the flag' => [false],
]);

test('the dispatcher puts off a channel of an account without the inbox flag for an hour', function (): void {
    setInboxNetworksEnabled(false);
    $channel = SocialAccount::factory()->bluesky()->create();
    setInboxNetworksEnabled(true);
    defineInboxFlag(false);
    Queue::fake([SyncInboxAccount::class]);

    $this->artisan(DispatchInboxSync::class)->assertSuccessful();

    Queue::assertNotPushed(SyncInboxAccount::class);
    $state = InboxSyncState::query()->where('social_account_id', $channel->id)->where('kind', ConversationKind::Comment)->sole();
    expect($state->next_sync_at->isFuture())->toBeTrue()
        ->and($state->next_sync_at->isBefore(now()->addHours(2)))->toBeTrue();
});

test('the dispatcher reads the inbox flag once per chunk of channels', function (): void {
    Queue::fake([SyncInboxAccount::class, SubscribeInboxWebhooks::class]);
    $channels = SocialAccount::factory()->bluesky()->count(3)->create();
    InboxSyncState::query()->update(['next_sync_at' => now()->subMinute()]);
    config()->set('trypost.self_hosted', false);
    Feature::define(Inbox::class);
    $accounts = $channels->map(fn (SocialAccount $channel): Account => $channel->workspace->account)
        ->push($this->workspace->account);
    $accounts->each(fn (Account $account) => subscribeAccount($account));
    Feature::for($accounts->all())->activate(Inbox::class);
    Feature::flushCache();
    $featureReads = 0;
    DB::listen(function (QueryExecuted $query) use (&$featureReads): void {
        if (Str::contains($query->sql, 'feature_flags')) {
            $featureReads++;
        }
    });

    $this->artisan(DispatchInboxSync::class)->assertSuccessful();

    Queue::assertPushed(SyncInboxAccount::class);
    expect($featureReads)->toBe(1);
});

test('connecting a channel of an account without the inbox flag queues no backfill', function (): void {
    Queue::fake([SyncInboxAccount::class]);
    defineInboxFlag(false);

    SocialAccount::factory()->bluesky()->create();

    Queue::assertNotPushed(SyncInboxAccount::class);
});

test('a meta webhook for a page of an account without the inbox flag stores nothing', function (): void {
    Queue::fake([SyncInboxAccount::class, SubscribeInboxWebhooks::class]);
    $graph = config('trypost.platforms.facebook.graph_api');
    $page = SocialAccount::factory()->facebook()->withInboxCommentScopes()->create(['platform_user_id' => 'page-1', 'token_expires_at' => null]);
    Post::factory()->forAccount($page)->published()->create(['platform_post_id' => 'page-1_post-1', 'content' => 'Our news']);
    Http::fake(["{$graph}/page-1_post-1*" => Http::response(['id' => 'page-1_post-1', 'message' => 'Our news', 'permalink_url' => 'https://www.facebook.com/page-1/posts/1'])]);
    defineInboxFlag(false);

    HandleMetaWebhook::dispatchSync(json_decode((string) file_get_contents(base_path('tests/fixtures/inbox/facebook-feed-comment.json')), true));

    expect(InboxMessage::query()->where('social_account_id', $page->id)->exists())->toBeFalse();
});

test('an account without the inbox flag subscribes no channel to its webhooks', function (): void {
    Queue::fake([SyncInboxAccount::class]);
    $page = SocialAccount::factory()->facebook()->withInboxCommentScopes()->create(['platform_user_id' => 'page-1', 'token_expires_at' => null]);
    Http::fake();
    defineInboxFlag(false);

    (new SubscribeInboxWebhooks($page->id))->handle();

    Http::assertNothingSent();
    expect(InboxSyncState::query()->where('social_account_id', $page->id)->whereNotNull('webhook_subscribed_at')->exists())->toBeFalse();
});

test('no activity email goes to an account without the inbox flag', function (): void {
    Queue::fake([SendNotification::class]);
    $post = Post::factory()->forAccount(SocialAccount::factory()->bluesky()->create())->published()->create(['published_at' => now()->subHours(3)]);
    $conversation = InboxConversation::factory()->linkedTo($post)->create();
    InboxMessage::factory()->for($conversation, 'conversation')->create(['platform_created_at' => now()->subMinutes(30)]);
    RecountInboxConversation::execute($conversation);
    defineInboxFlag(false);

    expect(NotifyInboxActivity::execute())->toBe(0);
    Queue::assertNotPushed(SendNotification::class);
    expect($conversation->fresh()->notified_at)->toBeNull();
});

test('a sync of a channel whose account lost the inbox flag reads nothing from the network', function (): void {
    Queue::fake([SyncInboxAccount::class]);
    $channel = SocialAccount::factory()->bluesky()->create();
    $states = InboxSyncState::query()->where('social_account_id', $channel->id)->count();
    Http::fake();
    defineInboxFlag(false);

    (new SyncInboxAccount($channel->id, ConversationKind::Comment))->handle();

    Http::assertNothingSent();
    expect(InboxSyncState::query()->where('social_account_id', $channel->id)->count())->toBe($states);
});

test('importing the post of waiting comments for an account without the inbox flag reads nothing and keeps them waiting', function (): void {
    Queue::fake([SyncInboxAccount::class, SubscribeInboxWebhooks::class]);
    $channel = SocialAccount::factory()->instagram()->withInboxCommentScopes()->create(['meta' => ['ig_user_id' => '17841400000000001']]);
    InboxPendingMessage::factory()->create(['social_account_id' => $channel->id, 'platform_post_id' => '18000000000000001', 'platform_post_hash' => PlatformIdHash::hash('18000000000000001')]);
    Http::fake();
    defineInboxFlag(false);

    $job = (new ImportInboxPost($channel->id, '18000000000000001'))->withFakeQueueInteractions();
    $job->handle();

    $job->assertNotReleased();
    Http::assertNothingSent();
    expect(InboxPendingMessage::query()->where('social_account_id', $channel->id)->count())->toBe(1)
        ->and(InboxMessage::query()->where('social_account_id', $channel->id)->exists())->toBeFalse();
});
