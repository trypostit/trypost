<?php

declare(strict_types=1);

use App\Enums\SocialAccount\Platform;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Social\ConnectionVerifier;
use App\Socialite\LinkedInPageProvider;
use App\Support\Social\PendingConnection;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('member'));
});

/** A LinkedIn Page app of its own: Community Management is the only product on it. */
function useLinkedInPageApp(): void
{
    config([
        'services.linkedin-page' => [
            'client_id' => 'page-app-id',
            'client_secret' => 'page-app-secret',
            'redirect' => 'https://trypost.test/accounts/linkedin-page/callback',
        ],
        'trypost.platforms.linkedin-page.scopes' => ['r_basicprofile', 'w_organization_social', 'r_organization_social', 'rw_organization_admin'],
    ]);
}

test('a page without its own app connects through the unified linkedin flow', function () {
    $this->actingAs($this->user)
        ->get(route('app.social.linkedin-page.connect', ['return_to' => '/schedule']))
        ->assertRedirect(route('app.social.linkedin.connect', ['return_to' => '/schedule']));
});

test('the page connect asks only for the organization scopes, on the page app', function () {
    useLinkedInPageApp();
    $captured = [];

    $driver = Mockery::mock();
    $driver->shouldReceive('scopes')
        ->withArgs(function (array $scopes) use (&$captured) {
            $captured = $scopes;

            return true;
        })
        ->andReturnSelf();
    $driver->shouldReceive('with')->with([])->andReturnSelf();
    $driver->shouldReceive('redirect')->andReturn(Mockery::mock(['getTargetUrl' => 'https://www.linkedin.com/oauth/v2/authorization?page=1']));
    Socialite::shouldReceive('driver')->with('linkedin-page')->andReturn($driver);

    $this->actingAs($this->user)
        ->get(route('app.social.linkedin-page.connect'))
        ->assertRedirect('https://www.linkedin.com/oauth/v2/authorization?page=1');

    expect($captured)->toEqualCanonicalizing(['r_basicprofile', 'w_organization_social', 'r_organization_social', 'rw_organization_admin'])
        ->and(PendingConnection::current()?->platform())->toBe(Platform::LinkedInPage);
});

test('the profile connect leaves the organization scopes to the page app', function () {
    useLinkedInPageApp();
    config(['trypost.platforms.linkedin.scopes' => ['openid', 'profile', 'email', 'w_member_social']]);
    $captured = [];

    $driver = Mockery::mock();
    $driver->shouldReceive('scopes')
        ->withArgs(function (array $scopes) use (&$captured) {
            $captured = $scopes;

            return true;
        })
        ->andReturnSelf();
    $driver->shouldReceive('with')->with([])->andReturnSelf();
    $driver->shouldReceive('redirect')->andReturn(Mockery::mock(['getTargetUrl' => 'https://www.linkedin.com/oauth/v2/authorization?profile=1']));
    Socialite::shouldReceive('driver')->with('linkedin-openid')->andReturn($driver);

    $this->actingAs($this->user)->get(route('app.social.linkedin.connect'));

    expect($captured)->toEqualCanonicalizing(['openid', 'profile', 'email', 'w_member_social']);
});

test('the page callback offers the organizations the member administers and never a profile', function () {
    useLinkedInPageApp();
    startSocialConnect($this->workspace, Platform::LinkedInPage);

    $member = Mockery::mock(SocialiteUser::class);
    $member->shouldReceive('getId')->andReturn('person-123');
    $member->shouldReceive('getName')->andReturn('John Doe');
    $member->token = 'page-access-token';
    $member->refreshToken = 'page-refresh-token';
    $member->expiresIn = 5184000;
    $member->approvedScopes = ['r_basicprofile', 'w_organization_social', 'r_organization_social', 'rw_organization_admin'];
    Socialite::shouldReceive('driver')->with('linkedin-page')->andReturn(Mockery::mock(['user' => $member]));

    Http::preventStrayRequests();
    Http::fake([
        config('trypost.platforms.linkedin.api').'/v2/organizationAcls*' => Http::response([
            'elements' => [['organization~' => ['id' => 123456, 'localizedName' => 'Test Company', 'vanityName' => 'testcompany']]],
        ], 200),
    ]);

    $this->actingAs($this->user)
        ->get(route('app.social.linkedin-page.callback'))
        ->assertRedirect(route('app.social.connect.show', Platform::LinkedInPage));

    expect(PendingConnection::current()->identityKeys())->toBe(['linkedin-page:123456']);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/v2/me'));

    assertFinishedOnChannel(finishSocialConnect(Platform::LinkedInPage, ['linkedin-page:123456']));
    $account = $this->workspace->socialAccounts()->sole();
    expect($account->platform)->toBe(Platform::LinkedInPage)
        ->and($account->access_token)->toBe('page-access-token')
        ->and($account->scopes)->toBe(['r_basicprofile', 'w_organization_social', 'r_organization_social', 'rw_organization_admin']);
});

