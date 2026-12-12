<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Social\PendingConnection;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'trypost.platforms.instagram-unified.enabled' => true,
        'trypost.platforms.instagram-unified.config_id' => 'config-123',
        'services.instagram-unified.client_id' => 'meta-app-id',
        'services.instagram-unified.client_secret' => 'meta-app-secret',
    ]);

    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('member'));
    $this->graph = config('trypost.platforms.instagram-unified.graph_api');
});

function fakeUnifiedLoginGraph(array $accounts, array $declined = []): void
{
    $graph = config('trypost.platforms.instagram-unified.graph_api');

    $fakes = [
        "{$graph}/oauth/access_token*" => Http::response(['access_token' => 'system-user-token', 'token_type' => 'bearer'], 200),
        "{$graph}/me/permissions*" => Http::response(['data' => collect([
            'instagram_basic', 'instagram_content_publish', 'instagram_manage_insights', 'instagram_manage_comments',
        ])->map(fn (string $permission): array => [
            'permission' => $permission,
            'status' => in_array($permission, $declined, true) ? 'declined' : 'granted',
        ])->all()], 200),
        "{$graph}/me/assigned_instagram_accounts*" => Http::response([
            'data' => collect($accounts)->map(fn (string $id): array => ['id' => $id, 'username' => "user_{$id}"])->values()->all(),
        ], 200),
        "{$graph}/me?*" => Http::response(['id' => 'system-user', 'client_business_id' => 'business-42'], 200),
    ];

    foreach ($accounts as $id) {
        $fakes["{$graph}/{$id}?*"] = Http::response([
            'username' => "user_{$id}",
            'name' => "Name {$id}",
            'profile_picture_url' => null,
        ], 200);
    }

    Http::fake($fakes);
}

test('instagram-unified connect redirects to the Facebook Login for Business dialog with the configuration', function () {
    $response = $this->actingAs($this->user)->get(route('app.social.instagram-unified.connect'));

    $location = (string) $response->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect($location)->toStartWith('https://www.facebook.com/dialog/oauth?')
        ->and($query)->toMatchArray([
            'client_id' => 'meta-app-id',
            'config_id' => 'config-123',
            'redirect_uri' => route('app.social.instagram-unified.callback'),
            'response_type' => 'code',
            'override_default_response_type' => 'true',
            'prompt' => 'login',
        ])
        ->and($query)->not->toHaveKey('scope')
        ->and(PendingConnection::current()?->workspaceId())->toBe($this->workspace->id);
});

test('instagram-unified connect is unavailable when the platform is disabled', function () {
    config(['trypost.platforms.instagram-unified.enabled' => false]);

    $this->actingAs($this->user)
        ->get(route('app.social.instagram-unified.connect'))
        ->assertForbidden();
});

test('instagram-unified callback exchanges the code and offers every assigned instagram account', function () {
    startSocialConnect($this->workspace->id, Platform::InstagramUnified);
    fakeUnifiedLoginGraph(['ig_1', 'ig_2']);

    $response = $this->actingAs($this->user)->withSession(['state' => 'abc'])->get(route('app.social.instagram-unified.callback', ['code' => 'auth-code', 'state' => 'abc']));

    $response->assertRedirect(route('app.social.connect.show', Platform::InstagramUnified));
    expect(collect(PendingConnection::current()->identities())->pluck('platform_user_id')->all())->toBe(['ig_1', 'ig_2']);

    Http::assertSent(fn ($request): bool => str_contains($request->url(), '/oauth/access_token')
        && $request['client_id'] === 'meta-app-id'
        && $request['client_secret'] === 'meta-app-secret'
        && $request['redirect_uri'] === route('app.social.instagram-unified.callback')
        && $request['code'] === 'auth-code');

    finishSocialConnect(Platform::InstagramUnified, ['instagram-unified:ig_2'])->assertRedirect();

    $account = SocialAccount::query()->where('platform', Platform::InstagramUnified->value)->sole();

    expect($account->platform_user_id)->toBe('ig_2')
        ->and($account->username)->toBe('user_ig_2')
        ->and($account->access_token)->toBe('system-user-token')
        ->and($account->token_expires_at)->toBeNull()
        ->and($account->status)->toBe(Status::Connected)
        ->and(data_get($account->meta, 'client_business_id'))->toBe('business-42')
        ->and($account->scopes)->toContain('instagram_content_publish');
});

