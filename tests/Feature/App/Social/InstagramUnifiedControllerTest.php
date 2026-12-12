<?php

declare(strict_types=1);

use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Social\ConnectionVerifier;
use App\Support\ChannelPermissions;
use App\Support\Social\PendingConnection;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Uri;

beforeEach(function () {
    config(['services.instagram_unified' => [
        'client_id' => '123456',
        'client_secret' => 'test-app-secret',
        'config_id' => '654321',
        'redirect' => null,
    ]]);
});

function unifiedInstagramOwner(): User
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $user->update(['current_workspace_id' => $workspace->id]);

    return $user;
}

function unifiedInstagramResponses(array $debug = []): array
{
    $graph = config('trypost.platforms.instagram-facebook.graph_api');

    return [
        "{$graph}/oauth/access_token*" => Http::response(['access_token' => 'fake-system-token']),
        "{$graph}/debug_token*" => Http::response(['data' => array_merge([
            'is_valid' => true,
            'app_id' => '123456',
            'scopes' => ['instagram_basic', 'instagram_content_publish', 'instagram_manage_insights'],
            'expires_at' => 0,
        ], $debug)]),
        "{$graph}/me?*" => Http::response(['id' => '999999', 'client_business_id' => '888888']),
        "{$graph}/me/assigned_instagram_accounts*" => Http::response(['data' => [['id' => '111111', 'username' => 'testbrand']]]),
        "{$graph}/111111*" => function (Request $request) {
            if ($request['fields'] !== 'id,username,name,profile_picture_url') {
                return Http::response(['error' => ['code' => 100]], 400);
            }

            return Http::response(['id' => '111111', 'username' => 'testbrand', 'name' => 'Test Brand', 'profile_picture_url' => null]);
        },
    ];
}

function startUnifiedInstagram(User $user): string
{
    test()->actingAs($user)->get(route('app.social.instagram.connect'))->assertRedirect();

    return session('instagram_unified_oauth.state');
}

function unifiedInstagramCallback(string $state): string
{
    return route('app.social.instagram.callback', ['state' => $state, 'code' => 'fake-authorization-code']);
}

test('configured unified login redirects existing instagram entry points with config id instead of scopes', function (string $method) {
    $user = unifiedInstagramOwner();

    $response = $this->actingAs($user)->get(route("app.social.{$method}.connect"));

    $response->assertRedirect();
    $uri = Uri::of($response->headers->get('Location'));
    expect($uri->host())->toBe(Uri::of(config('trypost.platforms.instagram-facebook.oauth_url'))->host());
    expect($uri->query()->get('client_id'))->toBe('123456')
        ->and($uri->query()->get('config_id'))->toBe('654321')
        ->and($uri->query()->get('redirect_uri'))->toBe(route('app.social.instagram.callback'))
        ->and($uri->query()->get('prompt'))->toBe('login')
        ->and($uri->query()->get('state'))->toBe(session('instagram_unified_oauth.state'))
        ->and($uri->query()->get('scope'))->toBeNull()
        ->and($uri->query()->get('client_secret'))->toBeNull();
    expect(PendingConnection::current()->platform())->toBe(Platform::InstagramFacebook);
})->with(['instagram', 'instagram-facebook']);

test('unified login requires a signed in user', function () {
    $this->get(route('app.social.instagram.connect'))->assertRedirect(route('login'));

    Http::assertNothingSent();
});

test('unified login refuses a workspace member who cannot manage channels', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();
    $workspace->members()->attach($user->id, membershipPivot('member'));
    $user->update(['current_workspace_id' => $workspace->id]);

    $this->actingAs($user)->get(route('app.social.instagram.connect'))->assertForbidden();

    Http::assertNothingSent();
});

test('unified login reports incomplete credentials without an external redirect', function () {
    $user = unifiedInstagramOwner();
    config(['services.instagram_unified.client_secret' => null]);

    $this->actingAs($user)->get(route('app.social.instagram.connect'))
        ->assertRedirect(route('app.social.connect.show', Platform::InstagramFacebook));

    expect(socialConnectFailure())->toBe('error_connecting');
    Http::assertNothingSent();
});

test('unified callback discovers an instagram account without a facebook page and saves only after confirmation', function () {
    $user = unifiedInstagramOwner();
    $state = startUnifiedInstagram($user);
    Http::fake(unifiedInstagramResponses());

    $this->get(unifiedInstagramCallback($state))->assertRedirect(route('app.social.connect.show', Platform::InstagramFacebook));

    $this->assertDatabaseCount('social_accounts', 0);
    expect(PendingConnection::current()->identities())->toHaveCount(1);
    $this->get(route('app.social.connect.show', Platform::InstagramFacebook))->assertOk()->assertDontSee('fake-system-token');
    finishSocialConnect(Platform::InstagramFacebook)->assertRedirect();
    $channel = SocialAccount::query()->sole();
    expect($channel->platform_user_id)->toBe('111111')
        ->and($channel->platform)->toBe(Platform::InstagramFacebook)
        ->and($channel->status)->toBe(Status::Connected)
        ->and($channel->access_token)->toBe('fake-system-token')
        ->and($channel->token_expires_at)->toBeNull()
        ->and(data_get($channel->meta, 'auth_flow'))->toBe('instagram_unified')
        ->and(data_get($channel->meta, 'client_business_id'))->toBe('888888')
        ->and(data_get($channel->meta, 'config_id'))->toBe('654321')
        ->and(data_get($channel->meta, 'page_id'))->toBeNull();
    expect(DB::table('social_accounts')->value('access_token'))->not->toBe('fake-system-token');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/oauth/access_token')
        && $request['client_id'] === '123456'
        && $request['client_secret'] === 'test-app-secret'
        && $request['redirect_uri'] === route('app.social.instagram.callback'));
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/me/accounts'));
});

