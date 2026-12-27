<?php

declare(strict_types=1);

use App\Features\Inbox;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Laravel\Pennant\Middleware\EnsureFeaturesAreActive;

beforeEach(function () {
    switchInbox(true);
    $this->conversation = InboxConversation::factory()->create();
    InboxMessage::factory()->for($this->conversation, 'conversation')->create();
    $this->workspace = $this->conversation->workspace;
    $this->user = $this->workspace->owner;
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
});

test('an account without the inbox flag is refused every inbox page', function (string $route, Closure $parameters) {
    Feature::define('inbox', false);

    $this->actingAs($this->user)->get(route($route, $parameters($this)))->assertForbidden();
})->with([
    'inbox' => ['app.inbox.index', fn (): array => []],
    'channel inbox' => ['app.channels.inbox', fn ($test): array => [$test->conversation->socialAccount]],
    'conversation' => ['app.inbox.conversations.show', fn ($test): array => [$test->conversation]],
    'saved replies' => ['app.saved-replies.index', fn (): array => []],
]);

test('an account with the inbox flag still opens the inbox', function () {
    $this->actingAs($this->user)->get(route('app.inbox.index'))->assertOk();
});

test('an api token of an account without the inbox flag is refused with a message', function () {
    $token = createApiTestToken(['workspace' => $this->workspace])['plain_token'];
    Feature::define('inbox', false);

    $this->withHeaders(parityApi($token))->getJson(route('api.inbox.conversations.index'))
        ->assertForbidden()
        ->assertJson(['message' => __('common.feature_unavailable')]);
});

function useRealInboxRule(object $test): void
{
    Queue::fake();
    config()->set('trypost.self_hosted', false);
    Feature::define(Inbox::class);
    Feature::for($test->workspace->account)->activate(Inbox::class);
    subscribeAccount($test->workspace->account);
}

test('the flag is read for the account of the signed-in user', function () {
    useRealInboxRule($this);

    $this->actingAs($this->user)->get(route('app.inbox.index'))->assertOk();
});

test('the flag is read for the account of the api token workspace', function () {
    useRealInboxRule($this);
    $token = createApiTestToken(['workspace' => $this->workspace])['plain_token'];
    $this->user->update(['current_workspace_id' => null]);

    $this->withHeaders(parityApi($token))->getJson(route('api.inbox.conversations.index'))->assertOk();
});

test('every inbox, saved reply and x inbox route asks for the flag', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(
        fn (RoutingRoute $route): bool => Str::is([
            'app.inbox.*',
            'app.channels.inbox*',
            'app.channels.x-inbox.*',
            'app.saved-replies.*',
            'api.inbox.*',
            'api.saved-replies.*',
        ], $route->getName()),
    );

    $ungated = $routes
        ->reject(fn (RoutingRoute $route): bool => in_array(EnsureFeaturesAreActive::using(Inbox::class), $route->gatherMiddleware(), true))
        ->map(fn (RoutingRoute $route): string => $route->getName());

    expect($routes)->not->toBeEmpty()
        ->and($ungated->values()->all())->toBe([]);
});

test('an account without the inbox flag sees no inbox in the menu or on its channels', function () {
    Feature::define('inbox', false);

    $this->actingAs($this->user)->get(route('app.workspace.channels'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->missing('inbox')
            ->where('channels.0.has_inbox', false));
});

test('an account with the inbox flag sees the inbox in the menu and on its channels', function () {
    $this->actingAs($this->user)->get(route('app.workspace.channels'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('inbox')
            ->where('channels.0.has_inbox', true));
});

test('an x channel offers the inbox switch only with the inbox flag', function (bool $active) {
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    subscribeAccount($this->workspace->account);
    $x = SocialAccount::factory()->x()->create(['workspace_id' => $this->workspace->id]);
    Feature::define('inbox', $active);

    $this->actingAs($this->user)->get(route('app.channels.settings', $x))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('channel.x_inbox_available', $active));
})->with([
    'with the flag' => [true],
    'without the flag' => [false],
]);