test('instagram-unified callback follows assigned accounts pagination', function () {
    startSocialConnect($this->workspace->id, Platform::InstagramUnified);
    fakeUnifiedLoginGraph(['ig_1', 'ig_2']);

    $next = "{$this->graph}/me/assigned_instagram_accounts?access_token=system-user-token&after=cursor";
    Http::fake([
        "{$this->graph}/me/assigned_instagram_accounts?fields*" => Http::response([
            'data' => [['id' => 'ig_1', 'username' => 'user_ig_1']],
            'paging' => ['next' => $next],
        ], 200),
        $next => Http::response(['data' => [['id' => 'ig_2', 'username' => 'user_ig_2']]], 200),
        '*' => Http::response(['username' => 'x', 'name' => 'X'], 200),
    ]);

    $this->actingAs($this->user)->withSession(['state' => 'abc'])->get(route('app.social.instagram-unified.callback', ['code' => 'auth-code', 'state' => 'abc']));

    expect(PendingConnection::current()->identities())->toHaveCount(2);
});

test('instagram-unified callback fails when no instagram account was shared', function () {
    startSocialConnect($this->workspace->id, Platform::InstagramUnified);
    fakeUnifiedLoginGraph([]);

    $this->actingAs($this->user)->withSession(['state' => 'abc'])->get(route('app.social.instagram-unified.callback', ['code' => 'auth-code', 'state' => 'abc']))
        ->assertRedirect(route('app.social.connect.show', Platform::InstagramUnified));

    expect(socialConnectFailure())->toBe('no_instagram_unified_accounts');
});

test('instagram-unified callback refuses a login that left out the publish permission', function () {
    startSocialConnect($this->workspace->id, Platform::InstagramUnified);
    fakeUnifiedLoginGraph(['ig_1'], declined: ['instagram_content_publish']);

    $this->actingAs($this->user)->withSession(['state' => 'abc'])->get(route('app.social.instagram-unified.callback', ['code' => 'auth-code', 'state' => 'abc']));

    expect(socialConnectFailure())->toBe('publish_permission_missing');
    expect(SocialAccount::query()->count())->toBe(0);
});

test('instagram-unified callback reports a cancelled login', function () {
    startSocialConnect($this->workspace->id, Platform::InstagramUnified);

    $this->actingAs($this->user)->get(route('app.social.instagram-unified.callback', ['error' => 'access_denied', 'error_reason' => 'user_denied']))
        ->assertRedirect(route('app.social.connect.show', Platform::InstagramUnified));

    expect(socialConnectFailure())->toBe('cancelled');
});

test('instagram-unified callback reports a failed code exchange', function () {
    startSocialConnect($this->workspace->id, Platform::InstagramUnified);
    Http::fake(["{$this->graph}/oauth/access_token*" => Http::response(['error' => ['message' => 'Invalid code']], 400)]);

    $this->actingAs($this->user)->withSession(['state' => 'abc'])->get(route('app.social.instagram-unified.callback', ['code' => 'bad', 'state' => 'abc']));

    expect(socialConnectFailure())->toBe('error_connecting');
});

test('instagram-unified callback leaves out an account already connected on another instagram platform', function () {
    SocialAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'platform' => Platform::InstagramFacebook,
        'platform_user_id' => 'ig_1',
    ]);
    startSocialConnect($this->workspace->id, Platform::InstagramUnified);
    fakeUnifiedLoginGraph(['ig_1', 'ig_2']);

    $this->actingAs($this->user)->withSession(['state' => 'abc'])->get(route('app.social.instagram-unified.callback', ['code' => 'auth-code', 'state' => 'abc']));

    expect(collect(PendingConnection::current()->identities())->pluck('platform_user_id')->all())->toBe(['ig_2']);
});

test('the instagram connect dialog lists unified login only while it is enabled', function () {
    config([
        'trypost.platforms.instagram.enabled' => true,
        'trypost.platforms.instagram-facebook.enabled' => false,
    ]);

    expect(Platform::instagramConnectMethods())->toBe([Platform::Instagram->value, Platform::InstagramUnified->value]);

    config(['trypost.platforms.instagram-unified.enabled' => false]);

    expect(Platform::instagramConnectMethods())->toBe([Platform::Instagram->value]);
});

test('unified login alone keeps the instagram card on the connect grid', function () {
    config([
        'trypost.platforms.instagram.enabled' => false,
        'trypost.platforms.instagram-facebook.enabled' => false,
    ]);

    expect(Platform::Instagram->isConnectable())->toBeTrue()
        ->and(Platform::InstagramUnified->isConnectable())->toBeFalse();

    config(['trypost.platforms.instagram-unified.enabled' => false]);

    expect(Platform::Instagram->isConnectable())->toBeFalse();
});