test('unified callback rejects invalid state before contacting meta', function (string $stateCase) {
    $user = unifiedInstagramOwner();
    $state = startUnifiedInstagram($user);
    $this->freezeTime();
    $queryState = $state;
    if ($stateCase === 'expired') {
        $this->travel(16)->minutes();
    }
    if ($stateCase === 'mismatch') {
        $queryState = 'another-state';
    }
    if ($stateCase === 'missing') {
        session()->forget('instagram_unified_oauth');
    }

    $this->get(unifiedInstagramCallback($queryState))->assertRedirect(route('app.social.connect.show', Platform::InstagramFacebook));

    expect(socialConnectFailure())->toBe('error_connecting')
        ->and(PendingConnection::current()->identities())->toBe([])
        ->and(session('instagram_unified_oauth'))->toBeNull();
    Http::assertNothingSent();
    $this->assertDatabaseCount('social_accounts', 0);
})->with(['mismatch', 'expired', 'missing']);

test('unified authorization codes cannot be replayed to replace a pending grant', function () {
    $user = unifiedInstagramOwner();
    $state = startUnifiedInstagram($user);
    Http::fake(unifiedInstagramResponses());
    $this->get(unifiedInstagramCallback($state))->assertRedirect();
    expect(PendingConnection::current()->identities())->toHaveCount(1);

    $this->get(unifiedInstagramCallback($state))->assertRedirect();

    expect(socialConnectFailure())->toBe('error_connecting')
        ->and(PendingConnection::current()->identities())->toBe([]);
    Http::assertSentCount(5);
});

test('unified callback rejects an invalid or insufficient token', function (Closure $debug) {
    $user = unifiedInstagramOwner();
    $state = startUnifiedInstagram($user);
    Http::fake(unifiedInstagramResponses($debug()));

    $this->get(unifiedInstagramCallback($state))->assertRedirect(route('app.social.connect.show', Platform::InstagramFacebook));

    expect(socialConnectFailure())->toBe('error_connecting')
        ->and(PendingConnection::current()->identities())->toBe([]);
    $this->assertDatabaseCount('social_accounts', 0);
    Http::assertSentCount(2);
})->with([
    'invalid token' => [fn (): array => ['is_valid' => false]],
    'other app' => [fn (): array => ['app_id' => 'another-app']],
    'missing publish' => [fn (): array => ['scopes' => ['instagram_basic']]],
    'missing basic' => [fn (): array => ['scopes' => ['instagram_content_publish']]],
    'expired' => [fn (): array => ['expires_at' => now()->subMinute()->timestamp]],
]);

test('unified connection preserves a finite token lifetime', function () {
    $this->freezeTime();
    $user = unifiedInstagramOwner();
    $state = startUnifiedInstagram($user);
    $expiry = now()->addHour()->timestamp;
    Http::fake(unifiedInstagramResponses(['expires_at' => $expiry]));

    $this->get(unifiedInstagramCallback($state))->assertRedirect();
    finishSocialConnect(Platform::InstagramFacebook)->assertRedirect();

    expect(SocialAccount::query()->sole()->token_expires_at->timestamp)->toBe($expiry);
    Http::assertSentCount(5);
});

test('unified discovery follows all assigned-account pages and offers every account', function () {
    $user = unifiedInstagramOwner();
    $state = startUnifiedInstagram($user);
    $graph = config('trypost.platforms.instagram-facebook.graph_api');
    $next = Uri::of("{$graph}/me/assigned_instagram_accounts")->withQuery(['after' => 'cursor', 'access_token' => 'fake-system-token'])->value();
    Http::fake([
        ...unifiedInstagramResponses(),
        "{$graph}/me/assigned_instagram_accounts*" => Http::sequence()
            ->push(['data' => [['id' => '111111']], 'paging' => ['next' => $next]])
            ->push(['data' => [['id' => '222222']]]),
        "{$graph}/222222*" => Http::response(['id' => '222222', 'username' => 'secondbrand']),
    ]);

    $this->get(unifiedInstagramCallback($state))->assertRedirect();

    expect(collect(PendingConnection::current()->identities())->pluck('platform_user_id')->all())->toBe(['111111', '222222']);
    Http::assertSentCount(7);
});