test('the page callback refuses a grant without the organization publish scope', function () {
    useLinkedInPageApp();
    startSocialConnect($this->workspace, Platform::LinkedInPage);

    $member = Mockery::mock(SocialiteUser::class);
    $member->shouldReceive('getId')->andReturn('person-123');
    $member->shouldReceive('getName')->andReturn('John Doe');
    $member->token = 'page-access-token';
    $member->refreshToken = null;
    $member->expiresIn = 5184000;
    $member->approvedScopes = ['r_basicprofile', 'rw_organization_admin'];
    Socialite::shouldReceive('driver')->with('linkedin-page')->andReturn(Mockery::mock(['user' => $member]));
    Http::preventStrayRequests();

    $this->actingAs($this->user)->get(route('app.social.linkedin-page.callback'));

    expect(PendingConnection::current()->identityKeys())->toBe([]);
    $this->assertDatabaseCount('social_accounts', 0);
});

test('with a page app the unified card offers the profile only and the page gets its own card', function () {
    useLinkedInPageApp();

    expect(Platform::LinkedIn->isConnectable())->toBeTrue()
        ->and(Platform::LinkedInPage->isConnectable())->toBeTrue();

    config(['services.linkedin-page.client_id' => null]);

    expect(Platform::LinkedInPage->isConnectable())->toBeFalse();
});

test('a page-only install needs no profile app', function () {
    useLinkedInPageApp();
    config(['trypost.platforms.linkedin.enabled' => false]);

    expect(Platform::LinkedIn->isConnectable())->toBeFalse()
        ->and(Platform::LinkedInPage->isConnectable())->toBeTrue();
});

test('the page provider requests no openid scope and reads the member from v2/me', function () {
    $history = [];
    $handler = HandlerStack::create(new MockHandler([
        new Response(200, [], json_encode(['id' => 'person-123', 'localizedFirstName' => 'John', 'localizedLastName' => 'Doe'])),
    ]));
    $handler->push(Middleware::history($history));

    $provider = new LinkedInPageProvider(request(), 'page-app-id', 'page-app-secret', 'https://trypost.test/cb');
    $provider->setHttpClient(new Client(['handler' => $handler]));

    $user = $provider->userFromToken('page-token');

    expect($provider->getScopes())->toBe([])
        ->and($history)->toHaveCount(1)
        ->and((string) $history[0]['request']->getUri())->toContain('https://api.linkedin.com/v2/me')
        ->and($history[0]['request']->getHeaderLine('Authorization'))->toBe('Bearer page-token')
        ->and($user->getId())->toBe('person-123')
        ->and($user->getName())->toBe('John Doe')
        ->and($user->getAvatar())->toBeNull();
});

test('a page channel refreshes its token with the page app, a profile with the main one', function (Platform $platform, string $expectedId) {
    config([
        'services.linkedin' => ['client_id' => 'main-app-id', 'client_secret' => 'main-app-secret'],
        'services.linkedin-page' => ['client_id' => 'page-app-id', 'client_secret' => 'page-app-secret'],
    ]);
    $account = SocialAccount::factory()->{$platform === Platform::LinkedInPage ? 'linkedinPage' : 'linkedin'}()->create([
        'workspace_id' => $this->workspace->id,
        'refresh_token' => 'old-refresh-token',
        'token_expires_at' => now()->subHour(),
    ]);

    Http::fake([
        config('trypost.platforms.linkedin.oauth_api').'/oauth/v2/accessToken' => Http::response([
            'access_token' => 'new-access-token',
            'refresh_token' => 'new-refresh-token',
            'expires_in' => 5184000,
        ], 200),
    ]);

    app(ConnectionVerifier::class)->refreshToken($account);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'oauth/v2/accessToken')
        && $request['client_id'] === $expectedId);
    expect($account->fresh()->access_token)->toBe('new-access-token');
})->with([
    'page' => [Platform::LinkedInPage, 'page-app-id'],
    'profile' => [Platform::LinkedIn, 'main-app-id'],
]);