test('unified discovery never offers a partial account list after a failed continuation', function () {
    $user = unifiedInstagramOwner();
    $state = startUnifiedInstagram($user);
    $graph = config('trypost.platforms.instagram-facebook.graph_api');
    Http::fake([
        ...unifiedInstagramResponses(),
        "{$graph}/me/assigned_instagram_accounts*" => Http::sequence()
            ->push(['data' => [['id' => '111111']], 'paging' => ['next' => "{$graph}/me/assigned_instagram_accounts?after=cursor"]])
            ->push(['error' => ['code' => 2]], 503),
    ]);

    $this->get(unifiedInstagramCallback($state))->assertRedirect();

    expect(socialConnectFailure())->toBe('error_connecting')
        ->and(PendingConnection::current()->identities())->toBe([]);
    $this->assertDatabaseCount('social_accounts', 0);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/111111'));
});

test('unified callback logs safe endpoint diagnostics instead of provider bodies or credentials', function () {
    $user = unifiedInstagramOwner();
    $state = startUnifiedInstagram($user);
    $graph = config('trypost.platforms.instagram-facebook.graph_api');
    Log::spy();
    Http::fake([
        ...unifiedInstagramResponses(),
        "{$graph}/111111*" => Http::response(['error' => ['code' => 100, 'error_subcode' => 33, 'message' => 'fake-system-token test-app-secret fake-authorization-code']], 400),
    ]);

    $this->get(unifiedInstagramCallback($state))->assertRedirect();

    Log::shouldHaveReceived('warning')->with('Instagram Unified Login failed', [
        'exception_type' => RuntimeException::class,
        'endpoint' => '/instagram_profile',
        'http_status' => 400,
        'meta_error_code' => 100,
        'meta_error_subcode' => 33,
    ])->once();
    expect(PendingConnection::current()->identities())->toBe([]);
    Http::assertSentCount(5);
});

test('unified consent cancellation drops the pending identities', function () {
    $user = unifiedInstagramOwner();
    startUnifiedInstagram($user);

    $this->get(route('app.social.instagram.callback', ['error' => 'access_denied']))->assertRedirect(route('app.social.connect.show', Platform::InstagramFacebook));

    expect(PendingConnection::current()->identities())->toBe([]);
    Http::assertNothingSent();
});

test('unified callback rechecks permission to the original workspace', function () {
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $owner->id]);
    $user = workspaceMember($workspace, 'admin');
    $state = startUnifiedInstagram($user);
    $workspace->members()->detach($user->id);

    $this->get(unifiedInstagramCallback($state))->assertRedirect();

    expect(PendingConnection::current()->identities())->toBe([]);
    Http::assertNothingSent();
    $this->assertDatabaseCount('social_accounts', 0);
});

test('unified account verification targets the instagram identity rather than the system user', function () {
    $account = SocialAccount::factory()->make(['platform' => Platform::InstagramFacebook, 'platform_user_id' => '111111', 'meta' => ['auth_flow' => 'instagram_unified']]);
    $graph = $account->platform->graphApiUrl();
    Http::fake(["{$graph}/111111*" => Http::response(['id' => '111111', 'username' => 'testbrand'])]);

    expect(app(ConnectionVerifier::class)->verifyAccessToken($account))->toBeTrue();

    Http::assertSentCount(1);
});

test('unified accounts do not need page permissions for analytics and comments while legacy accounts still do', function (GatedFeature $feature) {
    $grant = ['instagram_basic', 'instagram_content_publish', 'instagram_manage_insights', 'instagram_manage_comments'];
    $unified = SocialAccount::factory()->make(['platform' => Platform::InstagramFacebook, 'scopes' => $grant, 'meta' => ['auth_flow' => 'instagram_unified']]);
    $legacy = SocialAccount::factory()->make(['platform' => Platform::InstagramFacebook, 'scopes' => $grant]);

    expect(ChannelPermissions::permits($unified, $feature))->toBeTrue()
        ->and(ChannelPermissions::missingScope($legacy, $feature))->toBe('pages_read_engagement');
})->with([GatedFeature::Followers, GatedFeature::PostInsights, GatedFeature::ThreadReplies]);

test('unified accounts still require the actual instagram insights grant', function () {
    $account = SocialAccount::factory()->make(['platform' => Platform::InstagramFacebook, 'scopes' => ['instagram_basic', 'instagram_content_publish'], 'meta' => ['auth_flow' => 'instagram_unified']]);

    expect(ChannelPermissions::permits($account, GatedFeature::PostInsights))->toBeFalse()
        ->and(ChannelPermissions::missingScope($account, GatedFeature::PostInsights))->toBe('instagram_manage_insights');
});

test('unified login uses the professional account chooser without obsolete page requirements', function () {
    expect(Platform::instagramConnectMethods())->toBe(['instagram']);
    config(['services.instagram_unified.config_id' => null]);

    expect(Platform::instagramConnectMethods())->toBe(['instagram', 'instagram-facebook']);
});
